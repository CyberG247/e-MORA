<?php

namespace Database\Seeders;

use App\Domains\Compliance\Enums\AccountStatus;
use App\Models\ChatChannel;
use App\Models\ChatMessage;
use App\Models\LocalGovernmentArea;
use App\Models\ObserverAssignment;
use App\Models\ObserverProfile;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DemoUsersSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $jigawa = State::query()->where('code', 'JG')->first();
        $dutse = LocalGovernmentArea::query()->where('code', 'DUT')->first();
        $hadejia = LocalGovernmentArea::query()->where('code', 'HDJ')->first();
        $dutseWard = $dutse ? Ward::query()->where('lga_id', $dutse->id)->first() : null;
        $dutsePu = $dutseWard ? PollingUnit::query()->where('ward_id', $dutseWard->id)->first() : null;
        $hadejiaWard = $hadejia ? Ward::query()->where('lga_id', $hadejia->id)->first() : null;
        $hadejiaPu = $hadejiaWard ? PollingUnit::query()->where('ward_id', $hadejiaWard->id)->first() : null;

        $demoPassword = config('emora.demo_user_password');

        $accounts = [
            ['name' => 'Adebayo Super Admin', 'email' => 'superadmin@emora.local', 'role' => 'super_admin', 'state_id' => $jigawa?->id, 'lga_id' => null, 'ward_id' => null],
            ['name' => 'Dr. Bello State Director', 'email' => 'director@emora.local', 'role' => 'state_director', 'state_id' => $jigawa?->id, 'lga_id' => null, 'ward_id' => null],
            ['name' => 'Aminu Control Manager', 'email' => 'manager@emora.local', 'role' => 'control_room_manager', 'state_id' => $jigawa?->id, 'lga_id' => null, 'ward_id' => null],
            ['name' => 'Suleiman Dutse Coordinator', 'email' => 'dutse.coord@emora.local', 'role' => 'lga_coordinator', 'state_id' => $jigawa?->id, 'lga_id' => $dutse?->id, 'ward_id' => null],
            ['name' => 'Fatima Hadejia Coordinator', 'email' => 'hadejia.coord@emora.local', 'role' => 'lga_coordinator', 'state_id' => $jigawa?->id, 'lga_id' => $hadejia?->id, 'ward_id' => null],
            ['name' => 'Kemi Incident Officer', 'email' => 'incident.officer@emora.local', 'role' => 'incident_response_officer', 'state_id' => $jigawa?->id, 'lga_id' => null, 'ward_id' => null],
            ['name' => 'Bala Evidence Officer', 'email' => 'evidence.officer@emora.local', 'role' => 'evidence_officer', 'state_id' => $jigawa?->id, 'lga_id' => null, 'ward_id' => null],
            ['name' => 'Barr. Zainab Legal Compliance', 'email' => 'legal@emora.local', 'role' => 'legal_compliance_officer', 'state_id' => $jigawa?->id, 'lga_id' => null, 'ward_id' => null],
            ['name' => 'Musa Cybersec Admin', 'email' => 'security@emora.local', 'role' => 'cybersecurity_admin', 'state_id' => $jigawa?->id, 'lga_id' => null, 'ward_id' => null],
            ['name' => 'Sadiq Read-Only Viewer', 'email' => 'viewer@emora.local', 'role' => 'management_viewer', 'state_id' => $jigawa?->id, 'lga_id' => null, 'ward_id' => null],
            ['name' => 'Hauwa Internal Auditor', 'email' => 'auditor@emora.local', 'role' => 'auditor', 'state_id' => $jigawa?->id, 'lga_id' => null, 'ward_id' => null],
            ['name' => 'Ibrahim Field Observer', 'email' => 'observer.dutse@emora.local', 'role' => 'field_observer', 'state_id' => $jigawa?->id, 'lga_id' => $dutse?->id, 'ward_id' => $dutseWard?->id],
            ['name' => 'Aisha Hadejia Agent', 'email' => 'observer.hadejia@emora.local', 'role' => 'field_observer', 'state_id' => $jigawa?->id, 'lga_id' => $hadejia?->id, 'ward_id' => $hadejiaWard?->id],
        ];

        $superAdmin = null;
        $manager = null;
        $dutseCoord = null;
        $hadejiaCoord = null;

        foreach ($accounts as $item) {
            $user = User::query()->updateOrCreate(
                ['email' => $item['email']],
                [
                    'name' => $item['name'],
                    'password' => Hash::make($demoPassword),
                    'email_verified_at' => now(),
                    'account_status' => AccountStatus::ACTIVE,
                    'approved_at' => now(),
                    'password_changed_at' => now(),
                    'assigned_state_id' => $item['state_id'],
                    'assigned_lga_id' => $item['lga_id'],
                    'assigned_ward_id' => $item['ward_id'],
                ]
            );
            $user->syncRoles([$item['role']]);

            if ($item['role'] === 'super_admin') {
                $superAdmin = $user;
            }
            if ($item['email'] === 'manager@emora.local') {
                $manager = $user;
            }
            if ($item['email'] === 'dutse.coord@emora.local') {
                $dutseCoord = $user;
            }
            if ($item['email'] === 'hadejia.coord@emora.local') {
                $hadejiaCoord = $user;
            }
            if ($item['email'] === 'observer.dutse@emora.local' && $jigawa && $dutse) {
                $profile = ObserverProfile::query()->updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'observer_code' => 'EMR-JG-0001',
                        'state_id' => $jigawa->id,
                        'lga_id' => $dutse->id,
                        'ward_id' => $dutseWard?->id,
                        'polling_unit_id' => $dutsePu?->id,
                        'coordinator_user_id' => $dutseCoord?->id,
                        'training_status' => 'completed',
                        'operational_status' => 'active',
                        'emergency_contact_encrypted' => '+2348000000001',
                        'onboarded_at' => now(),
                        'approved_by' => $superAdmin?->id,
                        'approved_at' => now(),
                    ]
                );

                ObserverAssignment::query()->updateOrCreate(
                    ['observer_profile_id' => $profile->id, 'is_current' => true],
                    [
                        'state_id' => $jigawa->id,
                        'lga_id' => $dutse->id,
                        'ward_id' => $dutseWard?->id,
                        'polling_unit_id' => $dutsePu?->id,
                        'assigned_by' => $superAdmin?->id ?? $user->id,
                        'supervisor_user_id' => $dutseCoord?->id,
                        'effective_from' => now(),
                    ]
                );
            }
            if ($item['email'] === 'observer.hadejia@emora.local' && $jigawa && $hadejia) {
                $profile = ObserverProfile::query()->updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'observer_code' => 'EMR-JG-0002',
                        'state_id' => $jigawa->id,
                        'lga_id' => $hadejia->id,
                        'ward_id' => $hadejiaWard?->id,
                        'polling_unit_id' => $hadejiaPu?->id,
                        'coordinator_user_id' => $hadejiaCoord?->id,
                        'training_status' => 'completed',
                        'operational_status' => 'active',
                        'emergency_contact_encrypted' => '+2348000000002',
                        'onboarded_at' => now(),
                        'approved_by' => $superAdmin?->id,
                        'approved_at' => now(),
                    ]
                );

                ObserverAssignment::query()->updateOrCreate(
                    ['observer_profile_id' => $profile->id, 'is_current' => true],
                    [
                        'state_id' => $jigawa->id,
                        'lga_id' => $hadejia->id,
                        'ward_id' => $hadejiaWard?->id,
                        'polling_unit_id' => $hadejiaPu?->id,
                        'assigned_by' => $superAdmin?->id ?? $user->id,
                        'supervisor_user_id' => $hadejiaCoord?->id,
                        'effective_from' => now(),
                    ]
                );
            }
        }

        if ($jigawa) {
            $channel = ChatChannel::query()->firstOrCreate(
                ['slug' => 'jigawa-polling-agents-forum'],
                [
                    'public_id' => (string) Str::uuid(),
                    'name' => 'Jigawa State Polling Agents General Forum',
                    'description' => 'Unified internal group chat forum for all authorised Jigawa polling agents, coordinators, and Control Room staff.',
                    'state_id' => $jigawa->id,
                    'is_active' => true,
                ]
            );

            $starterAuthor = $manager ?? $superAdmin;
            if ($starterAuthor && $channel->messages()->count() === 0) {
                ChatMessage::query()->create([
                    'public_id' => (string) Str::uuid(),
                    'chat_channel_id' => $channel->id,
                    'user_id' => $starterAuthor->id,
                    'topic' => 'guidance',
                    'body' => 'Welcome all Jigawa polling agents! Use this shared group forum to ask questions across all 27 LGAs and coordinate peacefully. Keep messages factual and non-official.',
                    'is_pinned' => true,
                    'is_internal_non_official' => true,
                ]);
            }
        }
    }
}
