<?php

namespace App\Models;

use App\Support\Geo;
use Illuminate\Database\Eloquent\Model;

class Area extends Model
{
    protected $guarded = [];

    protected $casts = ['geometry' => 'array', 'active' => 'bool', 'fill_opacity' => 'float'];

    /** Smallest active area containing the point (so a building beats the site envelope). */
    public static function containing(float $e, float $n): ?self
    {
        $best = null;
        $bestArea = INF;
        foreach (static::where('active', true)->get() as $area) {
            if (Geo::contains($area->geometry, $e, $n)) {
                $size = Geo::area($area->geometry);
                if ($size < $bestArea) {
                    $best = $area;
                    $bestArea = $size;
                }
            }
        }

        return $best;
    }

    /**
     * True when an active site boundary (a `lease` area) contains the point.
     * When no boundary is loaded this returns true, so a new install can log
     * work before the map is imported.
     */
    public static function coversSite(float $e, float $n): bool
    {
        $leases = static::where('active', true)->where('kind', 'lease')->get();
        if ($leases->isEmpty()) {
            return true;
        }

        foreach ($leases as $lease) {
            if (is_array($lease->geometry) && Geo::contains($lease->geometry, $e, $n)) {
                return true;
            }
        }

        return false;
    }
}
