<?php

namespace App\Models;

use App\Models\Concerns\IsImmutableRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChainOfCustodyRecord extends Model
{
    use IsImmutableRecord;

    public $timestamps = false;

    protected $fillable = [
        'evidence_file_id',
        'actor_user_id',
        'custody_event',
        'sha256_at_event',
        'storage_location',
        'notes',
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

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
