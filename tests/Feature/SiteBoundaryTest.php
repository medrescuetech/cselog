<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Entry;
use App\Models\Landmark;
use App\Models\Location;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiteBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private WorkType $type;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Australia/Perth']);

        $this->user = User::factory()->create(['role' => 'user']);
        $this->type = WorkType::create([
            'name' => 'Confined Space Entry', 'colour' => '#d9534f', 'sort_order' => 1, 'active' => true,
        ]);
    }

    /** A development envelope of 4 km by 4 km, around the test lease. */
    private function envelope(): Area
    {
        return Area::create([
            'kind' => 'boundary', 'name' => 'Development envelope', 'source' => 'test',
            'geometry' => ['type' => 'Polygon', 'coordinates' => [[
                [475000, 7717000], [479000, 7717000], [479000, 7721000], [475000, 7721000], [475000, 7717000],
            ]]],
        ]);
    }

    /** A lease area of 1 km by 1 km, in metres on the MGA Zone 50 grid. */
    private function lease(): Area
    {
        return Area::create([
            'kind' => 'lease', 'name' => 'Site C', 'source' => 'test',
            'geometry' => ['type' => 'Polygon', 'coordinates' => [[
                [476000, 7718000], [477000, 7718000], [477000, 7719000], [476000, 7719000], [476000, 7718000],
            ]]],
        ]);
    }

    private function log(array $extra = [])
    {
        return $this->actingAs($this->user)->post('/log', [
            'work_type_id' => $this->type->id,
            'location_label' => 'North pad',
        ] + $extra);
    }

    public function test_entry_coordinates_on_the_grid_but_off_the_site_are_refused(): void
    {
        $this->lease();

        $this->log(['easting' => 400000, 'northing' => 7700000])->assertSessionHasErrors('easting');

        $this->assertSame(0, Entry::count());
    }

    public function test_entry_coordinates_inside_the_site_boundary_are_accepted(): void
    {
        $site = $this->lease();

        $this->log(['easting' => 476500, 'northing' => 7718500])->assertSessionHasNoErrors();

        $this->assertSame($site->id, Entry::firstOrFail()->area_id);
    }

    public function test_point_inside_the_development_envelope_but_outside_the_lease_is_accepted(): void
    {
        $this->lease();
        $this->envelope();

        // 500 m east of the lease, inside the development envelope.
        $this->log(['easting' => 477500, 'northing' => 7718500])->assertSessionHasNoErrors();

        $this->assertSame(1, Entry::count());
    }

    public function test_saved_location_outside_the_site_boundary_is_refused(): void
    {
        $this->lease();

        $this->actingAs($this->user)
            ->postJson('/api/locations', ['name' => 'Far tank', 'easting' => 400000, 'northing' => 7700000])
            ->assertStatus(422)
            ->assertJsonValidationErrors('easting');

        $this->assertSame(0, Location::count());
    }

    public function test_settings_location_form_refuses_a_point_outside_the_site_boundary(): void
    {
        $site = $this->lease();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post('/settings/locations', ['name' => 'Far tank', 'easting' => 400000, 'northing' => 7700000])
            ->assertSessionHasErrors('easting');
        $this->assertSame(0, Location::count());

        $this->actingAs($admin)
            ->post('/settings/locations', ['name' => 'Near tank', 'easting' => 476100, 'northing' => 7718100])
            ->assertSessionHasNoErrors();
        $this->assertSame($site->id, Location::where('name', 'Near tank')->firstOrFail()->area_id);
    }

    public function test_quick_add_poi_outside_the_site_boundary_is_refused(): void
    {
        $this->lease();

        $this->actingAs($this->user)
            ->postJson('/api/landmarks', [
                'name' => 'Far AED', 'marker_type' => 'aed', 'easting' => 400000, 'northing' => 7700000,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('easting');

        $this->assertSame(0, Landmark::count());
    }

    public function test_settings_marker_outside_the_site_boundary_is_refused(): void
    {
        $this->lease();
        $admin = User::factory()->create(['role' => 'admin']);
        $marker = [
            'name' => 'Far AED', 'marker_type' => 'aed', 'colour' => '#dc2626',
            'easting' => 476100, 'northing' => 7718100, 'active' => 1, 'label_visible' => 1,
        ];

        $this->actingAs($admin)->post('/settings/landmarks', ['easting' => 400000] + $marker)
            ->assertSessionHasErrors('easting');
        $this->assertSame(0, Landmark::count());

        $this->actingAs($admin)->post('/settings/landmarks', $marker)->assertSessionHasNoErrors();
        $this->assertSame(1, Landmark::count());
    }

    public function test_road_label_may_sit_outside_the_site_boundary(): void
    {
        $this->lease();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post('/settings/landmarks', [
            'name' => 'Site access road', 'marker_type' => 'road_label', 'colour' => '#64748b',
            'easting' => 400000, 'northing' => 7700000, 'active' => 1, 'label_visible' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Landmark::count());
    }

    public function test_emergency_marker_may_sit_outside_the_site_boundary(): void
    {
        $this->lease();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post('/settings/landmarks', [
            'name' => 'First Aid Kit - Flare Office', 'marker_type' => 'emergency', 'colour' => '#22c55e',
            'easting' => 400000, 'northing' => 7700000, 'active' => 1, 'label_visible' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame('emergency', Landmark::sole()->marker_type);
    }

    public function test_marker_saved_outside_the_boundary_stays_editable(): void
    {
        $this->lease();
        $admin = User::factory()->create(['role' => 'admin']);
        $marker = Landmark::create([
            'name' => 'Old AED', 'marker_type' => 'aed', 'colour' => '#dc2626',
            'easting' => 400000, 'northing' => 7700000, 'active' => true, 'label_visible' => true,
        ]);
        $payload = [
            'name' => 'Old AED', 'marker_type' => 'aed', 'colour' => '#dc2626',
            'easting' => 400000, 'northing' => 7700000, 'active' => 1, 'label_visible' => 1,
        ];

        $this->actingAs($admin)->patch("/settings/landmarks/{$marker->id}", ['name' => 'Renamed AED', 'active' => 0] + $payload)
            ->assertSessionHasNoErrors();
        $this->assertSame('Renamed AED', $marker->fresh()->name);

        $this->actingAs($admin)->patch("/settings/landmarks/{$marker->id}", ['easting' => 410000] + $payload)
            ->assertSessionHasErrors('easting');
    }

    public function test_changing_an_off_site_marker_to_an_on_site_type_checks_the_boundary(): void
    {
        $this->lease();
        $admin = User::factory()->create(['role' => 'admin']);
        $label = Landmark::create([
            'name' => 'Site access road', 'marker_type' => 'road_label', 'colour' => '#64748b',
            'easting' => 400000, 'northing' => 7700000, 'active' => true, 'label_visible' => true,
        ]);
        $payload = [
            'name' => 'Site access road', 'colour' => '#dc2626',
            'easting' => 400000, 'northing' => 7700000, 'active' => 1, 'label_visible' => 1,
        ];

        $this->actingAs($admin)->patch("/settings/landmarks/{$label->id}", ['marker_type' => 'aed'] + $payload)
            ->assertSessionHasErrors('easting');
        $this->assertSame('road_label', $label->fresh()->marker_type);

        $outsideAed = Landmark::create([
            'name' => 'Old AED', 'marker_type' => 'aed', 'colour' => '#dc2626',
            'easting' => 400000, 'northing' => 7700000, 'active' => true, 'label_visible' => true,
        ]);
        $this->actingAs($admin)->patch("/settings/landmarks/{$outsideAed->id}", ['marker_type' => 'first_aid', 'name' => 'Old AED'] + $payload)
            ->assertSessionHasNoErrors();
        $this->assertSame('first_aid', $outsideAed->fresh()->marker_type);
    }

    public function test_csv_import_flags_a_row_outside_the_site_boundary(): void
    {
        Storage::fake('local');
        $this->lease();
        $admin = User::factory()->create(['role' => 'admin']);
        $csv = "name,code,easting,northing,epsg,aliases\n"
            ."Far tank,T-8,400000,7700000,28350,\n"
            ."Near tank,T-9,476100,7718100,28350,\n";

        $this->actingAs($admin)->post('/settings/locations/import/preview', [
            'file' => UploadedFile::fake()->createWithContent('locations.csv', $csv),
        ])->assertOk()->assertSee('Coordinate is outside the site boundary.');

        $this->assertSame(0, Location::count());
    }

    public function test_csv_import_loads_the_site_boundary_once(): void
    {
        Storage::fake('local');
        $this->lease();
        $admin = User::factory()->create(['role' => 'admin']);
        $csv = "name,code,easting,northing,epsg,aliases\n"
            ."Tank a,A-1,476100,7718100,28350,\n"
            ."Tank b,B-1,476200,7718200,28350,\n"
            ."Tank c,C-1,476300,7718300,28350,\n";

        DB::enableQueryLog();
        $this->actingAs($admin)->post('/settings/locations/import/preview', [
            'file' => UploadedFile::fake()->createWithContent('locations.csv', $csv),
        ])->assertOk();
        $boundaryQueries = collect(DB::getQueryLog())
            ->filter(fn ($query) => str_contains($query['query'], 'from "areas"'));
        DB::disableQueryLog();

        $this->assertCount(1, $boundaryQueries, 'The site boundary loaded more than once for three rows.');
    }

    public function test_points_are_not_checked_when_no_site_boundary_is_loaded(): void
    {
        $this->log(['easting' => 400000, 'northing' => 7700000])->assertSessionHasNoErrors();

        $this->assertSame(1, Entry::count());
    }
}
