<?php

namespace App\Models;

use App\Models\Concerns\HasGeographicScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ObserverProfile extends Model
{
    use HasFactory, HasGeographicScope, SoftDeletes;

    protected $fillable = [
        'user_id',
        'observer_code',
        'state_id',
        'lga_id',
        'ward_id',
        'polling_unit_id',
        'coordinator_user_id',
        'training_status',
        'operational_status',
        'emergency_contact_encrypted',
        'onboarded_at',
        'approved_by',
        'approved_at',
    ];

    protected $hidden = [
        'emergency_contact_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'emergency_contact_encrypted' => 'encrypted',
            'onboarded_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function lga(): BelongsTo
    {
        return $this->belongsTo(LocalGovernmentArea::class, 'lga_id');
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class);
    }

    public function pollingUnit(): BelongsTo
    {
        return $this->belongsTo(PollingUnit::class);
    }

    public function coordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coordinator_user_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ObserverAssignment::class);
    }

    public function trainingRecords(): HasMany
    {
        return $this->hasMany(TrainingRecord::class);
    }
}
