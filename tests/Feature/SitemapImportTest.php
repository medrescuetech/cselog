<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Location;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SitemapImportTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = storage_path('framework/testing/sitemap-'.uniqid());
        File::ensureDirectoryExists("{$this->dir}/features");
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function test_import_links_locations_again_after_a_road_refresh_replaces_area_ids(): void
    {
        $site = $this->polygon(476000, 7718000, 1000);
        $road = $this->polygon(476400, 7718400, 200);
        $this->write('project-development-envelope.geojson', [$this->feature($site, ['Name' => 'Site C'])]);
        $this->write('lease-boundaries.geojson', [$this->feature($site, ['Lease' => 'Site C'])]);
        $this->write('project-boundaries-infrastructure.geojson', []);
        $this->write('site-c-named-roads.geojson', [$this->feature($road, ['Name' => 'Access road'])]);

        // The old road area and the location that pointed at it, as a saved catalogue would look.
        $oldRoad = Area::create([
            'kind' => 'road', 'name' => 'Access road 1', 'colour' => '#8d9db5', 'source' => 'old package',
            'geometry' => $road, 'active' => true,
        ]);
        $location = Location::create([
            'name' => 'Gate 3', 'easting' => 476500, 'northing' => 7718500,
            'area_id' => $oldRoad->id, 'status' => 'active', 'verified' => true,
        ]);

        $this->artisan('sitemap:import', ['--path' => $this->dir])->assertSuccessful();

        $newRoad = Area::where('kind', 'road')->sole();
        $this->assertNotSame($oldRoad->id, $newRoad->id);
        $this->assertSame($newRoad->id, $location->fresh()->area_id);
    }

    public function test_relink_queries_the_areas_table_once_with_more_than_500_locations(): void
    {
        $site = $this->polygon(476000, 7718000, 1000);
        $this->write('project-development-envelope.geojson', [$this->feature($site, ['Name' => 'Site C'])]);
        $this->write('lease-boundaries.geojson', [$this->feature($site, ['Lease' => 'Site C'])]);
        $this->write('project-boundaries-infrastructure.geojson', []);

        Location::create([
            'name' => 'Gate 1', 'easting' => 476500, 'northing' => 7718500, 'status' => 'active', 'verified' => true,
        ]);
        $withOne = $this->countAreaQueries();

        $rows = [];
        for ($i = 1; $i <= 520; $i++) {
            $rows[] = [
                'name' => "Tank {$i}",
                'easting' => 476100 + ($i % 80) * 10,
                'northing' => 7718100 + intdiv($i, 80) * 10,
                'status' => 'active', 'verified' => true,
            ];
        }
        Location::insert($rows);
        $withMany = $this->countAreaQueries();

        $this->assertSame($withOne, $withMany, 'The relink ran one areas query per location.');
        $this->assertSame(521, Location::whereNotNull('area_id')->count(), 'The relink did not link every location.');
    }

    public function test_import_clears_the_area_link_when_the_point_leaves_every_area(): void
    {
        $site = $this->polygon(476000, 7718000, 1000);
        $this->write('project-development-envelope.geojson', [$this->feature($site, ['Name' => 'Site C'])]);
        $this->write('lease-boundaries.geojson', [$this->feature($site, ['Lease' => 'Site C'])]);
        $this->write('project-boundaries-infrastructure.geojson', []);

        $siteArea = Area::create([
            'kind' => 'boundary', 'name' => 'Old site', 'geometry' => $site, 'active' => true,
        ]);
        $location = Location::create([
            'name' => 'Far gate', 'easting' => 480000, 'northing' => 7720000,
            'area_id' => $siteArea->id, 'status' => 'active', 'verified' => true,
        ]);

        $this->artisan('sitemap:import', ['--path' => $this->dir])->assertSuccessful();

        $this->assertNull($location->fresh()->area_id);
    }

    /** Run the import, then return how many queries it sent to the areas table. */
    private function countAreaQueries(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->artisan('sitemap:import', ['--path' => $this->dir])->assertSuccessful();
        $count = collect(DB::getQueryLog())
            ->filter(fn ($entry) => preg_match('/from ["`]?areas["`]?\b/i', $entry['query']) === 1)
            ->count();
        DB::disableQueryLog();

        return $count;
    }

    private function polygon(float $e, float $n, float $size): array
    {
        return ['type' => 'Polygon', 'coordinates' => [[
            [$e, $n], [$e + $size, $n], [$e + $size, $n + $size], [$e, $n + $size], [$e, $n],
        ]]];
    }

    private function feature(array $geometry, array $properties): array
    {
        return ['type' => 'Feature', 'properties' => $properties, 'geometry' => $geometry];
    }

    private function write(string $file, array $features): void
    {
        File::put("{$this->dir}/features/{$file}", json_encode([
            'type' => 'FeatureCollection', 'crs_epsg' => 28350,
            'source' => "test/{$file}", 'features' => $features,
        ]));
    }
}
