<?php

namespace App\Domains\Geography;

use App\Domains\Compliance\Enums\GeoCoordinateTier;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class GeographicScopeService
{
    public function hasGlobalAccess(User $user): bool
    {
        return $user->hasAnyRole(['super_admin', 'cybersecurity_admin', 'auditor']);
    }

    public function hasStateWideAccess(User $user): bool
    {
        return $user->hasAnyRole([
            'state_director',
            'control_room_manager',
            'incident_response_officer',
            'evidence_officer',
            'legal_compliance_officer',
            'management_viewer',
        ]);
    }

    public function applyScope(Builder $query, User $user, string $table): Builder
    {
        if ($this->hasGlobalAccess($user)) {
            return $query;
        }

        if ($this->hasStateWideAccess($user)) {
            return $user->assigned_state_id
                ? $query->where("{$table}.state_id", $user->assigned_state_id)
                : $query->whereRaw('1 = 0');
        }

        if ($user->hasRole('lga_coordinator')) {
            return $user->assigned_lga_id
                ? $query->where("{$table}.lga_id", $user->assigned_lga_id)
                : $query->whereRaw('1 = 0');
        }

        if ($user->hasRole('ward_coordinator')) {
            if (! $user->assigned_ward_id) {
                return $query->whereRaw('1 = 0');
            }

            if ($table === 'evidence_files') {
                return $query->where("{$table}.lga_id", $user->assigned_lga_id)
                    ->where("{$table}.uploader_user_id", $user->id);
            }

            return $query->where("{$table}.ward_id", $user->assigned_ward_id);
        }

        // Field observers & unrecognized roles can only access their own records.
        $ownerColumn = match ($table) {
            'incidents', 'emergency_alerts' => 'reporter_user_id',
            'evidence_files' => 'uploader_user_id',
            'result_document_submissions' => 'submitted_by_user_id',
            default => 'user_id',
        };

        return $query->where("{$table}.{$ownerColumn}", $user->id);
    }

    public function canAccessRecord(User $user, Model $record): bool
    {
        if ($this->hasGlobalAccess($user)) {
            return true;
        }

        $recordStateId = $record->getAttribute('state_id');
        $recordLgaId = $record->getAttribute('lga_id');
        $recordWardId = $record->getAttribute('ward_id');

        if ($this->hasStateWideAccess($user)) {
            return $user->assigned_state_id !== null && (int) $recordStateId === (int) $user->assigned_state_id;
        }

        if ($user->hasRole('lga_coordinator')) {
            return $user->assigned_lga_id !== null && (int) $recordLgaId === (int) $user->assigned_lga_id;
        }

        if ($user->hasRole('ward_coordinator')) {
            if ($recordWardId !== null) {
                return $user->assigned_ward_id !== null && (int) $recordWardId === (int) $user->assigned_ward_id;
            }

            return $this->isRecordOwner($user, $record);
        }

        return $this->isRecordOwner($user, $record);
    }

    public function coordinateTierFor(User $user): GeoCoordinateTier
    {
        if ($user->hasAnyRole([
            'super_admin',
            'state_director',
            'control_room_manager',
            'incident_response_officer',
            'legal_compliance_officer',
        ])) {
            return GeoCoordinateTier::EXACT;
        }

        if ($user->hasAnyRole(['lga_coordinator', 'ward_coordinator', 'evidence_officer'])) {
            return GeoCoordinateTier::WARD_CENTROID;
        }

        if ($user->hasAnyRole(['management_viewer', 'auditor'])) {
            return GeoCoordinateTier::LGA_AGGREGATE;
        }

        return GeoCoordinateTier::NONE;
    }

    private function isRecordOwner(User $user, Model $record): bool
    {
        foreach (['user_id', 'reporter_user_id', 'uploader_user_id', 'submitted_by_user_id'] as $col) {
            if ($record->getAttribute($col) !== null) {
                return (int) $record->getAttribute($col) === (int) $user->id;
            }
        }

        return false;
    }
}
