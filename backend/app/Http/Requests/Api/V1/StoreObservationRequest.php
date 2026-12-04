<?php

namespace App\Http\Requests\Api\V1;

use App\Domains\Compliance\Enums\SeverityLevel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreObservationRequest extends FormRequest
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
            'state_id' => ['nullable', 'integer', 'exists:states,id'],
            'lga_id' => ['nullable', 'integer', 'exists:local_government_areas,id'],
            'ward_id' => ['nullable', 'integer', 'exists:wards,id'],
            'polling_unit_id' => ['nullable', 'integer', 'exists:polling_units,id'],
            'category' => ['required', 'string', 'max:80'],
            'urgency' => ['nullable', Rule::enum(SeverityLevel::class)],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'original_captured_at' => ['nullable', 'date'],
            'location_consent_granted' => ['boolean'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }
}
