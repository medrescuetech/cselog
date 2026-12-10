<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Each raster is drawn by stretching it over its manifest extent, so the extent must agree
 * with the image's world file and pixel size. Replacing an image or hand-editing the manifest
 * without re-running sitemap/tools/build_manifest.py shifts everything drawn on top of it.
 */
class SitemapManifestTest extends TestCase
{
    private const TOLERANCE_M = 0.05;

    private function sitemap(): string
    {
        return dirname(__DIR__, 2).'/sitemap';
    }

    public function test_every_raster_extent_matches_its_world_file_and_pixel_size(): void
    {
        $manifest = json_decode((string) file_get_contents($this->sitemap().'/manifest.json'), true);
        $this->assertNotEmpty($manifest['rasters'] ?? []);

        foreach ($manifest['rasters'] as $raster) {
            $id = $raster['id'];
            $image = $this->sitemap().'/'.$raster['file'];
            $worldFile = $this->sitemap().'/'.$raster['world_file'];
            $this->assertFileExists($image, "{$id}: image missing");
            $this->assertFileExists($worldFile, "{$id}: world file missing");

            [$width, $height] = getimagesize($image);
            $this->assertSame($raster['width_px'], $width, "{$id}: width_px does not match the image");
            $this->assertSame($raster['height_px'], $height, "{$id}: height_px does not match the image");

            // World file lines: A (x size), D, B (rotation), E (negative y size), C, F (centre of top-left pixel).
            [$a, $d, $b, $e, $c, $f] = array_map('floatval', array_filter(array_map('trim', file($worldFile)), 'strlen'));
            $this->assertEqualsWithDelta(0.0, $d, 1e-9, "{$id}: rotated rasters cannot be drawn by Leaflet image overlays");
            $this->assertEqualsWithDelta(0.0, $b, 1e-9, "{$id}: rotated rasters cannot be drawn by Leaflet image overlays");
            $this->assertGreaterThan(0, $a, "{$id}: world file x pixel size must be positive");
            $this->assertLessThan(0, $e, "{$id}: world file y pixel size must be negative (north-up image)");

            $expected = [
                'xmin' => $c - $a / 2,
                'ymax' => $f - $e / 2,
                'xmax' => $c - $a / 2 + $a * $width,
                'ymin' => $f - $e / 2 + $e * $height,
            ];
            foreach ($expected as $edge => $value) {
                $this->assertEqualsWithDelta($value, $raster['extent'][$edge], self::TOLERANCE_M,
                    "{$id}: manifest extent.{$edge} disagrees with {$raster['world_file']}; re-run sitemap/tools/build_manifest.py");
            }
        }
    }

    public function test_site_extent_covers_every_raster(): void
    {
        $manifest = json_decode((string) file_get_contents($this->sitemap().'/manifest.json'), true);
        $site = $manifest['extent'];

        foreach ($manifest['rasters'] as $raster) {
            $r = $raster['extent'];
            $this->assertTrue(
                $r['xmin'] >= $site['xmin'] - self::TOLERANCE_M && $r['xmax'] <= $site['xmax'] + self::TOLERANCE_M
                && $r['ymin'] >= $site['ymin'] - self::TOLERANCE_M && $r['ymax'] <= $site['ymax'] + self::TOLERANCE_M,
                "{$raster['id']} lies outside the manifest site extent"
            );
        }
    }
}
