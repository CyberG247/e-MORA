<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Auth\AuthSecurityService;
use App\Http\Requests\Api\V1\LoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends ApiController
{
    public function __construct(private readonly AuthSecurityService $authService)
    {
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->authService->login(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->input('mfa_code'),
            $request->only(['device_identifier', 'device_name', 'platform', 'os_version', 'app_version'])
        );

        return $this->respond([
            'token' => $result['token'],
            'mfa_required' => $result['mfa_required'],
            'device_id' => $result['device_id'],
            'user' => [
                'public_id' => $result['user']->public_id,
                'name' => $result['user']->name,
                'email' => $result['user']->email,
                'roles' => $result['user']->getRoleNames()->values(),
                'assigned_state_id' => $result['user']->assigned_state_id,
                'assigned_lga_id' => $result['user']->assigned_lga_id,
                'assigned_ward_id' => $result['user']->assigned_ward_id,
            ],
        ]);
    }

    public function mfaSetup(Request $request): JsonResponse
    {
        $setup = $this->authService->initiateMfaSetup($request->user());

        return $this->respond($setup);
    }

    public function mfaVerify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'min:6', 'max:12'],
        ]);

        $confirmed = $this->authService->confirmMfaSetup($request->user(), $validated['code']);
        if (! $confirmed) {
            return $this->respond(['confirmed' => false, 'message' => 'Invalid TOTP verification code.'], 422);
        }

        return $this->respond(['confirmed' => true]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return $this->respond(['logged_out' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('roles', 'observerProfile');

        return $this->respond([
            'public_id' => $user->public_id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->getRoleNames()->values(),
            'mfa_enabled' => $user->hasMfaEnabled(),
            'assigned_state_id' => $user->assigned_state_id,
            'assigned_lga_id' => $user->assigned_lga_id,
            'assigned_ward_id' => $user->assigned_ward_id,
            'observer_code' => $user->observerProfile?->observer_code,
        ]);
    }
}
