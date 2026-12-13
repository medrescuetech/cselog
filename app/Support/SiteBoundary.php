<?php

namespace App\Support;

use App\Models\Area;

/**
 * The site boundary: the active `lease` areas, which come from
 * lease-boundaries.geojson. The geometries load once per request, so a CSV
 * import does not query the table for every row.
 *
 * A point is on site when any lease area contains it. When no lease area is
 * loaded every point passes, so a new install can log work before the map
 * import.
 *
 * Register this class as scoped, so each request starts with a fresh copy.
 */
final class SiteBoundary
{
    /** @var list<array>|null */
    private ?array $geometries = null;

    public function contains(float $easting, float $northing): bool
    {
        $geometries = $this->geometries();

        if ($geometries === []) {
            return true;
        }

        foreach ($geometries as $geometry) {
            if (Geo::contains($geometry, $easting, $northing)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array> */
    private function geometries(): array
    {
        return $this->geometries ??= Area::query()
            ->where('active', true)
            ->where('kind', 'lease')
            ->get(['id', 'geometry'])
            ->map(fn (Area $area) => $area->geometry)
            ->filter(fn ($geometry) => is_array($geometry))
            ->values()
            ->all();
    }
}
