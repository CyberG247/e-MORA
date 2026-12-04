<?php

namespace Tests\Feature;

use App\Domains\Compliance\Enums\AccountStatus;
use App\Models\ChatMessage;
use App\Models\LocalGovernmentArea;
use App\Models\State;
use App\Models\User;
use Database\Seeders\IncidentCategorySeeder;
use Database\Seeders\JigawaGeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PollingAgentsForumTest extends TestCase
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

    public function test_polling_agents_from_different_lgas_can_chat_and_reply_in_shared_group_forum_via_api(): void
    {
        $state = State::query()->where('code', 'JG')->firstOrFail();
        $dutse = LocalGovernmentArea::query()->where('code', 'DUT')->firstOrFail();
        $hadejia = LocalGovernmentArea::query()->where('code', 'HDJ')->firstOrFail();

        $dutseAgent = User::factory()->create([
            'name' => 'Ibrahim Dutse Agent',
            'assigned_state_id' => $state->id,
            'assigned_lga_id' => $dutse->id,
            'account_status' => AccountStatus::ACTIVE,
        ]);
        $dutseAgent->assignRole('field_observer');

        $hadejiaAgent = User::factory()->create([
            'name' => 'Aisha Hadejia Agent',
            'assigned_state_id' => $state->id,
            'assigned_lga_id' => $hadejia->id,
            'account_status' => AccountStatus::ACTIVE,
        ]);
        $hadejiaAgent->assignRole('field_observer');

        Sanctum::actingAs($dutseAgent);
        $postRes = $this->postJson('/api/v1/forum/messages', [
            'topic' => 'accreditation',
            'body' => 'Has accreditation started smoothly in other LGAs across Jigawa?',
        ]);

        $postRes->assertCreated()
            ->assertJsonPath('data.topic', 'accreditation')
            ->assertJsonPath('data.author_name', 'Ibrahim Dutse Agent')
            ->assertJsonPath('data.author_lga', 'Dutse');

        $questionId = $postRes->json('data.id');

        Sanctum::actingAs($hadejiaAgent);
        $listRes = $this->getJson('/api/v1/forum/messages')->assertOk();
        $listRes->assertJsonPath('data.can_post', true)
            ->assertJsonPath('data.messages.0.body', 'Has accreditation started smoothly in other LGAs across Jigawa?');

        $replyRes = $this->postJson('/api/v1/forum/messages', [
            'topic' => 'accreditation',
            'reply_to_message_id' => $questionId,
            'body' => 'Yes, Hadejia PU-01 queue is calm and orderly.',
        ]);

        $replyRes->assertCreated()
            ->assertJsonPath('data.reply_to.id', $questionId)
            ->assertJsonPath('data.reply_to.author_name', 'Ibrahim Dutse Agent')
            ->assertJsonPath('data.author_lga', 'Hadejia');

        // Incremental polling with after_id returns only newer messages
        $incRes = $this->getJson("/api/v1/forum/messages?after_id={$questionId}")->assertOk();
        $this->assertCount(1, $incRes->json('data.messages'));
        $this->assertEquals('Yes, Hadejia PU-01 queue is calm and orderly.', $incRes->json('data.messages.0.body'));
    }

    public function test_auditor_and_management_viewer_are_read_only_while_control_room_can_pin_and_moderate_with_audit_logs(): void
    {
        $state = State::query()->where('code', 'JG')->firstOrFail();
        $dutse = LocalGovernmentArea::query()->where('code', 'DUT')->firstOrFail();

        $agent = User::factory()->create(['assigned_state_id' => $state->id, 'assigned_lga_id' => $dutse->id]);
        $agent->assignRole('field_observer');

        $manager = User::factory()->create(['assigned_state_id' => $state->id]);
        $manager->assignRole('control_room_manager');

        $auditor = User::factory()->create(['assigned_state_id' => $state->id]);
        $auditor->assignRole('auditor');

        $viewer = User::factory()->create(['assigned_state_id' => $state->id]);
        $viewer->assignRole('management_viewer');

        Sanctum::actingAs($agent);
        $msg = $this->postJson('/api/v1/forum/messages', [
            'topic' => 'general',
            'body' => 'Check water & shade provisions for elderly voters.',
        ])->assertCreated();
        $publicId = $msg->json('data.public_id');

        // Field observer cannot pin or moderate
        $this->postJson("/api/v1/forum/messages/{$publicId}/pin")->assertForbidden();
        $this->postJson("/api/v1/forum/messages/{$publicId}/moderate", ['reason' => 'Not authorised'])->assertForbidden();

        // Auditor & Viewer can read but cannot post, pin, or moderate
        foreach ([$auditor, $viewer] as $readOnlyUser) {
            Sanctum::actingAs($readOnlyUser);
            $this->getJson('/api/v1/forum/messages')
                ->assertOk()
                ->assertJsonPath('data.can_post', false);
            $this->postJson('/api/v1/forum/messages', ['body' => 'Should fail'])->assertForbidden();
            $this->postJson("/api/v1/forum/messages/{$publicId}/pin")->assertForbidden();
        }

        // Control Room Manager can pin & moderate, with immutable audit trail
        Sanctum::actingAs($manager);
        $this->postJson("/api/v1/forum/messages/{$publicId}/pin")
            ->assertOk()
            ->assertJsonPath('data.is_pinned', true);

        $this->postJson("/api/v1/forum/messages/{$publicId}/moderate", [
            'reason' => 'Unverified allegation wording removed',
        ])->assertOk()
            ->assertJsonPath('data.is_moderated_hidden', true)
            ->assertJsonPath('data.body', '[Message hidden by Control Room moderator]');

        // Original text preserved in database for audit
        $this->assertDatabaseHas('chat_messages', [
            'public_id' => $publicId,
            'body' => 'Check water & shade provisions for elderly voters.',
            'is_moderated_hidden' => true,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $manager->id,
            'action' => 'chat.message_pinned',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $manager->id,
            'action' => 'chat.message_moderated',
        ]);
    }

    public function test_embedded_forum_renders_in_polling_agent_portal_standalone_forum_and_filament_admin(): void
    {
        $state = State::query()->where('code', 'JG')->firstOrFail();
        $dutse = LocalGovernmentArea::query()->where('code', 'DUT')->firstOrFail();

        $agent = User::factory()->create(['assigned_state_id' => $state->id, 'assigned_lga_id' => $dutse->id]);
        $agent->assignRole('field_observer');

        $manager = User::factory()->create(['assigned_state_id' => $state->id]);
        $manager->assignRole('control_room_manager');

        // Polling agent portal /emergency has embedded forum + standalone /forum + web post
        $this->actingAs($agent)->get('/emergency')
            ->assertOk()
            ->assertSee('emora-agents-forum')
            ->assertSee('Jigawa State Polling Agents General Forum');

        $this->actingAs($agent)->get('/forum')
            ->assertOk()
            ->assertSee('emora-agents-forum');

        $this->actingAs($agent)->postJson('/forum/messages', [
            'topic' => 'logistics',
            'body' => 'Battery pack replacement arrived cleanly at Dutse W01.',
        ])->assertCreated()
            ->assertJsonPath('data.topic', 'logistics');

        // Control Room Admin page /admin/polling-agents-forum renders embedded forum & sees agent post
        $this->actingAs($manager)->get('/admin/polling-agents-forum')
            ->assertOk()
            ->assertSee('emora-agents-forum')
            ->assertSee('Polling Agents Group Chat Forum');

        $this->actingAs($manager)->getJson('/forum/messages')
            ->assertOk()
            ->assertJsonPath('data.messages.0.body', 'Battery pack replacement arrived cleanly at Dutse W01.');
    }
}
