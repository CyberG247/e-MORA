<?php

namespace Database\Seeders;

use App\Domains\Compliance\Enums\AccountStatus;
use App\Models\LocalGovernmentArea;
use App\Models\ObserverAssignment;
use App\Models\ObserverProfile;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoUsersSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $lagos = State::query()->where('code', 'LA')->first();
        $ikeja = LocalGovernmentArea::query()->where('code', 'IKJ')->first();
        $surulere = LocalGovernmentArea::query()->where('code', 'SUR')->first();
        $ikejaWard = $ikeja ? Ward::query()->where('lga_id', $ikeja->id)->first() : null;
        $ikejaPu = $ikejaWard ? PollingUnit::query()->where('ward_id', $ikejaWard->id)->first() : null;

        $demoPassword = config('emora.demo_user_password');

        $accounts = [
            ['name' => 'Adebayo Super Admin', 'email' => 'superadmin@emora.local', 'role' => 'super_admin', 'state_id' => $lagos?->id, 'lga_id' => null, 'ward_id' => null],
            ['name' => 'Dr. Ngozi State Director', 'email' => 'director@emora.local', 'role' => 'state_director', 'state_id' => $lagos?->id, 'lga_id' => null, 'ward_id' => null],
            ['name' => 'Tunde Control Manager', 'email' => 'manager@emora.local', 'role' => 'control_room_manager', 'state_id' => $lagos?->id, 'lga_id' => null, 'ward_id' => null],
            ['name' => 'Chinedu Ikeja Coordinator', 'email' => 'ikeja.coord@emora.local', 'role' => 'lga_coordinator', 'state_id' => $lagos?->id, 'lga_id' => $ikeja?->id, 'ward_id' => null],
            ['name' => 'Fatima Surulere Coordinator', 'email' => 'surulere.coord@emora.local', 'role' => 'lga_coordinator', 'state_id' => $lagos?->id, 'lga_id' => $surulere?->id, 'ward_id' => null],
            ['name' => 'Kemi Incident Officer', 'email' => 'incident.officer@emora.local', 'role' => 'incident_response_officer', 'state_id' => $lagos?->id, 'lga_id' => null, 'ward_id' => null],
            ['name' => 'Bala Evidence Officer', 'email' => 'evidence.officer@emora.local', 'role' => 'evidence_officer', 'state_id' => $lagos?->id, 'lga_id' => null, 'ward_id' => null],
            ['name' => 'Barr. Funke Legal Compliance', 'email' => 'legal@emora.local', 'role' => 'legal_compliance_officer', 'state_id' => $lagos?->id, 'lga_id' => null, 'ward_id' => null],
            ['name' => 'Musa Cybersec Admin', 'email' => 'security@emora.local', 'role' => 'cybersecurity_admin', 'state_id' => $lagos?->id, 'lga_id' => null, 'ward_id' => null],
            ['name' => 'Sadiq Read-Only Viewer', 'email' => 'viewer@emora.local', 'role' => 'management_viewer', 'state_id' => $lagos?->id, 'lga_id' => null, 'ward_id' => null],
            ['name' => 'Hauwa Internal Auditor', 'email' => 'auditor@emora.local', 'role' => 'auditor', 'state_id' => $lagos?->id, 'lga_id' => null, 'ward_id' => null],
            ['name' => 'Ibrahim Field Observer', 'email' => 'observer.ikeja@emora.local', 'role' => 'field_observer', 'state_id' => $lagos?->id, 'lga_id' => $ikeja?->id, 'ward_id' => $ikejaWard?->id],
        ];

        $superAdmin = null;
        $ikejaCoord = null;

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
            if ($item['email'] === 'ikeja.coord@emora.local') {
                $ikejaCoord = $user;
            }
            if ($item['role'] === 'field_observer' && $lagos && $ikeja) {
                $profile = ObserverProfile::query()->updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'observer_code' => 'EMR-LA-0001',
                        'state_id' => $lagos->id,
                        'lga_id' => $ikeja->id,
                        'ward_id' => $ikejaWard?->id,
                        'polling_unit_id' => $ikejaPu?->id,
                        'coordinator_user_id' => $ikejaCoord?->id,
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
                        'state_id' => $lagos->id,
                        'lga_id' => $ikeja->id,
                        'ward_id' => $ikejaWard?->id,
                        'polling_unit_id' => $ikejaPu?->id,
                        'assigned_by' => $superAdmin?->id ?? $user->id,
                        'supervisor_user_id' => $ikejaCoord?->id,
                        'effective_from' => now(),
                    ]
                );
            }
        }
    }
}
