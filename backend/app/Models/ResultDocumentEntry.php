<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultDocumentEntry extends Model
{
    protected $fillable = [
        'submission_id',
        'entry_key',
        'entry_label',
        'recorded_value_raw',
        'recorded_numeric_value',
        'transcribed_by_user_id',
        'transcription_notes',
    ];

    public function submission(): BelongsTo
    {
        return $this->belongsTo(ResultDocumentSubmission::class, 'submission_id');
    }

    public function transcriber(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transcribed_by_user_id');
    }
}
