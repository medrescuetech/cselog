<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Map positions break when code builds Leaflet coordinates by hand (e.g. negating northing).
 * All conversion must go through public/js/hwrt-geo.js; these tests keep it that way.
 */
class MapCoordinateGuardTest extends TestCase
{
    use RefreshDatabase;

    private const RAW_LEAFLET_COORDS = '/\bL\.latLng(Bounds)?\s*\(|\blatLngBounds\s*\(\s*\[/';

    public function test_leaflet_coordinates_are_only_built_in_hwrt_geo(): void
    {
        $files = array_merge(
            File::glob(public_path('js/*.js')),
            File::allFiles(resource_path('views')),
        );

        $offenders = [];
        foreach ($files as $file) {
            $path = (string) $file;
            if (basename($path) === 'hwrt-geo.js') {
                continue;
            }
            foreach (preg_split('/\R/', File::get($path)) as $i => $line) {
                if (preg_match(self::RAW_LEAFLET_COORDS, $line)) {
                    $offenders[] = str_replace(base_path().'/', '', $path).':'.($i + 1).'  '.trim($line);
                }
            }
        }

        $this->assertSame([], $offenders,
            "Build Leaflet coordinates with HwrtGeo.toLL / extentBounds instead:\n".implode("\n", $offenders));
    }

    public function test_hwrt_geo_does_not_negate_northing(): void
    {
        $geo = File::get(public_path('js/hwrt-geo.js'));

        $this->assertStringContainsString('const toLL = (e, n) => L.latLng(Number(n), Number(e));', $geo);
        $this->assertStringContainsString('const fromLL = ll => ({ e: ll.lng, n: ll.lat });', $geo);
    }

    public function test_standalone_viewer_uses_the_same_conversion(): void
    {
        $viewer = File::get(base_path('sitemap/viewer.html'));

        $this->assertStringContainsString('const toLL = (e, n) => L.latLng(Number(n), Number(e));', $viewer);
        $this->assertStringContainsString('const fromLL = ll => ({ e: ll.lng, n: ll.lat });', $viewer);
    }

    public function test_every_map_page_loads_the_map_modules_in_order(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        // Each module needs the ones before it (hwrt-map.js names its dependencies).
        $order = ['hwrt-geo', 'hwrt-map-util', 'hwrt-map-vectors', 'hwrt-map-markers', 'hwrt-map'];

        foreach (['/map', '/log', route('settings.landmarks.index'), route('settings.locations.create')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $previous = -1;
            foreach ($order as $script) {
                $at = strpos($html, "js/{$script}.js");
                $this->assertNotFalse($at, "{$url} does not load {$script}.js");
                $this->assertGreaterThan($previous, $at, "{$url} loads {$script}.js out of order");
                $previous = $at;
            }
        }
    }
}
