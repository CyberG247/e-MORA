<?php

namespace Tests\Feature;

use App\Domains\Compliance\Exceptions\ImmutableFieldException;
use App\Models\LocalGovernmentArea;
use App\Models\Observation;
use App\Models\State;
use App\Models\User;
use Database\Seeders\LagosSampleGeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ObservationAndOfflineSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesAndPermissionsSeeder::class, LagosSampleGeographySeeder::class]);
    }

    public function test_idempotent_observation_submission_and_batch_sync_deduplication(): void
    {
        $state = State::query()->where('code', 'LA')->firstOrFail();
        $ikeja = LocalGovernmentArea::query()->where('code', 'IKJ')->firstOrFail();

        $observer = User::factory()->create([
            'assigned_state_id' => $state->id,
            'assigned_lga_id' => $ikeja->id,
        ]);
        $observer->assignRole('field_observer');

        Sanctum::actingAs($observer);

        $clientUuid = (string) Str::uuid();
        $capturedAt = '2026-12-04T08:15:00Z';

        $first = $this->postJson('/api/v1/observations', [
            'client_uuid' => $clientUuid,
            'category' => 'opening_time',
            'urgency' => 'low',
            'description' => 'Station opened orderly at 08:15 WAT with calm queue.',
            'original_captured_at' => $capturedAt,
            'location_consent_granted' => true,
            'latitude' => 6.6018,
            'longitude' => 3.3515,
        ]);

        $first->assertCreated()
            ->assertJsonPath('data.is_internal_non_official', true)
            ->assertJsonPath('meta.deduplicated', false);

        // Retry with same client_uuid must deduplicate instead of creating duplicate row.
        $second = $this->postJson('/api/v1/observations', [
            'client_uuid' => $clientUuid,
            'category' => 'opening_time',
            'description' => 'Station opened orderly at 08:15 WAT with calm queue.',
        ]);

        $second->assertOk()->assertJsonPath('meta.deduplicated', true);
        $this->assertEquals(1, Observation::query()->where('client_uuid', $clientUuid)->count());

        // Offline sync batch containing 1 duplicate + 1 new item.
        $newUuid = (string) Str::uuid();
        $batch = $this->postJson('/api/v1/sync/batch', [
            'entity_type' => 'observations',
            'items' => [
                [
                    'client_uuid' => $clientUuid,
                    'category' => 'opening_time',
                    'description' => 'Duplicate offline packet.',
                ],
                [
                    'client_uuid' => $newUuid,
                    'category' => 'queue_status',
                    'urgency' => 'medium',
                    'description' => 'Accessibility ramp requested for elderly voters.',
                ],
            ],
        ]);

        $batch->assertOk()
            ->assertJsonPath('data.items_received', 2)
            ->assertJsonPath('data.items_accepted', 1)
            ->assertJsonPath('data.items_deduplicated', 1)
            ->assertJsonPath('data.items_rejected', 0);

        $this->assertDatabaseHas('synchronisation_logs', [
            'user_id' => $observer->id,
            'items_accepted' => 1,
            'items_deduplicated' => 1,
        ]);
    }

    public function test_original_observation_description_and_timestamp_are_immutable(): void
    {
        $obs = Observation::factory()->create();

        $this->expectException(ImmutableFieldException::class);
        $obs->update(['description' => 'Silently altered description']);
    }
}
