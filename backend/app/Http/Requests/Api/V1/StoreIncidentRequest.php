<?php

namespace App\Http\Requests\Api\V1;

use App\Domains\Compliance\Enums\SeverityLevel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIncidentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
            'incident_category_id' => ['required', 'integer', 'exists:incident_categories,id'],
            'state_id' => ['nullable', 'integer', 'exists:states,id'],
            'lga_id' => ['nullable', 'integer', 'exists:local_government_areas,id'],
            'ward_id' => ['nullable', 'integer', 'exists:wards,id'],
            'polling_unit_id' => ['nullable', 'integer', 'exists:polling_units,id'],
            'title' => ['required', 'string', 'min:5', 'max:200'],
            'description' => ['required', 'string', 'min:10', 'max:8000'],
            'severity' => ['nullable', Rule::enum(SeverityLevel::class)],
            'people_affected_aggregate' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'immediate_safety_concern' => ['boolean'],
            'requested_response' => ['nullable', 'string', 'max:2000'],
            'original_reported_at' => ['nullable', 'date'],
            'location_consent_granted' => ['boolean'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }
}
