<?php

namespace Tests\Feature;

use App\Domains\Compliance\Enums\AccountStatus;
use App\Filament\Resources\AuditLogResource;
use App\Filament\Resources\IncidentResource\Pages\ListIncidents;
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
use Livewire\Livewire;
use Tests\TestCase;

class FilamentControlRoomTest extends TestCase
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

    public function test_landing_page_and_admin_login_display_emora_nigerian_green_white_branding_and_non_official_banner(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('E-Mora')
            ->assertSee('#008751')
            ->assertSee('Not Affiliated with INEC');

        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('E-Mora')
            ->assertSee('Internal Party Observation System');
    }

    public function test_all_six_command_dashboards_render_for_their_respective_roles(): void
    {
        $state = State::query()->where('code', 'JG')->firstOrFail();
        $dutse = LocalGovernmentArea::query()->where('code', 'DUT')->firstOrFail();

        $cases = [
            ['super_admin', null, 'Super Administrator Command'],
            ['state_director', null, 'State Operations Director Command'],
            ['control_room_manager', null, 'Control Room Manager Command'],
            ['lga_coordinator', $dutse->id, 'LGA Coordinator Command'],
            ['incident_response_officer', null, 'Incident Response Command'],
            ['auditor', null, 'Auditor Compliance Command'],
        ];

        foreach ($cases as [$role, $lgaId, $expectedTitle]) {
            $user = User::factory()->create([
                'assigned_state_id' => $state->id,
                'assigned_lga_id' => $lgaId,
                'account_status' => AccountStatus::ACTIVE,
            ]);
            $user->assignRole($role);

            $this->actingAs($user)
                ->get('/admin')
                ->assertOk()
                ->assertSee($expectedTitle)
                ->assertSee('Non-Official Data');
        }
    }

    public function test_field_observer_pending_and_suspended_users_are_blocked_from_admin_panel(): void
    {
        $observer = User::factory()->create();
        $observer->assignRole('field_observer');

        $pending = User::factory()->pendingApproval()->create();
        $pending->assignRole('control_room_manager');

        $suspended = User::factory()->suspended()->create();
        $suspended->assignRole('state_director');

        $this->actingAs($observer)->get('/admin')->assertForbidden();
        $this->actingAs($pending)->get('/admin')->assertForbidden();
        $this->actingAs($suspended)->get('/admin')->assertForbidden();
    }

    public function test_filament_incident_resource_enforces_geo_isolation_for_lga_coordinator(): void
    {
        $state = State::query()->where('code', 'JG')->firstOrFail();
        $dutse = LocalGovernmentArea::query()->where('code', 'DUT')->firstOrFail();
        $hadejia = LocalGovernmentArea::query()->where('code', 'HDJ')->firstOrFail();

        $dutseCoord = User::factory()->create(['assigned_state_id' => $state->id, 'assigned_lga_id' => $dutse->id]);
        $dutseCoord->assignRole('lga_coordinator');

        $dutseIncident = Incident::factory()->create([
            'incident_category_id' => IncidentCategory::first()->id,
            'state_id' => $state->id,
            'lga_id' => $dutse->id,
            'title' => 'Dutse Queue Incident',
        ]);

        $hadejiaIncident = Incident::factory()->create([
            'incident_category_id' => IncidentCategory::first()->id,
            'state_id' => $state->id,
            'lga_id' => $hadejia->id,
            'title' => 'Hadejia Restricted Incident',
        ]);

        $this->actingAs($dutseCoord);

        Livewire::test(ListIncidents::class)
            ->assertCanSeeTableRecords([$dutseIncident])
            ->assertCanNotSeeTableRecords([$hadejiaIncident]);

        $this->get("/admin/incidents/{$dutseIncident->id}")->assertOk();
        $this->assertContains($this->get("/admin/incidents/{$hadejiaIncident->id}")->status(), [403, 404]);
    }

    public function test_auditor_can_view_audit_logs_read_only_and_cannot_mutate(): void
    {
        $auditor = User::factory()->create();
        $auditor->assignRole('auditor');

        $this->actingAs($auditor)
            ->get('/admin/audit-logs')
            ->assertOk()
            ->assertSee('Audit Ledger');

        $this->assertFalse(AuditLogResource::canCreate());
        $this->assertFalse(AuditLogResource::canEdit(null));
        $this->assertFalse(AuditLogResource::canDelete(null));
        $this->assertFalse(AuditLogResource::canDeleteAny());
    }

    public function test_gis_page_and_data_endpoint_enforce_role_precision_tiers(): void
    {
        $state = State::query()->where('code', 'JG')->firstOrFail();
        $dutse = LocalGovernmentArea::query()->where('code', 'DUT')->firstOrFail();
        $ward = Ward::query()->where('lga_id', $dutse->id)->firstOrFail();

        Incident::factory()->create([
            'incident_category_id' => IncidentCategory::first()->id,
            'state_id' => $state->id,
            'lga_id' => $dutse->id,
            'ward_id' => $ward->id,
            'latitude' => 11.7555555,
            'longitude' => 9.3355555,
        ]);

        $director = User::factory()->create(['assigned_state_id' => $state->id]);
        $director->assignRole('state_director');

        $this->actingAs($director)->get('/admin/gis-operational-map')
            ->assertOk()
            ->assertSee('EXACT')
            ->assertSee('emora-blink-dot');
        $this->actingAs($director)->getJson('/admin/gis/data')->assertOk()->assertJsonPath('data.precision_tier', 'exact');
        $this->actingAs($director)->getJson('/admin/gis/geography')
            ->assertOk()
            ->assertJsonPath('data.summary.lgas', 27)
            ->assertJsonPath('data.summary.wards', 287)
            ->assertJsonPath('data.summary.polling_units', 4509);

        $lgaCoord = User::factory()->create(['assigned_state_id' => $state->id, 'assigned_lga_id' => $dutse->id]);
        $lgaCoord->assignRole('lga_coordinator');
        $this->actingAs($lgaCoord)->getJson('/admin/gis/data')->assertOk()->assertJsonPath('data.precision_tier', 'ward_centroid');
        $this->actingAs($lgaCoord)->getJson('/admin/gis/geography')
            ->assertOk()
            ->assertJsonPath('data.precision_tier', 'ward_centroid')
            ->assertJsonCount(0, 'data.polling_units');

        $cyber = User::factory()->create();
        $cyber->assignRole('cybersecurity_admin');
        $this->actingAs($cyber)->get('/admin/gis-operational-map')->assertForbidden();
        $this->actingAs($cyber)->getJson('/admin/gis/data')->assertForbidden();
        $this->actingAs($cyber)->getJson('/admin/gis/geography')->assertForbidden();
    }

    public function test_report_exports_generate_valid_pdf_xlsx_and_csv_with_non_official_disclaimers_and_audit_log(): void
    {
        $state = State::query()->where('code', 'JG')->firstOrFail();
        $dutse = LocalGovernmentArea::query()->where('code', 'DUT')->firstOrFail();

        Incident::factory()->create([
            'incident_category_id' => IncidentCategory::first()->id,
            'state_id' => $state->id,
            'lga_id' => $dutse->id,
            'title' => 'Sample Export Incident',
        ]);

        $director = User::factory()->create(['assigned_state_id' => $state->id]);
        $director->assignRole('state_director');
        Sanctum::actingAs($director);

        // 1. PDF export
        $pdfResp = $this->get('/api/v1/reports/export?type=incident_distribution&format=pdf');
        $pdfResp->assertOk();
        $this->assertStringStartsWith('%PDF', $pdfResp->getContent());

        // 2. XLSX export (ZIP PK header)
        $xlsxResp = $this->get('/api/v1/reports/export?type=geographic_coverage&format=xlsx');
        $xlsxResp->assertOk();
        $this->assertStringStartsWith('PK', $xlsxResp->getContent());

        // 3. CSV export
        $csvResp = $this->get('/api/v1/reports/export?type=incident_distribution&format=csv');
        $csvResp->assertOk();
        $this->assertStringContainsString('INTERNAL PARTY OBSERVATION', $csvResp->getContent());
        $this->assertStringContainsString('Sample Export Incident', $csvResp->getContent());

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $director->id,
            'action' => 'report.exported',
        ]);

        // State Director lacks audit.export -> 403 on audit_activity
        $this->getJson('/api/v1/reports/export?type=audit_activity&format=csv')->assertForbidden();
    }
}
