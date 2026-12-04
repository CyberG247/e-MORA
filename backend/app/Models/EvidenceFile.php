<?php

namespace App\Models;

use App\Models\Concerns\HasGeographicScope;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EvidenceFile extends Model
{
    use HasFactory, HasGeographicScope, HasPublicUuid;

    protected $fillable = [
        'public_id',
        'client_uuid',
        'uploader_user_id',
        'state_id',
        'lga_id',
        'observation_id',
        'incident_id',
        'original_filename',
        'mime_type',
        'detected_magic_mime',
        'size_bytes',
        'sha256_hash',
        'hash_recorded_at',
        'quarantine_path',
        'original_storage_path',
        'preview_storage_path',
        'scan_status',
        'scan_engine',
        'scanned_at',
        'description',
        'captured_at',
        'uploaded_at',
        'is_locked',
    ];

    protected function casts(): array
    {
        return [
            'hash_recorded_at' => 'datetime',
            'scanned_at' => 'datetime',
            'captured_at' => 'datetime',
            'uploaded_at' => 'datetime',
            'is_locked' => 'boolean',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploader_user_id');
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function lga(): BelongsTo
    {
        return $this->belongsTo(LocalGovernmentArea::class, 'lga_id');
    }

    public function observation(): BelongsTo
    {
        return $this->belongsTo(Observation::class);
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    public function accessLogs(): HasMany
    {
        return $this->hasMany(EvidenceAccessLog::class);
    }

    public function custodyRecords(): HasMany
    {
        return $this->hasMany(ChainOfCustodyRecord::class);
    }
}
