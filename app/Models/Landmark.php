<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Landmark extends Model
{
    /** Quick-add points of interest on /map. The single source for the map's POI dots too:
     * resources/views/partials/map-assets.blade.php passes this to hwrt-map.js. */
    public const POI_TYPES = [
        'ert_pickup' => ['label' => 'ERT pickup point', 'colour' => '#2563eb', 'glyph' => 'ERT', 'small' => true],
        'aed' => ['label' => 'AED', 'colour' => '#dc2626', 'glyph' => '✚'],
        'first_aid' => ['label' => 'First aid kit', 'colour' => '#16a34a', 'glyph' => '✚'],
        'lv_rescue' => ['label' => 'LV rescue kit', 'colour' => '#eab308', 'glyph' => 'LV', 'small' => true],
        'muster_point' => ['label' => 'Muster point', 'colour' => '#22c55e', 'glyph' => 'M'],
        'obstruction' => ['label' => 'Obstruction', 'colour' => '#f97316', 'glyph' => '!'],
        'hydration' => ['label' => 'Hydration station', 'colour' => '#0284c7', 'glyph' => 'H'],
        'gas_detector' => ['label' => 'Gas detector', 'colour' => '#14b8a6', 'glyph' => 'G'],
        'works' => ['label' => 'Works', 'colour' => '#a855f7', 'glyph' => 'W'],
        'risk' => ['label' => 'Risk / hazard', 'colour' => '#ef4444', 'glyph' => '!'],
    ];

    /** Every marker_type the settings form and map renderer understand. */
    public const MARKER_TYPES = [
        'landmark' => 'Landmark',
        'road_label' => 'Road label',
        'emergency' => 'Emergency marker',
        'custom' => 'Custom marker',
        'ert_pickup' => 'ERT pickup point',
        'aed' => 'AED',
        'first_aid' => 'First aid kit',
        'lv_rescue' => 'LV rescue kit',
        'muster_point' => 'Muster point',
        'obstruction' => 'Obstruction',
        'hydration' => 'Hydration station',
        'gas_detector' => 'Gas detector',
        'works' => 'Works',
        'risk' => 'Risk / hazard',
    ];

    /**
     * Marker types that can sit outside the site boundary. The Settings marker
     * form skips the boundary check for these types.
     *
     * `road_label` and `emergency` come from the sitemap marker file: in
     * site-c-markers.geojson, 8 of the 9 road labels and all 26 emergency
     * markers (first aid kits, defibrillators, eyewash, LVR kits) fall outside
     * the lease boundaries, and 5 emergency markers fall outside the development
     * envelope too. `landmark` and `custom` are free text labels, so the form
     * cannot know where they belong.
     */
    public const OFF_SITE_TYPES = ['road_label', 'emergency', 'landmark', 'custom'];

    protected $guarded = [];

    protected $casts = [
        'easting' => 'float',
        'northing' => 'float',
        'active' => 'bool',
        'label_visible' => 'bool',
        'rotation_deg' => 'int',
    ];
}
