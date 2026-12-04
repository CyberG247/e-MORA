<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Audit\AuditService;
use App\Domains\Compliance\Enums\AccountStatus;
use App\Models\ObserverAssignment;
use App\Models\ObserverProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ObserverController extends ApiController
{
    public function store(Request $request, AuditService $audit): JsonResponse
    {
        $this->authorize('create', ObserverProfile::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30', 'unique:users,phone'],
            'password' => ['required', 'string', 'min:12'],
            'observer_code' => ['required', 'string', 'max:40', 'unique:observer_profiles,observer_code'],
            'state_id' => ['required', 'integer', 'exists:states,id'],
            'lga_id' => ['required', 'integer', 'exists:local_government_areas,id'],
            'ward_id' => ['nullable', 'integer', 'exists:wards,id'],
            'polling_unit_id' => ['nullable', 'integer', 'exists:polling_units,id'],
            'coordinator_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'emergency_contact' => ['nullable', 'string', 'max:120'],
        ]);

        $profile = DB::transaction(function () use ($request, $validated, $audit): ObserverProfile {
            $user = User::query()->create([
                'public_id' => (string) Str::uuid(),
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'password' => Hash::make($validated['password']),
                'account_status' => AccountStatus::PENDING_APPROVAL,
                'assigned_state_id' => $validated['state_id'],
                'assigned_lga_id' => $validated['lga_id'],
                'assigned_ward_id' => $validated['ward_id'] ?? null,
            ]);
            $user->assignRole('field_observer');

            $profile = ObserverProfile::query()->create([
                'user_id' => $user->id,
                'observer_code' => $validated['observer_code'],
                'state_id' => $validated['state_id'],
                'lga_id' => $validated['lga_id'],
                'ward_id' => $validated['ward_id'] ?? null,
                'polling_unit_id' => $validated['polling_unit_id'] ?? null,
                'coordinator_user_id' => $validated['coordinator_user_id'] ?? null,
                'training_status' => 'not_started',
                'operational_status' => 'pending',
                'emergency_contact_encrypted' => $validated['emergency_contact'] ?? null,
                'onboarded_at' => now(),
            ]);

            ObserverAssignment::query()->create([
                'observer_profile_id' => $profile->id,
                'state_id' => $validated['state_id'],
                'lga_id' => $validated['lga_id'],
                'ward_id' => $validated['ward_id'] ?? null,
                'polling_unit_id' => $validated['polling_unit_id'] ?? null,
                'assigned_by' => $request->user()->id,
                'supervisor_user_id' => $validated['coordinator_user_id'] ?? null,
                'effective_from' => now(),
                'is_current' => true,
            ]);

            $audit->record('observer.onboarded', $request->user(), $profile, null, [
                'observer_code' => $profile->observer_code,
                'lga_id' => $profile->lga_id,
            ]);

            return $profile;
        });

        return $this->respond($profile->load('user:id,public_id,name,email,account_status'), 201);
    }

    public function myAssignment(Request $request): JsonResponse
    {
        $profile = $request->user()
            ->observerProfile()
            ->with(['state', 'lga', 'ward', 'pollingUnit', 'coordinator:id,name,phone'])
            ->first();

        return $this->respond($profile);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ObserverProfile::class);

        $profiles = ObserverProfile::query()
            ->with(['user:id,public_id,name,email,phone,account_status', 'state:id,name', 'lga:id,name', 'ward:id,name', 'pollingUnit:id,code,name'])
            ->forUser($request->user())
            ->paginate(25);

        return $this->respond($profiles);
    }

    public function approve(Request $request, ObserverProfile $observer, AuditService $audit): JsonResponse
    {
        $this->authorize('approve', $observer);

        DB::transaction(function () use ($request, $observer, $audit): void {
            $observer->update([
                'operational_status' => 'active',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);

            $observer->user()->update([
                'account_status' => AccountStatus::ACTIVE,
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);

            $audit->record('observer.approved', $request->user(), $observer);
        });

        return $this->respond($observer->fresh());
    }

    public function reassign(Request $request, ObserverProfile $observer, AuditService $audit): JsonResponse
    {
        $this->authorize('update', $observer);

        $validated = $request->validate([
            'state_id' => ['required', 'integer', 'exists:states,id'],
            'lga_id' => ['required', 'integer', 'exists:local_government_areas,id'],
            'ward_id' => ['nullable', 'integer', 'exists:wards,id'],
            'polling_unit_id' => ['nullable', 'integer', 'exists:polling_units,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $observer, $validated, $audit): void {
            ObserverAssignment::query()
                ->where('observer_profile_id', $observer->id)
                ->where('is_current', true)
                ->update(['is_current' => false, 'effective_to' => now()]);

            ObserverAssignment::query()->create([
                'observer_profile_id' => $observer->id,
                'state_id' => $validated['state_id'],
                'lga_id' => $validated['lga_id'],
                'ward_id' => $validated['ward_id'] ?? null,
                'polling_unit_id' => $validated['polling_unit_id'] ?? null,
                'assigned_by' => $request->user()->id,
                'effective_from' => now(),
                'is_current' => true,
                'notes' => $validated['notes'] ?? null,
            ]);

            $observer->update([
                'state_id' => $validated['state_id'],
                'lga_id' => $validated['lga_id'],
                'ward_id' => $validated['ward_id'] ?? null,
                'polling_unit_id' => $validated['polling_unit_id'] ?? null,
            ]);

            $observer->user()->update([
                'assigned_state_id' => $validated['state_id'],
                'assigned_lga_id' => $validated['lga_id'],
                'assigned_ward_id' => $validated['ward_id'] ?? null,
            ]);

            $audit->record('observer.reassigned', $request->user(), $observer, null, $validated);
        });

        return $this->respond($observer->fresh());
    }
}
