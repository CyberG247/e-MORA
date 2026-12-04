<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class State extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'is_active',
        'center_lat',
        'center_lng',
        'data_source',
        'source_reference',
        'verification_status',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'center_lat' => 'float',
            'center_lng' => 'float',
        ];
    }

    public function localGovernmentAreas(): HasMany
    {
        return $this->hasMany(LocalGovernmentArea::class);
    }
}
