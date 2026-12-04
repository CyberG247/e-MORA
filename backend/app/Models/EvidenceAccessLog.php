<?php

namespace App\Models;

use App\Models\Concerns\IsImmutableRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvidenceAccessLog extends Model
{
    use IsImmutableRecord;

    public $timestamps = false;

    protected $fillable = [
        'evidence_file_id',
        'user_id',
        'access_type',
        'ip_address',
        'user_agent',
        'justification',
        'correlation_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function evidenceFile(): BelongsTo
    {
        return $this->belongsTo(EvidenceFile::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
