<?php

namespace App\Models;

use App\Models\Concerns\HasGeographicScope;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmergencyAlert extends Model
{
    use HasFactory, HasGeographicScope, HasPublicUuid;

    public const TYPES = [
        'thugs_intimidation' => 'Thugs / Armed Intimidation',
        'ballot_box_snatching' => 'Ballot Box Snatching / Stealing',
        'election_violence' => 'Election Violence / Physical Assault',
        'polling_unit_disruption' => 'Polling Unit Disruption / Destruction',
        'agent_safety_threat' => 'Polling Agent Immediate Safety Threat',
        'other_emergency' => 'Other Critical Election Emergency',
    ];

    protected $fillable = [
        'public_id',
        'incident_id',
        'reporter_user_id',
        'observer_profile_id',
        'state_id',
        'lga_id',
        'ward_id',
        'polling_unit_id',
        'emergency_type',
        'priority',
        'status',
        'summary',
        'latitude',
        'longitude',
        'location_consent_granted',
        'triggered_at',
        'acknowledged_by_user_id',
        'acknowledged_at',
        'acknowledgment_notes',
        'is_internal_non_official',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'location_consent_granted' => 'boolean',
            'triggered_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'is_internal_non_official' => 'boolean',
        ];
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->emergency_type] ?? str_replace('_', ' ', ucfirst($this->emergency_type));
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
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

    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by_user_id');
    }
}
