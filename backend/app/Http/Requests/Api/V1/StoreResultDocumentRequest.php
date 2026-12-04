<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreResultDocumentRequest extends FormRequest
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
            'evidence_file_id' => ['required', 'integer', 'exists:evidence_files,id'],
            'state_id' => ['required', 'integer', 'exists:states,id'],
            'lga_id' => ['required', 'integer', 'exists:local_government_areas,id'],
            'ward_id' => ['required', 'integer', 'exists:wards,id'],
            'polling_unit_id' => ['nullable', 'integer', 'exists:polling_units,id'],
            'stated_location_text' => ['required', 'string', 'max:255'],
            'stated_source' => ['required', 'string', 'max:150'],
            'document_type' => ['nullable', 'string', 'max:80'],
            'received_at' => ['nullable', 'date'],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.entry_key' => ['required', 'string', 'max:100'],
            'entries.*.entry_label' => ['required', 'string', 'max:150'],
            'entries.*.recorded_value_raw' => ['required', 'string', 'max:60'],
            'entries.*.recorded_numeric_value' => ['nullable', 'integer', 'min:0'],
            'entries.*.transcription_notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
