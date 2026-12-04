<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceRegistration extends Model
{
    protected $fillable = [
        'user_id',
        'device_identifier_hash',
        'device_name',
        'platform',
        'os_version',
        'app_version',
        'push_token_encrypted',
        'approval_status',
        'approved_by',
        'last_seen_at',
        'revoked_at',
    ];

    protected $hidden = [
        'push_token_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'push_token_encrypted' => 'encrypted',
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
