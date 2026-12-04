<?php

namespace Database\Factories;

use App\Domains\Compliance\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'public_id' => (string) Str::uuid(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+23480'.fake()->unique()->numerify('########'),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('Emora@2026!Secure'),
            'account_status' => AccountStatus::ACTIVE,
            'approved_at' => now(),
            'failed_login_attempts' => 0,
            'remember_token' => Str::random(10),
        ];
    }

    public function pendingApproval(): static
    {
        return $this->state(fn () => [
            'account_status' => AccountStatus::PENDING_APPROVAL,
            'approved_at' => null,
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn () => [
            'account_status' => AccountStatus::SUSPENDED,
        ]);
    }
}
