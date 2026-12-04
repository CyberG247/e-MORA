<?php

namespace Tests\Feature;

use App\Domains\Compliance\Enums\AccountStatus;
use App\Models\EmergencyAlert;
use App\Models\LocalGovernmentArea;
use App\Models\ObserverProfile;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use Database\Seeders\IncidentCategorySeeder;
use Database\Seeders\JigawaGeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EmergencyAlertSosTest extends TestCase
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

    public function test_polling_agent_can_trigger_emergency_sos_via_api_creating_critical_incident_priority_notifications_and_audit_log(): void
    {
        $state = State::query()->where('code', 'JG')->firstOrFail();
        $dutse = LocalGovernmentArea::query()->where('code', 'DUT')->firstOrFail();
        $hadejia = LocalGovernmentArea::query()->where('code', 'HDJ')->firstOrFail();
        $ward = Ward::query()->where('lga_id', $dutse->id)->firstOrFail();
        $pu = PollingUnit::query()->where('ward_id', $ward->id)->firstOrFail();

        $superAdmin = User::factory()->create(['assigned_state_id' => $state->id, 'account_status' => AccountStatus::ACTIVE]);
        $superAdmin->assignRole('super_admin');

        $director = User::factory()->create(['assigned_state_id' => $state->id, 'account_status' => AccountStatus::ACTIVE]);
        $director->assignRole('state_director');

        $manager = User::factory()->create(['assigned_state_id' => $state->id, 'account_status' => AccountStatus::ACTIVE]);
        $manager->assignRole('control_room_manager');

        $responseOfficer = User::factory()->create(['assigned_state_id' => $state->id, 'account_status' => AccountStatus::ACTIVE]);
        $responseOfficer->assignRole('incident_response_officer');

        $dutseCoord = User::factory()->create([
            'assigned_state_id' => $state->id,
            'assigned_lga_id' => $dutse->id,
            'account_status' => AccountStatus::ACTIVE,
        ]);
        $dutseCoord->assignRole('lga_coordinator');

        $hadejiaCoord = User::factory()->create([
            'assigned_state_id' => $state->id,
            'assigned_lga_id' => $hadejia->id,
            'account_status' => AccountStatus::ACTIVE,
        ]);
        $hadejiaCoord->assignRole('lga_coordinator');

        $observer = User::factory()->create([
            'assigned_state_id' => $state->id,
            'assigned_lga_id' => $dutse->id,
            'assigned_ward_id' => $ward->id,
            'account_status' => AccountStatus::ACTIVE,
        ]);
        $observer->assignRole('field_observer');

        ObserverProfile::query()->create([
            'public_id' => (string) Str::uuid(),
            'user_id' => $observer->id,
            'observer_code' => 'EMR-JG-SOS-1',
            'state_id' => $state->id,
            'lga_id' => $dutse->id,
            'ward_id' => $ward->id,
            'polling_unit_id' => $pu->id,
            'training_status' => 'completed',
            'operational_status' => 'active',
        ]);

        Sanctum::actingAs($observer);
        $clientUuid = (string) Str::uuid();

        $res = $this->postJson('/api/v1/emergency-alerts', [
            'client_uuid' => $clientUuid,
            'emergency_type' => 'ballot_box_snatching',
            'description' => 'Thugs attempting to seize ballot box at polling unit gate.',
            'location_consent_granted' => true,
            'latitude' => 11.7562,
            'longitude' => 9.3389,
        ]);

        $res->assertCreated()
            ->assertJsonPath('data.alert.emergency_type', 'ballot_box_snatching')
            ->assertJsonPath('data.alert.status', 'active')
            ->assertJsonPath('data.incident.severity', 'critical')
            ->assertJsonPath('data.incident.immediate_safety_concern', true)
            ->assertJsonPath('data.incident.verification_status', 'submitted')
            ->assertJsonPath('data.incident.is_internal_non_official', true);

        $this->assertDatabaseHas('emergency_alerts', [
            'reporter_user_id' => $observer->id,
            'lga_id' => $dutse->id,
            'polling_unit_id' => $pu->id,
            'emergency_type' => 'ballot_box_snatching',
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $observer->id,
            'action' => 'emergency.sos_triggered',
        ]);

        $this->assertEquals(1, $superAdmin->notifications()->count());
        $this->assertEquals(1, $director->notifications()->count());
        $this->assertEquals(1, $manager->notifications()->count());
        $this->assertEquals(1, $responseOfficer->notifications()->count());
        $this->assertEquals(1, $dutseCoord->notifications()->count());
        $this->assertEquals(0, $hadejiaCoord->notifications()->count());

        // Idempotent retry on duplicate client_uuid
        $this->postJson('/api/v1/emergency-alerts', [
            'client_uuid' => $clientUuid,
            'emergency_type' => 'ballot_box_snatching',
            'description' => 'Duplicate retry.',
        ])->assertOk()->assertJsonPath('meta.deduplicated', true);

        $this->assertEquals(1, EmergencyAlert::query()->count());
    }

    public function test_control_room_alarm_feed_and_acknowledgment_enforce_geo_isolation_and_rbac(): void
    {
        $state = State::query()->where('code', 'JG')->firstOrFail();
        $dutse = LocalGovernmentArea::query()->where('code', 'DUT')->firstOrFail();
        $hadejia = LocalGovernmentArea::query()->where('code', 'HDJ')->firstOrFail();
        $ward = Ward::query()->where('lga_id', $dutse->id)->firstOrFail();

        $observer = User::factory()->create([
            'assigned_state_id' => $state->id,
            'assigned_lga_id' => $dutse->id,
            'assigned_ward_id' => $ward->id,
        ]);
        $observer->assignRole('field_observer');

        Sanctum::actingAs($observer);
        $created = $this->postJson('/api/v1/emergency-alerts', [
            'emergency_type' => 'election_violence',
            'description' => 'Physical altercation outside polling perimeter.',
        ])->assertCreated();
        $alertPublicId = $created->json('data.alert.public_id');
        Auth::shouldUse('web');
        Auth::forgetGuards();

        $manager = User::factory()->create(['assigned_state_id' => $state->id]);
        $manager->assignRole('control_room_manager');

        $dutseCoord = User::factory()->create(['assigned_state_id' => $state->id, 'assigned_lga_id' => $dutse->id]);
        $dutseCoord->assignRole('lga_coordinator');

        $hadejiaCoord = User::factory()->create(['assigned_state_id' => $state->id, 'assigned_lga_id' => $hadejia->id]);
        $hadejiaCoord->assignRole('lga_coordinator');

        $auditor = User::factory()->create(['assigned_state_id' => $state->id]);
        $auditor->assignRole('auditor');

        $cyber = User::factory()->create(['assigned_state_id' => $state->id]);
        $cyber->assignRole('cybersecurity_admin');

        // Active feed shows SOS to Control Room & Dutse LGA Coordinator, hidden from Hadejia LGA Coordinator, 403 for CyberAdmin
        $this->actingAs($manager)->get('/admin')
            ->assertOk()
            ->assertSee('emora-emergency-alarm-overlay')
            ->assertSee('AudioContext');

        $this->actingAs($manager)->getJson('/admin/emergency-alerts/active')
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('data.0.public_id', $alertPublicId);

        $this->actingAs($dutseCoord)->getJson('/admin/emergency-alerts/active')
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('data.0.coordinate_precision', 'ward_centroid');

        $this->actingAs($hadejiaCoord)->getJson('/admin/emergency-alerts/active')
            ->assertOk()
            ->assertJsonPath('count', 0);

        $this->actingAs($cyber)->getJson('/admin/emergency-alerts/active')->assertForbidden();

        // Auditor is read-only and cannot acknowledge
        $this->actingAs($auditor)
            ->postJson("/admin/emergency-alerts/{$alertPublicId}/acknowledge", ['notes' => 'Auditor test'])
            ->assertForbidden();

        // Control Room Manager acknowledges and silences the active alarm
        $this->actingAs($manager)
            ->postJson("/admin/emergency-alerts/{$alertPublicId}/acknowledge", ['notes' => 'Rapid response team alerted.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'acknowledged');

        $this->actingAs($manager)->getJson('/admin/emergency-alerts/active')
            ->assertOk()
            ->assertJsonPath('count', 0);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $manager->id,
            'action' => 'emergency.sos_acknowledged',
        ]);
    }

    public function test_polling_agent_web_emergency_portal_login_and_sos_submission(): void
    {
        $state = State::query()->where('code', 'JG')->firstOrFail();
        $dutse = LocalGovernmentArea::query()->where('code', 'DUT')->firstOrFail();
        $ward = Ward::query()->where('lga_id', $dutse->id)->firstOrFail();

        $observer = User::factory()->create([
            'assigned_state_id' => $state->id,
            'assigned_lga_id' => $dutse->id,
            'assigned_ward_id' => $ward->id,
            'password' => Hash::make('SecretPass@2026!'),
        ]);
        $observer->assignRole('field_observer');

        $this->get('/emergency/login')->assertOk()->assertSee('Direct Field SOS Sign-In');

        $this->post('/emergency/login', [
            'email' => $observer->email,
            'password' => 'SecretPass@2026!',
        ])->assertRedirect('/emergency');

        $this->get('/emergency')
            ->assertOk()
            ->assertSee('Trigger Emergency SOS Alert')
            ->assertSee('Ballot Box Snatching / Stealing');

        $this->post('/emergency/report', [
            'emergency_type' => 'thugs_intimidation',
            'description' => 'Group of thugs intimidating voters outside ward perimeter.',
        ])->assertRedirect('/emergency');

        $this->assertDatabaseHas('emergency_alerts', [
            'reporter_user_id' => $observer->id,
            'emergency_type' => 'thugs_intimidation',
            'status' => 'active',
        ]);

        // Auditor is blocked from /emergency submission portal
        $auditor = User::factory()->create(['assigned_state_id' => $state->id]);
        $auditor->assignRole('auditor');
        $this->actingAs($auditor)->get('/emergency')->assertForbidden();
    }
}
