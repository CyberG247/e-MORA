<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ObserverAssignment extends Model
{
    protected $fillable = [
        'observer_profile_id',
        'state_id',
        'lga_id',
        'ward_id',
        'polling_unit_id',
        'assigned_by',
        'supervisor_user_id',
        'effective_from',
        'effective_to',
        'is_current',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'datetime',
            'effective_to' => 'datetime',
            'is_current' => 'boolean',
        ];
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
}
