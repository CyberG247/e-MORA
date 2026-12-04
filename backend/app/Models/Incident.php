<?php

namespace App\Models;

use App\Domains\Compliance\Enums\IncidentLifecycleStatus;
use App\Domains\Compliance\Enums\SeverityLevel;
use App\Domains\Compliance\Enums\VerificationStatus;
use App\Domains\Compliance\Exceptions\ImmutableFieldException;
use App\Models\Concerns\HasGeographicScope;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Incident extends Model
{
    use HasFactory, HasGeographicScope, HasPublicUuid;

    protected $fillable = [
        'public_id',
        'reference_code',
        'client_uuid',
        'incident_category_id',
        'reporter_user_id',
        'observer_profile_id',
        'state_id',
        'lga_id',
        'ward_id',
        'polling_unit_id',
        'title',
        'description',
        'severity',
        'lifecycle_status',
        'verification_status',
        'people_affected_aggregate',
        'immediate_safety_concern',
        'requested_response',
        'latitude',
        'longitude',
        'location_consent_granted',
        'original_reported_at',
        'received_at',
        'sla_due_at',
        'resolved_at',
        'resolution_notes',
        'closure_approved_by',
        'closure_approved_at',
        'is_internal_non_official',
        'ai_advisory_payload',
    ];

    protected function casts(): array
    {
        return [
            'severity' => SeverityLevel::class,
            'lifecycle_status' => IncidentLifecycleStatus::class,
            'verification_status' => VerificationStatus::class,
            'immediate_safety_concern' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'location_consent_granted' => 'boolean',
            'original_reported_at' => 'datetime',
            'received_at' => 'datetime',
            'sla_due_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closure_approved_at' => 'datetime',
            'is_internal_non_official' => 'boolean',
            'ai_advisory_payload' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $model): void {
            foreach (['description', 'original_reported_at', 'client_uuid'] as $field) {
                if ($model->isDirty($field)) {
                    throw ImmutableFieldException::forField(self::class, $field);
                }
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(IncidentCategory::class, 'incident_category_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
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

    public function assignments(): HasMany
    {
        return $this->hasMany(IncidentAssignment::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(IncidentComment::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(IncidentStatusHistory::class);
    }

    public function evidenceFiles(): HasMany
    {
        return $this->hasMany(EvidenceFile::class);
    }

    public function reviews(): MorphMany
    {
        return $this->morphMany(ReviewRecord::class, 'reviewable');
    }

    public function emergencyAlert(): HasOne
    {
        return $this->hasOne(EmergencyAlert::class);
    }
}
