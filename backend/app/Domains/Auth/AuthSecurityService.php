<?php

namespace App\Domains\Auth;

use App\Domains\Audit\AuditService;
use App\Domains\Audit\CorrelationContext;
use App\Domains\Compliance\Enums\AccountStatus;
use App\Models\DeviceRegistration;
use App\Models\User;
use App\Models\UserLoginHistory;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Request as RequestFacade;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

class AuthSecurityService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly CorrelationContext $correlation,
        private readonly Google2FA $google2fa
    ) {
    }

    /**
     * Authenticate user, enforce account status, expiry, lockout, and optional TOTP MFA.
     *
     * @param  array<string, mixed>  $deviceMeta
     * @return array{user: User, token: string, mfa_required: bool, device_id: ?int}
     */
    public function login(
        string $email,
        string $password,
        ?string $mfaCode = null,
        array $deviceMeta = []
    ): array {
        /** @var User|null $user */
        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $this->logAttempt(null, $email, 'failed_password');
            throw new AuthenticationException('Invalid credentials.');
        }

        if ($user->isExpired()) {
            if ($user->account_status !== AccountStatus::EXPIRED) {
                $user->forceFill(['account_status' => AccountStatus::EXPIRED])->save();
            }
            $this->logAttempt($user, $email, 'expired');
            throw new AuthenticationException('Account access has expired.');
        }

        if ($user->account_status !== AccountStatus::ACTIVE) {
            $outcome = $user->account_status === AccountStatus::SUSPENDED ? 'suspended' : 'failed_password';
            $this->logAttempt($user, $email, $outcome);
            throw new AuthenticationException("Account is not active ({$user->account_status->value}).");
        }

        if ($user->isLocked()) {
            $this->logAttempt($user, $email, 'locked');
            throw ValidationException::withMessages([
                'email' => ['Account is temporarily locked due to repeated failed login attempts.'],
            ]);
        }

        if (! Hash::check($password, $user->password)) {
            $attempts = $user->failed_login_attempts + 1;
            $maxAttempts = (int) config('emora.security.max_failed_login_attempts', 5);
            $lockMinutes = (int) config('emora.security.lockout_minutes', 15);

            $updates = ['failed_login_attempts' => $attempts];
            if ($attempts >= $maxAttempts) {
                $updates['locked_until'] = now()->addMinutes($lockMinutes);
            }
            $user->forceFill($updates)->save();

            $this->logAttempt($user, $email, $attempts >= $maxAttempts ? 'locked' : 'failed_password');

            if ($attempts >= $maxAttempts) {
                $this->audit->record('auth.account_locked', $user, $user, null, [
                    'failed_login_attempts' => $attempts,
                    'locked_until' => $user->locked_until?->toIso8601String(),
                ]);
            }

            throw new AuthenticationException('Invalid credentials.');
        }

        if ($user->hasMfaEnabled()) {
            if (empty($mfaCode) || ! $this->verifyTotpOrRecovery($user, $mfaCode)) {
                $this->logAttempt($user, $email, 'failed_mfa');
                throw ValidationException::withMessages([
                    'mfa_code' => ['Valid multi-factor authentication code is required.'],
                ]);
            }
        }

        $device = $this->recordDevice($user, $deviceMeta);

        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
            'last_login_ip' => RequestFacade::ip(),
        ])->save();

        $this->logAttempt($user, $email, 'success', $device?->id);
        $this->audit->record('auth.login_success', $user, $user, null, [
            'device_registration_id' => $device?->id,
        ]);

        $ttl = (int) config('emora.security.sanctum_token_ttl_minutes', 720);
        $token = $user->createToken(
            $device?->device_name ?? 'emora-api-session',
            ['*'],
            now()->addMinutes($ttl)
        )->plainTextToken;

        return [
            'user' => $user->fresh('roles'),
            'token' => $token,
            'mfa_required' => $user->hasMfaEnabled(),
            'device_id' => $device?->id,
        ];
    }

    /**
     * @return array{secret: string, otpauth_url: string, recovery_codes: list<string>}
     */
    public function initiateMfaSetup(User $user): array
    {
        $secret = $this->google2fa->generateSecretKey();
        $recoveryCodes = collect(range(1, 6))
            ->map(fn () => strtoupper(Str::random(4).'-'.Str::random(4)))
            ->all();

        $user->forceFill([
            'mfa_secret' => $secret,
            'mfa_recovery_codes' => array_map(fn ($c) => Hash::make($c), $recoveryCodes),
            'mfa_confirmed_at' => null,
        ])->save();

        $this->audit->record('auth.mfa_setup_initiated', $user, $user);

        return [
            'secret' => $secret,
            'otpauth_url' => $this->google2fa->getQRCodeUrl('E-Mora', $user->email, $secret),
            'recovery_codes' => $recoveryCodes,
        ];
    }

    public function confirmMfaSetup(User $user, string $code): bool
    {
        if (empty($user->mfa_secret)) {
            return false;
        }

        if (! $this->google2fa->verifyKey($user->mfa_secret, $code)) {
            return false;
        }

        $user->forceFill(['mfa_confirmed_at' => now()])->save();
        $this->audit->record('auth.mfa_confirmed', $user, $user);

        return true;
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
        $this->audit->record('auth.logout', $user, $user);
    }

    private function verifyTotpOrRecovery(User $user, string $code): bool
    {
        if ($user->mfa_secret && $this->google2fa->verifyKey($user->mfa_secret, $code)) {
            return true;
        }

        $hashes = $user->mfa_recovery_codes ?? [];
        foreach ($hashes as $idx => $hash) {
            if (Hash::check($code, $hash)) {
                unset($hashes[$idx]);
                $user->forceFill(['mfa_recovery_codes' => array_values($hashes)])->save();
                $this->audit->record('auth.mfa_recovery_code_used', $user, $user);

                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function recordDevice(User $user, array $meta): ?DeviceRegistration
    {
        if (empty($meta['device_identifier'])) {
            return null;
        }

        $hash = hash('sha256', (string) $meta['device_identifier']);

        return DeviceRegistration::query()->updateOrCreate(
            ['user_id' => $user->id, 'device_identifier_hash' => $hash],
            [
                'device_name' => (string) ($meta['device_name'] ?? 'Android Field Device'),
                'platform' => (string) ($meta['platform'] ?? 'android'),
                'os_version' => $meta['os_version'] ?? null,
                'app_version' => $meta['app_version'] ?? null,
                'approval_status' => 'approved',
                'last_seen_at' => now(),
            ]
        );
    }

    private function logAttempt(?User $user, string $identifier, string $outcome, ?int $deviceId = null): void
    {
        UserLoginHistory::query()->create([
            'user_id' => $user?->id,
            'attempted_identifier' => $identifier,
            'outcome' => $outcome,
            'ip_address' => RequestFacade::ip(),
            'user_agent' => substr((string) RequestFacade::userAgent(), 0, 512) ?: null,
            'device_registration_id' => $deviceId,
            'correlation_id' => $this->correlation->get(),
            'created_at' => now(),
        ]);
    }
}
