<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Entry;
use App\Models\Location;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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

    public function test_points_are_not_checked_when_no_site_boundary_is_loaded(): void
    {
        $this->log(['easting' => 400000, 'northing' => 7700000])->assertSessionHasNoErrors();

        $this->assertSame(1, Entry::count());
    }
}
