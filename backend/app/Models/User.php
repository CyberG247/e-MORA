<?php

namespace App\Models;

use App\Domains\Compliance\Enums\AccountStatus;
use App\Models\Concerns\HasPublicUuid;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasPublicUuid, HasRoles, Notifiable, SoftDeletes;

    protected string $guard_name = 'web';

    protected $fillable = [
        'public_id',
        'name',
        'email',
        'phone',
        'password',
        'mfa_secret',
        'mfa_recovery_codes',
        'mfa_confirmed_at',
        'account_status',
        'approved_by',
        'approved_at',
        'expires_at',
        'failed_login_attempts',
        'locked_until',
        'password_changed_at',
        'last_login_at',
        'last_login_ip',
        'assigned_state_id',
        'assigned_lga_id',
        'assigned_ward_id',
        'notification_preferences',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'mfa_secret',
        'mfa_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'mfa_secret' => 'encrypted',
            'mfa_recovery_codes' => 'encrypted:array',
            'mfa_confirmed_at' => 'datetime',
            'account_status' => AccountStatus::class,
            'approved_at' => 'datetime',
            'expires_at' => 'datetime',
            'locked_until' => 'datetime',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'notification_preferences' => 'array',
        ];
    }

    public function assignedState(): BelongsTo
    {
        return $this->belongsTo(State::class, 'assigned_state_id');
    }

    public function assignedLga(): BelongsTo
    {
        return $this->belongsTo(LocalGovernmentArea::class, 'assigned_lga_id');
    }

    public function assignedWard(): BelongsTo
    {
        return $this->belongsTo(Ward::class, 'assigned_ward_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(self::class, 'approved_by');
    }

    public function observerProfile(): HasOne
    {
        return $this->hasOne(ObserverProfile::class);
    }

    public function deviceRegistrations(): HasMany
    {
        return $this->hasMany(DeviceRegistration::class);
    }

    public function loginHistories(): HasMany
    {
        return $this->hasMany(UserLoginHistory::class);
    }

    public function isAccountActive(): bool
    {
        return $this->account_status === AccountStatus::ACTIVE && ! $this->isExpired();
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function hasMfaEnabled(): bool
    {
        return ! empty($this->mfa_secret) && $this->mfa_confirmed_at !== null;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAccountActive()
            && ! $this->hasRole('field_observer')
            && $this->roles()->exists();
    }
}
