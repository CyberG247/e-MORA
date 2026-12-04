<?php

namespace App\Models;

use App\Models\Concerns\IsImmutableRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IncidentStatusHistory extends Model
{
    use IsImmutableRecord;

    public $timestamps = false;

    protected $fillable = [
        'incident_id',
        'changed_by_user_id',
        'from_lifecycle_status',
        'to_lifecycle_status',
        'from_verification_status',
        'to_verification_status',
        'reason',
        'correlation_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}
