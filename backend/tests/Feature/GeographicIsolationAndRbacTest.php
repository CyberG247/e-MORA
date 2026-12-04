<?php

namespace Tests\Feature;

use App\Domains\Compliance\Enums\GeoCoordinateTier;
use App\Models\Incident;
use App\Models\IncidentCategory;
use App\Models\LocalGovernmentArea;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use Database\Seeders\IncidentCategorySeeder;
use Database\Seeders\JigawaGeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GeographicIsolationAndRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RolesAndPermissionsSeeder::class,
            IncidentCategorySeeder::class,
            JigawaGeographySeeder::class,
        ]);
    }

    public function test_lga_coordinator_cannot_access_another_lga_incident_or_list_it(): void
    {
        $state = State::query()->where('code', 'JG')->firstOrFail();
        $dutse = LocalGovernmentArea::query()->where('code', 'DUT')->firstOrFail();
        $hadejia = LocalGovernmentArea::query()->where('code', 'HDJ')->firstOrFail();
        $hadejiaWard = Ward::query()->where('lga_id', $hadejia->id)->firstOrFail();

        $dutseCoord = User::factory()->create([
            'assigned_state_id' => $state->id,
            'assigned_lga_id' => $dutse->id,
        ]);
        $dutseCoord->assignRole('lga_coordinator');

        $hadejiaReporter = User::factory()->create([
            'assigned_state_id' => $state->id,
            'assigned_lga_id' => $hadejia->id,
        ]);
        $hadejiaReporter->assignRole('field_observer');

        $hadejiaIncident = Incident::factory()->create([
            'incident_category_id' => IncidentCategory::first()->id,
            'reporter_user_id' => $hadejiaReporter->id,
            'state_id' => $state->id,
            'lga_id' => $hadejia->id,
            'ward_id' => $hadejiaWard->id,
            'latitude' => 12.4561234,
            'longitude' => 10.0441234,
        ]);

        Sanctum::actingAs($dutseCoord);

        $this->getJson('/api/v1/incidents')
            ->assertOk()
            ->assertJsonCount(0, 'data.data');

        $this->getJson("/api/v1/incidents/{$hadejiaIncident->public_id}")
            ->assertForbidden();
    }

    public function test_auditor_is_strictly_read_only_across_mutations(): void
    {
        $state = State::query()->where('code', 'JG')->firstOrFail();
        $dutse = LocalGovernmentArea::query()->where('code', 'DUT')->firstOrFail();
        $auditor = User::factory()->create(['assigned_state_id' => $state->id]);
        $auditor->assignRole('auditor');

        $incident = Incident::factory()->create([
            'incident_category_id' => IncidentCategory::first()->id,
            'state_id' => $state->id,
            'lga_id' => $dutse->id,
        ]);

        Sanctum::actingAs($auditor);

        $this->getJson('/api/v1/incidents')->assertOk();
        $this->getJson('/api/v1/audit-logs')->assertOk();

        $this->postJson('/api/v1/observations', [
            'client_uuid' => fake()->uuid(),
            'category' => 'process_observation',
            'description' => 'Auditor should not be able to submit observations.',
        ])->assertForbidden();

        $this->postJson("/api/v1/incidents/{$incident->public_id}/transition", [
            'lifecycle_status' => 'under_review',
            'reason' => 'Auditor attempting mutation.',
        ])->assertForbidden();
    }

    public function test_gis_coordinate_precision_is_redacted_according_to_role(): void
    {
        $state = State::query()->where('code', 'JG')->firstOrFail();
        $dutse = LocalGovernmentArea::query()->where('code', 'DUT')->firstOrFail();
        $ward = Ward::query()->where('lga_id', $dutse->id)->firstOrFail();

        $exactLat = 11.7598765;
        $exactLng = 9.3398765;

        Incident::factory()->create([
            'incident_category_id' => IncidentCategory::first()->id,
            'state_id' => $state->id,
            'lga_id' => $dutse->id,
            'ward_id' => $ward->id,
            'latitude' => $exactLat,
            'longitude' => $exactLng,
        ]);

        // 1. State Director -> EXACT coordinates
        $director = User::factory()->create(['assigned_state_id' => $state->id]);
        $director->assignRole('state_director');
        Sanctum::actingAs($director);

        $exactResp = $this->getJson('/api/v1/gis/geojson')->assertOk();
        $this->assertSame(GeoCoordinateTier::EXACT->value, $exactResp->json('data.precision_tier'));
        $this->assertEquals($exactLat, $exactResp->json('data.features.0.geometry.coordinates.1'));

        // 2. LGA Coordinator -> WARD_CENTROID only (exact coords redacted)
        $lgaCoord = User::factory()->create(['assigned_state_id' => $state->id, 'assigned_lga_id' => $dutse->id]);
        $lgaCoord->assignRole('lga_coordinator');
        Sanctum::actingAs($lgaCoord);

        $wardResp = $this->getJson('/api/v1/gis/geojson')->assertOk();
        $this->assertSame(GeoCoordinateTier::WARD_CENTROID->value, $wardResp->json('data.precision_tier'));
        $this->assertNotEquals($exactLat, $wardResp->json('data.features.0.geometry.coordinates.1'));
        $this->assertEquals($ward->center_lat, $wardResp->json('data.features.0.geometry.coordinates.1'));

        // 3. Management Viewer -> LGA_AGGREGATE
        $viewer = User::factory()->create(['assigned_state_id' => $state->id]);
        $viewer->assignRole('management_viewer');
        Sanctum::actingAs($viewer);

        $aggResp = $this->getJson('/api/v1/gis/geojson')->assertOk();
        $this->assertSame(GeoCoordinateTier::LGA_AGGREGATE->value, $aggResp->json('data.precision_tier'));
        $this->assertSame(1, $aggResp->json('data.features.0.properties.incident_count'));

        // 4. Field Observer -> Forbidden from GIS situational map
        $observer = User::factory()->create(['assigned_state_id' => $state->id, 'assigned_lga_id' => $dutse->id]);
        $observer->assignRole('field_observer');
        Sanctum::actingAs($observer);

        $this->getJson('/api/v1/gis/geojson')->assertForbidden();
    }
}
