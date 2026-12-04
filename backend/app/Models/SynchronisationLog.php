<?php

namespace App\Models;

use App\Models\Concerns\IsImmutableRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SynchronisationLog extends Model
{
    use IsImmutableRecord;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'device_registration_id',
        'batch_uuid',
        'client_uuid',
        'entity_type',
        'items_received',
        'items_accepted',
        'items_deduplicated',
        'items_rejected',
        'error_summary',
        'started_at',
        'completed_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'error_summary' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function deviceRegistration(): BelongsTo
    {
        return $this->belongsTo(DeviceRegistration::class);
    }
}
