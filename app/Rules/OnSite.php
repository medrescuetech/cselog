<?php

namespace App\Rules;

use App\Support\SiteBoundary;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuses a manually typed point that is on the MGA Zone 50 grid but outside
 * the site boundary held in the active `lease` areas. The MGA50 limits stop
 * values that break the map; this rule stops values that are far from the site.
 *
 * Attach it to `easting`; it reads `northing` from the same request.
 */
final class OnSite implements DataAwareRule, ValidationRule
{
    private array $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $northing = $this->data['northing'] ?? null;

        // A saved location supplies the point; the catalogue already holds it.
        if (! blank($this->data['location_id'] ?? null) || ! is_numeric($value) || ! is_numeric($northing)) {
            return;
        }

        if (! app(SiteBoundary::class)->contains((float) $value, (float) $northing)) {
            $fail('The coordinates are outside the site boundary.');
        }
    }
}
