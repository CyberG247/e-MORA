<?php

namespace Tests\Feature;

use App\Domains\Compliance\Enums\VerificationStatus;
use App\Models\EvidenceFile;
use App\Models\LocalGovernmentArea;
use App\Models\PollingUnit;
use App\Models\ResultDocumentSubmission;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use Database\Seeders\LagosSampleGeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ResultDocumentReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesAndPermissionsSeeder::class, LagosSampleGeographySeeder::class]);
    }

    public function test_conflicting_independent_submissions_flag_discrepancy_for_human_review_and_stay_non_official(): void
    {
        $state = State::query()->where('code', 'LA')->firstOrFail();
        $ikeja = LocalGovernmentArea::query()->where('code', 'IKJ')->firstOrFail();
        $ward = Ward::query()->where('lga_id', $ikeja->id)->firstOrFail();
        $pu = PollingUnit::query()->where('ward_id', $ward->id)->firstOrFail();

        $officer = User::factory()->create(['assigned_state_id' => $state->id]);
        $officer->assignRole('evidence_officer');

        $director = User::factory()->create(['assigned_state_id' => $state->id]);
        $director->assignRole('state_director');

        $ev1 = EvidenceFile::factory()->create(['state_id' => $state->id, 'lga_id' => $ikeja->id, 'uploader_user_id' => $officer->id]);
        $ev2 = EvidenceFile::factory()->create(['state_id' => $state->id, 'lga_id' => $ikeja->id, 'uploader_user_id' => $officer->id]);

        Sanctum::actingAs($officer);

        $sub1 = $this->postJson('/api/v1/result-documents', [
            'evidence_file_id' => $ev1->id,
            'state_id' => $state->id,
            'lga_id' => $ikeja->id,
            'ward_id' => $ward->id,
            'polling_unit_id' => $pu->id,
            'stated_location_text' => $pu->name,
            'stated_source' => 'Field Observer #1',
            'is_official_result' => true, // Must be ignored/forced false
            'entries' => [
                ['entry_key' => 'PARTY_A', 'entry_label' => 'Party A', 'recorded_value_raw' => '120'],
                ['entry_key' => 'VALID_VOTES', 'entry_label' => 'Total Valid Votes', 'recorded_value_raw' => '250'],
            ],
        ])->assertCreated();

        $this->assertFalse($sub1->json('data.is_official_result'));
        $this->assertFalse($sub1->json('data.discrepancy_flagged'));

        // Second submission with conflicting count for PARTY_A
        $sub2 = $this->postJson('/api/v1/result-documents', [
            'evidence_file_id' => $ev2->id,
            'state_id' => $state->id,
            'lga_id' => $ikeja->id,
            'ward_id' => $ward->id,
            'polling_unit_id' => $pu->id,
            'stated_location_text' => $pu->name,
            'stated_source' => 'Ward Coordinator #2',
            'entries' => [
                ['entry_key' => 'PARTY_A', 'entry_label' => 'Party A', 'recorded_value_raw' => '145'],
                ['entry_key' => 'VALID_VOTES', 'entry_label' => 'Total Valid Votes', 'recorded_value_raw' => '250'],
            ],
        ])->assertCreated();

        $this->assertTrue($sub2->json('data.discrepancy_flagged'));
        $this->assertFalse($sub2->json('data.is_official_result'));

        $firstModel = ResultDocumentSubmission::query()->where('public_id', $sub1->json('data.public_id'))->firstOrFail();
        $this->assertTrue($firstModel->discrepancy_flagged);

        // Human review moves submission to under_review
        Sanctum::actingAs($director);
        $this->postJson("/api/v1/result-documents/{$sub2->json('data.public_id')}/review", [
            'verification_status' => VerificationStatus::UNDER_REVIEW->value,
            'decision' => 'flag_discrepancy',
            'rationale' => 'Comparing original scanned images for transcription clarification.',
        ])->assertOk()->assertJsonPath('data.verification_status', VerificationStatus::UNDER_REVIEW->value);
    }
}
