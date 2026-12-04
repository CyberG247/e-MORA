<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainingRecord extends Model
{
    protected $fillable = [
        'observer_profile_id',
        'module_name',
        'status',
        'score',
        'completed_at',
        'expires_at',
        'verified_by',
        'certificate_ref',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'float',
            'completed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function observerProfile(): BelongsTo
    {
        return $this->belongsTo(ObserverProfile::class);
    }
}
