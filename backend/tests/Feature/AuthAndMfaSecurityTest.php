<?php

namespace Tests\Feature;

use App\Domains\Compliance\Enums\AccountStatus;
use App\Models\User;
use App\Models\UserLoginHistory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AuthAndMfaSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_active_user_can_login_with_argon2id_password_and_logout_revokes_token(): void
    {
        $password = 'StrongElectionPass#2026';
        $user = User::factory()->create([
            'email' => 'director.test@emora.local',
            'password' => Hash::make($password),
            'account_status' => AccountStatus::ACTIVE,
        ]);
        $user->assignRole('state_director');

        $this->assertStringStartsWith('$argon2id$', $user->password);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => $password,
            'device_identifier' => 'device-abc-123',
            'device_name' => 'Control Terminal 1',
            'platform' => 'web',
        ]);

        $login->assertOk()
            ->assertJsonStructure(['data' => ['token', 'user' => ['public_id', 'roles']], 'meta' => ['correlation_id', 'disclaimer']]);

        $token = $login->json('data.token');
        $this->assertDatabaseHas('user_login_histories', [
            'user_id' => $user->id,
            'outcome' => 'success',
        ]);

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertCount(0, $user->fresh()->tokens);
    }

    public function test_pending_suspended_and_expired_accounts_are_rejected(): void
    {
        $pending = User::factory()->pendingApproval()->create(['password' => Hash::make('ValidPass#12345')]);
        $suspended = User::factory()->suspended()->create(['password' => Hash::make('ValidPass#12345')]);
        $expired = User::factory()->create([
            'password' => Hash::make('ValidPass#12345'),
            'expires_at' => now()->subMinute(),
        ]);

        $this->postJson('/api/v1/auth/login', ['email' => $pending->email, 'password' => 'ValidPass#12345'])->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['email' => $suspended->email, 'password' => 'ValidPass#12345'])->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['email' => $expired->email, 'password' => 'ValidPass#12345'])->assertUnauthorized();

        $this->assertEquals(AccountStatus::EXPIRED, $expired->fresh()->account_status);
    }

    public function test_five_failed_logins_lock_account_and_record_history(): void
    {
        $user = User::factory()->create(['password' => Hash::make('CorrectPass#2026')]);

        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => $user->email,
                'password' => 'WrongPassword!',
            ])->assertUnauthorized();
        }

        $user->refresh();
        $this->assertEquals(5, $user->failed_login_attempts);
        $this->assertNotNull($user->locked_until);

        // Even the right password is rejected while locked.
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'CorrectPass#2026',
        ])->assertUnprocessable();

        $this->assertEquals(4, UserLoginHistory::query()->where('user_id', $user->id)->where('outcome', 'failed_password')->count());
        $this->assertEquals(2, UserLoginHistory::query()->where('user_id', $user->id)->where('outcome', 'locked')->count());
    }

    public function test_totp_mfa_setup_confirmation_and_challenge_enforcement(): void
    {
        $password = 'MfaStrongPass#2026';
        $user = User::factory()->create(['password' => Hash::make($password)]);
        $user->assignRole('cybersecurity_admin');

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => $password,
        ])->assertOk();

        $token = $login->json('data.token');

        $setup = $this->withToken($token)->postJson('/api/v1/auth/mfa/setup')->assertOk();
        $secret = $setup->json('data.secret');
        $recoveryCode = $setup->json('data.recovery_codes.0');

        $google2fa = new Google2FA();
        $validCode = $google2fa->getCurrentOtp($secret);

        $this->withToken($token)->postJson('/api/v1/auth/mfa/verify', ['code' => '000000'])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/v1/auth/mfa/verify', ['code' => $validCode])->assertOk();

        // Next login without mfa_code must be challenged.
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => $password,
        ])->assertUnprocessable();

        // Login with valid TOTP succeeds.
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => $password,
            'mfa_code' => $google2fa->getCurrentOtp($secret),
        ])->assertOk();

        // Login with single-use recovery code succeeds once and is consumed.
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => $password,
            'mfa_code' => $recoveryCode,
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => $password,
            'mfa_code' => $recoveryCode,
        ])->assertUnprocessable();
    }
}
