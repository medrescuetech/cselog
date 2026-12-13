<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\Landmark;
use App\Models\Location;
use App\Models\User;
use App\Support\Mga50;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * F-02: manual coordinates must fall inside the MGA Zone 50 metre grid (EPSG:28350).
 * The limits are the ones LocationSettingsController already applied to the location form.
 */
class CoordinateBoundsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private User $admin;
    private WorkType $type;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Australia/Perth']);

        $this->user = User::factory()->create(['role' => 'user']);
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->type = WorkType::create([
            'name' => 'Confined Space Entry',
            'colour' => '#d9534f',
            'sort_order' => 1,
            'active' => true,
        ]);
    }

    public function test_entry_logging_rejects_easting_outside_mga50(): void
    {
        foreach ([-1, 1000000] as $easting) {
            $this->actingAs($this->user)
                ->post('/log', $this->entryPayload($easting, 7718000))
                ->assertSessionHasErrors('easting');
        }

        $this->assertSame(0, Entry::count());
    }

    public function test_entry_logging_rejects_northing_outside_mga50(): void
    {
        foreach ([-1, 100000000] as $northing) {
            $this->actingAs($this->user)
                ->post('/log', $this->entryPayload(476000, $northing))
                ->assertSessionHasErrors('northing');
        }

        $this->assertSame(0, Entry::count());
    }

    public function test_entry_logging_accepts_coordinates_on_the_limits(): void
    {
        $this->actingAs($this->user)
            ->post('/log', $this->entryPayload(0, 0))
            ->assertSessionHasNoErrors();

        $this->actingAs($this->user)
            ->post('/log', $this->entryPayload(999999.999, 99999999.999))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Entry::count());
    }

    public function test_map_poi_rejects_coordinates_outside_mga50(): void
    {
        $this->actingAs($this->user)->postJson('/api/landmarks', [
            'name' => 'Far away AED',
            'marker_type' => 'aed',
            'easting' => 1000000,
            'northing' => 100000000,
        ])->assertStatus(422)->assertJsonValidationErrors(['easting', 'northing']);

        $this->assertSame(0, Landmark::count());

        $this->actingAs($this->user)->postJson('/api/landmarks', [
            'name' => 'Site AED',
            'marker_type' => 'aed',
            'easting' => 476000,
            'northing' => 7718000,
        ])->assertCreated();

        $this->assertSame(1, Landmark::count());
    }

    public function test_map_location_rejects_coordinates_outside_mga50(): void
    {
        $this->actingAs($this->user)->postJson('/api/locations', [
            'name' => 'Nowhere pit',
            'easting' => -1,
            'northing' => 100000000,
        ])->assertStatus(422)->assertJsonValidationErrors(['easting', 'northing']);

        $this->assertSame(0, Location::count());

        $this->actingAs($this->user)->postJson('/api/locations', [
            'name' => 'Tank 4',
            'easting' => 476000,
            'northing' => 7718000,
        ])->assertCreated();

        $this->assertSame(1, Location::count());
    }

    public function test_settings_landmark_rejects_coordinates_outside_mga50(): void
    {
        $this->actingAs($this->admin)->post('/settings/landmarks', [
            'name' => 'Nowhere label',
            'marker_type' => 'landmark',
            'colour' => '#2563eb',
            'easting' => -5,
            'northing' => 7718000,
            'active' => '1',
            'label_visible' => '1',
        ])->assertSessionHasErrors('easting');

        $this->assertSame(0, Landmark::count());

        $this->actingAs($this->admin)
            ->post('/settings/landmarks', [
                'name' => 'Gate 3',
                'marker_type' => 'landmark',
                'colour' => '#2563eb',
                'easting' => 476000,
                'northing' => 7718000,
                'active' => '1',
                'label_visible' => '1',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Landmark::count());
    }

    public function test_location_form_inputs_use_the_shared_limits(): void
    {
        $this->actingAs($this->admin)
            ->get('/settings/locations/create')
            ->assertOk()
            ->assertSee('max="'.Mga50::EASTING_MAX.'"', false)
            ->assertSee('max="'.Mga50::NORTHING_MAX.'"', false);
    }

    private function entryPayload(float|int $easting, float|int $northing): array
    {
        return [
            'work_type_id' => $this->type->id,
            'location_label' => 'Other — north pad',
            'easting' => $easting,
            'northing' => $northing,
        ];
    }
}
