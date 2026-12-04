<?php

namespace Tests\Feature;

use App\Domains\Compliance\Enums\VerificationStatus;
use App\Models\Incident;
use App\Models\IncidentCategory;
use App\Models\LocalGovernmentArea;
use App\Models\State;
use App\Models\User;
use Database\Seeders\IncidentCategorySeeder;
use Database\Seeders\JigawaGeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AiAdvisoryIntegrationTest extends TestCase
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

    public function test_ai_advisory_stores_machine_generated_flag_without_altering_verification_status(): void
    {
        Http::fake([
            '*/api/v1/categorise' => Http::response([
                'suggested_category' => 'communications-outage',
                'confidence_hint' => 0.81,
                'completeness_missing_fields' => [],
                'machine_generated_advisory' => true,
                'requires_human_review' => true,
                'advisory_disclaimer' => 'Machine-generated advisory assistance only.',
            ], 200),
            '*/api/v1/summarise' => Http::response([
                'summary' => 'Cellular signal dropped around Dutse Central Ward.',
                'machine_generated_advisory' => true,
                'requires_human_review' => true,
            ], 200),
        ]);

        $state = State::query()->where('code', 'JG')->firstOrFail();
        $dutse = LocalGovernmentArea::query()->where('code', 'DUT')->firstOrFail();

        $manager = User::factory()->create(['assigned_state_id' => $state->id]);
        $manager->assignRole('control_room_manager');

        $incident = Incident::factory()->create([
            'incident_category_id' => IncidentCategory::first()->id,
            'state_id' => $state->id,
            'lga_id' => $dutse->id,
            'description' => 'Cellular signal dropped around Dutse Central Ward at 09:00 WAT.',
            'verification_status' => VerificationStatus::SUBMITTED,
        ]);

        Sanctum::actingAs($manager);
        $res = $this->postJson("/api/v1/incidents/{$incident->public_id}/ai-advisory");

        $res->assertOk()
            ->assertJsonPath('data.verification_status', VerificationStatus::SUBMITTED->value)
            ->assertJsonPath('data.advisory.machine_generated_advisory', true)
            ->assertJsonPath('data.advisory.requires_human_review', true);

        $incident->refresh();
        $this->assertEquals(VerificationStatus::SUBMITTED, $incident->verification_status);
        $this->assertTrue($incident->ai_advisory_payload['machine_generated_advisory']);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $manager->id,
            'action' => 'incident.ai_advisory_generated',
        ]);
    }

    public function test_ai_advisory_degrades_gracefully_when_service_is_unreachable_and_blocks_unauthorized_roles(): void
    {
        Http::fake([
            '*' => Http::response('Service Unavailable', 503),
        ]);

        $state = State::query()->where('code', 'JG')->firstOrFail();
        $dutse = LocalGovernmentArea::query()->where('code', 'DUT')->firstOrFail();

        $incident = Incident::factory()->create([
            'incident_category_id' => IncidentCategory::first()->id,
            'state_id' => $state->id,
            'lga_id' => $dutse->id,
        ]);

        $manager = User::factory()->create(['assigned_state_id' => $state->id]);
        $manager->assignRole('control_room_manager');
        Sanctum::actingAs($manager);

        $this->postJson("/api/v1/incidents/{$incident->public_id}/ai-advisory")
            ->assertOk()
            ->assertJsonPath('data.advisory.available', false)
            ->assertJsonPath('data.advisory.machine_generated_advisory', true);

        $auditor = User::factory()->create(['assigned_state_id' => $state->id]);
        $auditor->assignRole('auditor');
        Sanctum::actingAs($auditor);
        $this->postJson("/api/v1/incidents/{$incident->public_id}/ai-advisory")->assertForbidden();

        $observer = User::factory()->create(['assigned_state_id' => $state->id, 'assigned_lga_id' => $dutse->id]);
        $observer->assignRole('field_observer');
        Sanctum::actingAs($observer);
        $this->postJson("/api/v1/incidents/{$incident->public_id}/ai-advisory")->assertForbidden();
    }
}
