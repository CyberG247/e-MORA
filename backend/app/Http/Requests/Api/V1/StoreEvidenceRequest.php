<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreEvidenceRequest extends FormRequest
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
            'file' => ['required', 'file', 'max:102400'],
            'client_uuid' => ['nullable', 'uuid'],
            'state_id' => ['nullable', 'integer', 'exists:states,id'],
            'lga_id' => ['nullable', 'integer', 'exists:local_government_areas,id'],
            'observation_id' => ['nullable', 'integer', 'exists:observations,id'],
            'incident_id' => ['nullable', 'integer', 'exists:incidents,id'],
            'description' => ['nullable', 'string', 'max:2000'],
            'captured_at' => ['nullable', 'date'],
        ];
    }
}
