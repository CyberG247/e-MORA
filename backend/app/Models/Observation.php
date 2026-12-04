<?php

namespace App\Models;

use App\Domains\Compliance\Enums\SeverityLevel;
use App\Domains\Compliance\Enums\VerificationStatus;
use App\Domains\Compliance\Exceptions\ImmutableFieldException;
use App\Models\Concerns\HasGeographicScope;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Observation extends Model
{
    use HasFactory, HasGeographicScope, HasPublicUuid;

    protected $fillable = [
        'public_id',
        'client_uuid',
        'observer_profile_id',
        'user_id',
        'state_id',
        'lga_id',
        'ward_id',
        'polling_unit_id',
        'category',
        'urgency',
        'description',
        'original_captured_at',
        'received_at',
        'latitude',
        'longitude',
        'location_consent_granted',
        'verification_status',
        'is_internal_non_official',
        'ai_advisory_payload',
    ];

    protected function casts(): array
    {
        return [
            'urgency' => SeverityLevel::class,
            'verification_status' => VerificationStatus::class,
            'original_captured_at' => 'datetime',
            'received_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'location_consent_granted' => 'boolean',
            'is_internal_non_official' => 'boolean',
            'ai_advisory_payload' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $model): void {
            foreach (['description', 'original_captured_at', 'client_uuid'] as $field) {
                if ($model->isDirty($field)) {
                    throw ImmutableFieldException::forField(self::class, $field);
                }
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function observerProfile(): BelongsTo
    {
        return $this->belongsTo(ObserverProfile::class);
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

    public function evidenceFiles(): HasMany
    {
        return $this->hasMany(EvidenceFile::class);
    }

    public function reviews(): MorphMany
    {
        return $this->morphMany(ReviewRecord::class, 'reviewable');
    }
}
