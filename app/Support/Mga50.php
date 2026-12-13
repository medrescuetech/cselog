<?php

namespace App\Support;

/**
 * MGA Zone 50 metre grid (EPSG:28350) limits — the single source for every
 * form and import that accepts a manual point. The numbers match the
 * decimal(10,3) easting and decimal(11,3) northing columns.
 *
 * These are grid limits, not site limits: they stop values that break the map,
 * not values that are merely far from the site.
 */
final class Mga50
{
    public const EASTING_MIN = 0.0;
    public const EASTING_MAX = 999999.999;
    public const NORTHING_MIN = 0.0;
    public const NORTHING_MAX = 99999999.999;

    /** Validation rules for an easting. Pass extra rules such as 'nullable' or 'required_without:location_id'. */
    public static function easting(string ...$extra): string
    {
        return implode('|', self::eastingRules(...$extra));
    }

    /** Validation rules for a northing. Pass extra rules such as 'nullable' or 'required_without:location_id'. */
    public static function northing(string ...$extra): string
    {
        return implode('|', self::northingRules(...$extra));
    }

    /** The easting rules as a list, for a form that adds its own rule objects. */
    public static function eastingRules(string ...$extra): array
    {
        return self::rules($extra, self::EASTING_MIN, self::EASTING_MAX);
    }

    /** The northing rules as a list, for a form that adds its own rule objects. */
    public static function northingRules(string ...$extra): array
    {
        return self::rules($extra, self::NORTHING_MIN, self::NORTHING_MAX);
    }

    /** True when the point lies on the grid. */
    public static function contains(float $easting, float $northing): bool
    {
        return $easting >= self::EASTING_MIN && $easting <= self::EASTING_MAX
            && $northing >= self::NORTHING_MIN && $northing <= self::NORTHING_MAX;
    }

    /** @return list<string> */
    private static function rules(array $extra, float $min, float $max): array
    {
        return [...($extra ?: ['required']), 'numeric', 'between:'.$min.','.$max];
    }
}
