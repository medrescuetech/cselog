<?php

namespace App\Support;

use App\Models\Area;

/**
 * The site boundary: the active `lease` areas (lease-boundaries.geojson) and the
 * active `boundary` areas (project-development-envelope.geojson). The lease is
 * smaller than the site: 26 of the 26 emergency markers in site-c-markers.geojson
 * fall outside it, and 21 of them fall inside the development envelope. The
 * geometries load once per request, so a CSV import does not query the table for
 * every row.
 *
 * A point is on site when any of those areas contains it. When none is loaded
 * every point passes, so a new install can log work before the map import.
 *
 * Register this class as scoped, so each request starts with a fresh copy.
 */
final class SiteBoundary
{
    /** Area kinds that together make the site boundary. */
    public const KINDS = ['lease', 'boundary'];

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
            ->whereIn('kind', self::KINDS)
            ->get(['id', 'geometry'])
            ->map(fn (Area $area) => $area->geometry)
            ->filter(fn ($geometry) => is_array($geometry))
            ->values()
            ->all();
    }
}
