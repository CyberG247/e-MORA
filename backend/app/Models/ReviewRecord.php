<?php

namespace App\Models;

use App\Models\Concerns\IsImmutableRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ReviewRecord extends Model
{
    use IsImmutableRecord;

    public $timestamps = false;

    protected $fillable = [
        'reviewable_type',
        'reviewable_id',
        'reviewer_user_id',
        'previous_status',
        'new_status',
        'decision',
        'rationale',
        'ai_advisory_referenced',
        'correlation_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'ai_advisory_referenced' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function reviewable(): MorphTo
    {
        return $this->morphTo();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_user_id');
    }
}
