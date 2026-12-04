<?php

namespace Tests\Feature;

use App\Models\Incident;
use App\Models\IncidentCategory;
use App\Models\LocalGovernmentArea;
use App\Models\Observation;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use Database\Seeders\IncidentCategorySeeder;
use Database\Seeders\JigawaGeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GeographyAndDashboardTest extends TestCase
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

    public function test_health_endpoint_and_executive_dashboard_return_scoped_non_official_kpis(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('data.status', 'healthy');

        $state = State::query()->where('code', 'JG')->firstOrFail();
        $dutse = LocalGovernmentArea::query()->where('code', 'DUT')->firstOrFail();
        $ward = Ward::query()->where('lga_id', $dutse->id)->firstOrFail();

        $this->assertEquals(27, LocalGovernmentArea::query()->where('state_id', $state->id)->count());

        Observation::factory()->count(2)->create([
            'state_id' => $state->id,
            'lga_id' => $dutse->id,
            'ward_id' => $ward->id,
        ]);

        Incident::factory()->create([
            'incident_category_id' => IncidentCategory::first()->id,
            'state_id' => $state->id,
            'lga_id' => $dutse->id,
            'ward_id' => $ward->id,
            'severity' => 'critical',
        ]);

        $director = User::factory()->create(['assigned_state_id' => $state->id]);
        $director->assignRole('state_director');

        Sanctum::actingAs($director);
        $this->getJson('/api/v1/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('data.is_internal_non_official', true)
            ->assertJsonPath('data.observations.received', 2)
            ->assertJsonPath('data.incidents.critical', 1)
            ->assertJsonPath('data.geography.participating_lgas', 27);
    }

    public function test_geography_csv_dry_run_and_commit_import(): void
    {
        $director = User::factory()->create();
        $director->assignRole('state_director');
        Sanctum::actingAs($director);

        $csv = implode("\n", [
            'state_code,state_name,lga_code,lga_name,ward_code,ward_name,pu_code,pu_name,latitude,longitude,data_source',
            'JG,Jigawa State,DUT,Dutse,DUT-W01,Dutse Central,DUT-W01-PU99,Dutse Sample Annex,11.7562,9.3389,Verified CSV Import',
        ]);

        $this->postJson('/api/v1/geography/import-csv', [
            'csv' => $csv,
            'dry_run' => true,
        ])->assertOk()
            ->assertJsonPath('data.valid_rows', 1)
            ->assertJsonPath('data.imported_polling_units', 0);

        $this->assertNull(PollingUnit::query()->where('code', 'DUT-W01-PU99')->first());

        $this->postJson('/api/v1/geography/import-csv', [
            'csv' => $csv,
            'dry_run' => false,
        ])->assertOk()
            ->assertJsonPath('data.imported_polling_units', 1);

        $this->assertDatabaseHas('polling_units', [
            'code' => 'DUT-W01-PU99',
            'verification_status' => 'unverified',
        ]);
    }
}
