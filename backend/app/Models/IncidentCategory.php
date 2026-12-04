<?php

namespace App\Models;

use App\Domains\Compliance\Enums\SeverityLevel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class IncidentCategory extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'slug',
        'name',
        'description',
        'default_severity',
        'default_sla_minutes',
        'requires_legal_review',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'default_severity' => SeverityLevel::class,
            'requires_legal_review' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class);
    }
}
