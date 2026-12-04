<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SyncBatchRequest extends FormRequest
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
            'entity_type' => ['required', 'in:observations,incidents'],
            'device_registration_id' => ['nullable', 'integer', 'exists:device_registrations,id'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.client_uuid' => ['required', 'uuid'],
            'items.*.state_id' => ['nullable', 'integer', 'exists:states,id'],
            'items.*.lga_id' => ['nullable', 'integer', 'exists:local_government_areas,id'],
            'items.*.ward_id' => ['nullable', 'integer', 'exists:wards,id'],
            'items.*.polling_unit_id' => ['nullable', 'integer', 'exists:polling_units,id'],
            'items.*.category' => ['nullable', 'string', 'max:80'],
            'items.*.urgency' => ['nullable', 'string', 'max:20'],
            'items.*.incident_category_id' => ['nullable', 'integer', 'exists:incident_categories,id'],
            'items.*.title' => ['nullable', 'string', 'max:200'],
            'items.*.description' => ['required', 'string', 'min:5', 'max:8000'],
            'items.*.severity' => ['nullable', 'string', 'max:20'],
            'items.*.people_affected_aggregate' => ['nullable', 'integer', 'min:0'],
            'items.*.immediate_safety_concern' => ['nullable', 'boolean'],
            'items.*.requested_response' => ['nullable', 'string', 'max:2000'],
            'items.*.original_captured_at' => ['nullable', 'date'],
            'items.*.original_reported_at' => ['nullable', 'date'],
            'items.*.location_consent_granted' => ['nullable', 'boolean'],
            'items.*.latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'items.*.longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }
}
