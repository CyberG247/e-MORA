<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreEmergencyAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'emergency_type' => [
                'required',
                'string',
                'in:thugs_intimidation,ballot_box_snatching,election_violence,polling_unit_disruption,agent_safety_threat,other_emergency',
            ],
            'description' => ['nullable', 'string', 'max:3000'],
            'client_uuid' => ['nullable', 'uuid'],
            'lga_id' => ['nullable', 'integer', 'exists:local_government_areas,id'],
            'ward_id' => ['nullable', 'integer', 'exists:wards,id'],
            'polling_unit_id' => ['nullable', 'integer', 'exists:polling_units,id'],
            'requested_response' => ['nullable', 'string', 'max:1000'],
            'location_consent_granted' => ['nullable', 'boolean'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'original_reported_at' => ['nullable', 'date'],
        ];
    }
}
