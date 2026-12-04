<?php

namespace Tests\Feature;

use App\Domains\Compliance\Enums\IncidentLifecycleStatus;
use App\Domains\Compliance\Enums\VerificationStatus;
use App\Models\Incident;
use App\Models\IncidentCategory;
use App\Models\LocalGovernmentArea;
use App\Models\State;
use App\Models\User;
use Database\Seeders\IncidentCategorySeeder;
use Database\Seeders\LagosSampleGeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IncidentLifecycleAndComplianceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RolesAndPermissionsSeeder::class,
            IncidentCategorySeeder::class,
            LagosSampleGeographySeeder::class,
        ]);
    }

    public function test_full_incident_lifecycle_with_dual_control_closure_and_immutable_history(): void
    {
        $state = State::query()->where('code', 'LA')->firstOrFail();
        $ikeja = LocalGovernmentArea::query()->where('code', 'IKJ')->firstOrFail();
        $category = IncidentCategory::query()->where('slug', 'communications-outage')->firstOrFail();

        $observer = User::factory()->create(['assigned_state_id' => $state->id, 'assigned_lga_id' => $ikeja->id]);
        $observer->assignRole('field_observer');

        $manager = User::factory()->create(['assigned_state_id' => $state->id]);
        $manager->assignRole('control_room_manager');

        $officer = User::factory()->create(['assigned_state_id' => $state->id]);
        $officer->assignRole('incident_response_officer');

        $legal = User::factory()->create(['assigned_state_id' => $state->id]);
        $legal->assignRole('legal_compliance_officer');

        // 1. Observer reports incident
        Sanctum::actingAs($observer);
        $create = $this->postJson('/api/v1/incidents', [
            'client_uuid' => (string) Str::uuid(),
            'incident_category_id' => $category->id,
            'title' => 'Cellular signal drop around Alausa Ward',
            'description' => 'Mobile data connectivity dropped for 20 minutes; SMS fallback active.',
            'severity' => 'high',
            'people_affected_aggregate' => 0,
            'immediate_safety_concern' => false,
            'requested_response' => 'Monitor communications channel.',
        ])->assertCreated();

        $publicId = $create->json('data.public_id');
        $this->assertTrue($create->json('data.is_internal_non_official'));

        // 2. Manager assigns to Incident Response Officer
        Sanctum::actingAs($manager);
        $this->postJson("/api/v1/incidents/{$publicId}/assign", [
            'assigned_to_user_id' => $officer->id,
            'notes' => 'Follow up via secondary radio/SMS.',
        ])->assertCreated();

        // 3. Invalid jump straight from submitted/assigned to verified_finding is rejected (422)
        Sanctum::actingAs($officer);
        $this->postJson("/api/v1/incidents/{$publicId}/transition", [
            'lifecycle_status' => IncidentLifecycleStatus::VERIFIED->value,
            'verification_status' => VerificationStatus::VERIFIED_FINDING->value,
            'reason' => 'Attempting to skip under_review and corroborated_observation.',
        ])->assertUnprocessable();

        // 4. Valid stepwise transitions: under_review -> corroborated_observation -> resolved
        $this->postJson("/api/v1/incidents/{$publicId}/transition", [
            'lifecycle_status' => IncidentLifecycleStatus::UNDER_REVIEW->value,
            'verification_status' => VerificationStatus::UNDER_REVIEW->value,
            'reason' => 'Officer reviewing field telemetry.',
        ])->assertOk();

        $this->postJson("/api/v1/incidents/{$publicId}/transition", [
            'lifecycle_status' => IncidentLifecycleStatus::VERIFIED->value,
            'verification_status' => VerificationStatus::CORROBORATED_OBSERVATION->value,
            'reason' => 'Corroborated by second observer in adjacent polling unit.',
        ])->assertOk();

        $this->postJson("/api/v1/incidents/{$publicId}/transition", [
            'lifecycle_status' => IncidentLifecycleStatus::RESOLVED->value,
            'verification_status' => VerificationStatus::VERIFIED_FINDING->value,
            'reason' => 'Network restored and observer sync resumed.',
            'resolution_notes' => 'Carrier restored tower after 25 mins.',
        ])->assertOk();

        // 5. Incident Officer lacks incidents.close.approve -> 403
        $this->postJson("/api/v1/incidents/{$publicId}/transition", [
            'lifecycle_status' => IncidentLifecycleStatus::CLOSED->value,
            'verification_status' => VerificationStatus::CLOSED->value,
            'reason' => 'Attempting unauthorized closure.',
        ])->assertForbidden();

        // 6. Independent Legal & Compliance Officer approves closure -> 200
        Sanctum::actingAs($legal);
        $closed = $this->postJson("/api/v1/incidents/{$publicId}/transition", [
            'lifecycle_status' => IncidentLifecycleStatus::CLOSED->value,
            'verification_status' => VerificationStatus::CLOSED->value,
            'reason' => 'Verified and approved for closure.',
        ])->assertOk();

        $this->assertEquals($legal->id, $closed->json('data.closure_approved_by'));

        $incident = Incident::query()->where('public_id', $publicId)->firstOrFail();
        $this->assertGreaterThanOrEqual(6, $incident->statusHistories()->count());
        $this->assertGreaterThanOrEqual(4, $incident->reviews()->count());
    }
}
