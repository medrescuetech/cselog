<?php

namespace App\Console\Commands;

use App\Models\Area;
use App\Models\Landmark;
use App\Models\Location;
use App\Models\MapSector;
use App\Support\Geo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Loads the boundary GeoJSON from the standalone sitemap package into `areas`, and the named
 * infrastructure polygons additionally as `landmarks` (centroids). Idempotent: keyed on
 * (kind, name) / (category, name).
 *
 * GA sectors and site markers are admin-editable (Settings → Map overlays), so the database
 * owns them once imported: existing rows are left untouched and only new features are added.
 * Each imported row carries a stable `import_key` (package file + name in that file), so a row
 * an admin has renamed is still recognised and not imported a second time.
 * Pass --reset-overlays to overwrite them from the package files.
 */
class ImportSitemap extends Command
{
    protected $signature = 'sitemap:import
        {--path= : sitemap directory (default config hwrt.sitemap_path)}
        {--reset-overlays : overwrite existing GA sectors and site markers from the package files}';

    protected $description = 'Import areas and landmarks from sitemap/features/*.geojson';

    private const FILES = [
        // file => [kind, colour, is landmark source]
        'project-development-envelope.geojson' => ['boundary', '#ffd400', false],
        'lease-boundaries.geojson' => ['lease', '#00b0ff', false],
        'project-boundaries-infrastructure.geojson' => ['infrastructure', '#ff5f1f', true],
    ];

    private const OPTIONAL_FILES = [
        // Named road corridors (user map). `site-c-roads.geojson` is the ArcGIS CAD design dump
        // refreshed by hwrt:map-refresh — kept as a separate kind so it doesn't swamp Site C roads.
        'site-c-named-roads.geojson' => ['road', '#8d9db5', false],
        'site-c-roads.geojson' => ['road_design', '#e2e8f0', false],
    ];

    /** Polygon collections loaded as admin-editable `map_sectors` (GA areas). */
    private const SECTOR_FILES = [
        'ga-areas.geojson' => ['#a3e635', 0.0],
    ];

    /** Point collections loaded as `landmarks` with marker fields from feature properties. */
    private const MARKER_FILES = [
        'site-c-markers.geojson',
    ];

    /** First non-blank of the naming fields the PR25 layers use (Layer = CAD layer = structure name). */
    private function nameFor(array $p): string
    {
        foreach (['RefName', 'Layer', 'Lease', 'Name', 'NAME', 'Description'] as $k) {
            $v = trim(preg_replace('/\s+/', ' ', (string) ($p[$k] ?? '')));
            if ($v !== '') {
                return preg_replace('/^ga(?=\d)/i', 'GA', ucwords(strtolower($v)));
            }
        }

        return '';
    }

    public function handle(): int
    {
        $dir = rtrim($this->option('path') ?: config('hwrt.sitemap_path'), '/').'/features';
        $collections = [];

        foreach (self::FILES + self::OPTIONAL_FILES as $file => [$kind, $colour, $landmarks]) {
            $path = "{$dir}/{$file}";
            if (! is_file($path)) {
                if (array_key_exists($file, self::OPTIONAL_FILES)) {
                    continue;
                }
                $this->error("missing required map data: {$path}");

                return self::FAILURE;
            }

            $fc = json_decode((string) file_get_contents($path), true);
            if (! is_array($fc) || ! is_array($fc['features'] ?? null)) {
                $this->error("{$file} is not a valid GeoJSON feature collection");

                return self::FAILURE;
            }
            if (($fc['crs_epsg'] ?? 4326) !== 28350) {
                $this->error("{$file} is not EPSG:28350 — re-run sitemap/tools/fetch_arcgis.py features");

                return self::FAILURE;
            }

            foreach ($fc['features'] as $feature) {
                if (! is_array($feature)
                    || ! is_array($feature['geometry'] ?? null)
                    || ! is_array($feature['properties'] ?? [])) {
                    $this->error("{$file} contains a feature without valid geometry");

                    return self::FAILURE;
                }
            }

            $collections[$file] = [$fc, $kind, $colour, $landmarks];
        }

        [$nAreas, $nLm, $nLinked] = DB::transaction(function () use ($collections): array {
            $nAreas = $nLm = 0;
            foreach ($collections as $file => [$fc, $kind, $colour, $landmarks]) {
                // Road layers are imported wholesale — drop stale rows from previous sources
                // (e.g. the CAD design dump) so only the current file's geometry survives.
                if (in_array($kind, ['road', 'road_design'], true)) {
                    Area::where('kind', $kind)->delete();
                }
                foreach ($fc['features'] as $i => $f) {
                    $p = $f['properties'] ?? [];
                    $label = $this->nameFor($p);
                    $name = mb_substr($kind === 'road'
                        ? ($label ?: 'Road').' '.($i + 1)
                        : ($label ?: ucfirst($kind).' '.($i + 1)), 0, 120);
                    Area::updateOrCreate(
                        ['kind' => $kind, 'name' => $name],
                        ['geometry' => $f['geometry'], 'colour' => $colour, 'source' => $fc['source'] ?? $file,
                            'source_ref' => (string) ($p['OBJECTID'] ?? $p['FID'] ?? $f['id'] ?? ''), 'sort_order' => $i, 'active' => true],
                    );
                    $nAreas++;
                    if ($landmarks) {
                        [$e, $n] = Geo::centroid($f['geometry']);
                        Landmark::updateOrCreate(
                            ['category' => 'infrastructure', 'name' => $name],
                            ['easting' => $e, 'northing' => $n, 'source' => $fc['source'] ?? $file, 'active' => true],
                        );
                        $nLm++;
                    }
                }
            }

            return [$nAreas, $nLm, $this->relinkLocations()];
        });

        [$nSectors, $nMarkers] = DB::transaction(fn () => $this->importOverlays($dir));

        $this->info("areas: {$nAreas}, landmarks: {$nLm}, sectors: {$nSectors}, markers: {$nMarkers}, location area links: {$nLinked}");

        return self::SUCCESS;
    }

    /**
     * Set `locations.area_id` again from the areas now in the table.
     *
     * Road areas are deleted and re-created, so their IDs change. The foreign key
     * is `nullOnDelete`, which clears the link, and nothing else puts it back. This
     * pass reads the areas once, then walks the locations in batches, so a large
     * catalogue does not cost one query per location. Entries keep the area they
     * were logged in; only the catalogue link is rewritten.
     *
     * @return int number of locations whose link changed
     */
    private function relinkLocations(): int
    {
        $areas = Area::where('active', true)->get()
            ->map(fn (Area $area) => ['area' => $area, 'size' => Geo::area($area->geometry)])
            ->all();
        $changed = 0;

        Location::query()
            ->whereNotNull('easting')
            ->whereNotNull('northing')
            ->orderBy('id')
            ->chunkById(500, function ($locations) use ($areas, &$changed) {
                foreach ($locations as $location) {
                    $areaId = $this->smallestAreaAt($areas, (float) $location->easting, (float) $location->northing)?->id;
                    if ($location->area_id !== $areaId) {
                        Location::whereKey($location->id)->update(['area_id' => $areaId]);
                        $changed++;
                    }
                }
            });

        return $changed;
    }

    /** The same rule as Area::containing(), run against an area list already in memory. */
    private function smallestAreaAt(array $areas, float $e, float $n): ?Area
    {
        $best = null;
        $bestSize = INF;
        foreach ($areas as $entry) {
            if ($entry['size'] < $bestSize && Geo::contains($entry['area']->geometry, $e, $n)) {
                $best = $entry['area'];
                $bestSize = $entry['size'];
            }
        }

        return $best;
    }

    /** Optional overlay files: GA polygons -> map_sectors; marker points -> landmarks. */
    private function importOverlays(string $dir): array
    {
        $nSectors = $nMarkers = 0;

        foreach (self::SECTOR_FILES as $file => [$colour, $opacity]) {
            $fc = $this->readCollection("{$dir}/{$file}");
            if (! $fc) {
                continue;
            }
            $overlays = [];
            foreach ($fc['features'] as $i => $f) {
                $name = mb_substr($this->nameFor($f['properties'] ?? []) ?: 'Sector '.($i + 1), 0, 120);
                $overlays[] = ["{$file}#{$name}", ['name' => $name],
                    ['colour' => $colour, 'fill_opacity' => $opacity, 'geometry' => $f['geometry'],
                        'notes' => $fc['source'] ?? $file, 'sort_order' => $i, 'active' => true],
                ];
            }
            $nSectors += $this->saveOverlays(MapSector::class, $overlays);
        }

        foreach (self::MARKER_FILES as $file) {
            $fc = $this->readCollection("{$dir}/{$file}");
            if (! $fc) {
                continue;
            }
            $overlays = [];
            foreach ($fc['features'] as $i => $f) {
                $p = $f['properties'] ?? [];
                [$e, $n] = $f['geometry']['coordinates'] ?? [null, null];
                if (! is_numeric($e) || ! is_numeric($n)) {
                    continue;
                }
                $name = mb_substr($this->nameFor($p) ?: 'Marker '.($i + 1), 0, 120);
                $category = (string) ($p['category'] ?? 'marker');
                $overlays[] = ["{$file}#{$category}/{$name}",
                    ['category' => $category, 'name' => $name],
                    [
                        'marker_type' => (string) ($p['marker_type'] ?? 'landmark'),
                        'colour' => (string) ($p['colour'] ?? '#ff5f1f'),
                        'easting' => (float) $e,
                        'northing' => (float) $n,
                        'label_visible' => (bool) ($p['label_visible'] ?? false),
                        'rotation_deg' => (int) ($p['rotation_deg'] ?? 0),
                        'source' => $fc['source'] ?? $file,
                        'active' => true,
                    ],
                ];
            }
            $nMarkers += $this->saveOverlays(Landmark::class, $overlays);
        }

        return [$nSectors, $nMarkers];
    }

    /** Resolve all known names first so a later package entry cannot be mistaken for a rename. */
    private function saveOverlays(string $model, array $overlays): int
    {
        $pending = [];
        $saved = 0;
        $reset = $this->option('reset-overlays');

        foreach ($overlays as [$key, $match, $values]) {
            $key = mb_substr($key, 0, 191);
            $row = $model::where('import_key', $key)->lockForUpdate()->first();
            if ($row && ! $reset) {
                $saved++;
                continue;
            }

            $named = $model::where($match)->lockForUpdate()->first();
            if ($named && ! $named->is($row) && ($row || $named->import_key !== null)) {
                $this->warn("skipped {$key}: an overlay with that name already exists");
                continue;
            }

            $row ??= $named;
            if ($row) {
                $row->update(['import_key' => $key] + ($reset ? $match + $values : []));
                $saved++;
            } else {
                $pending[$key] = [$match, $values];
            }
        }

        // Older imports recorded the package source in sector notes or landmark source.
        // Only adopt an exact spatial match that is unique in both directions.
        $sourceColumn = $model === MapSector::class ? 'notes' : 'source';
        if (! $pending) {
            return $saved;
        }

        // Each batch comes from one GeoJSON collection.
        $source = reset($pending)[1][$sourceColumn];
        $legacy = $model::whereNull('import_key')->where($sourceColumn, $source)
            ->lockForUpdate()->get();
        $positions = [];
        foreach ($pending as $key => [$match, $values]) {
            $positions[$this->overlayPosition($match + $values)][] = $key;
        }

        foreach ($positions as $position => $keys) {
            $candidates = $legacy->filter(fn ($row) => $this->overlayPosition($row->toArray()) === $position);
            if (count($keys) !== 1 || $candidates->count() !== 1) {
                continue;
            }

            $key = $keys[0];
            [$match, $values] = $pending[$key];
            $row = $candidates->first();
            $row->update(['import_key' => $key] + ($reset ? $match + $values : []));
            $legacy = $legacy->except([$row->getKey()]);
            unset($pending[$key]);
            $saved++;
        }

        foreach ($pending as $key => [$match, $values]) {
            if ($legacy->isNotEmpty()) {
                $this->warn("skipped {$key}: review unlinked overlays from this source (IDs ".implode(', ', $legacy->modelKeys()).')');
                continue;
            }
            $model::create(['import_key' => $key] + $match + $values);
            $saved++;
        }

        return $saved;
    }

    private function overlayPosition(array $data): string
    {
        // JSON object member order may change on a database round trip.
        $position = isset($data['geometry'])
            ? [$data['geometry']['type'], $data['geometry']['coordinates']]
            : [$data['category'], $data['easting'], $data['northing']];

        return json_encode($position, JSON_THROW_ON_ERROR);
    }

    private function readCollection(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }
        $fc = json_decode((string) file_get_contents($path), true);
        if (! is_array($fc) || ! is_array($fc['features'] ?? null) || ($fc['crs_epsg'] ?? 4326) !== 28350) {
            $this->warn("skipping invalid overlay file: {$path}");

            return null;
        }

        return $fc;
    }
}
