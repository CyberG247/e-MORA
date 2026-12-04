<?php

namespace App\Models;

use App\Domains\Compliance\Enums\VerificationStatus;
use App\Models\Concerns\HasGeographicScope;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class ResultDocumentSubmission extends Model
{
    use HasGeographicScope, HasPublicUuid;

    protected $fillable = [
        'public_id',
        'evidence_file_id',
        'submitted_by_user_id',
        'state_id',
        'lga_id',
        'ward_id',
        'polling_unit_id',
        'stated_location_text',
        'stated_source',
        'document_type',
        'received_at',
        'verification_status',
        'discrepancy_flagged',
        'discrepancy_summary',
        'is_official_result',
    ];

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'verification_status' => VerificationStatus::class,
            'discrepancy_flagged' => 'boolean',
            'is_official_result' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $model): void {
            // Party-submitted transcriptions can never be marked as official INEC results.
            $model->is_official_result = false;
        });
    }

    public function evidenceFile(): BelongsTo
    {
        return $this->belongsTo(EvidenceFile::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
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

    public function entries(): HasMany
    {
        return $this->hasMany(ResultDocumentEntry::class, 'submission_id');
    }

    public function reviews(): MorphMany
    {
        return $this->morphMany(ReviewRecord::class, 'reviewable');
    }
}
