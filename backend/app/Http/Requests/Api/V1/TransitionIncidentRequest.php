<?php

namespace App\Http\Requests\Api\V1;

use App\Domains\Compliance\Enums\IncidentLifecycleStatus;
use App\Domains\Compliance\Enums\VerificationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionIncidentRequest extends FormRequest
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
            'lifecycle_status' => ['nullable', Rule::enum(IncidentLifecycleStatus::class)],
            'verification_status' => ['nullable', Rule::enum(VerificationStatus::class)],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'resolution_notes' => ['nullable', 'string', 'max:4000'],
        ];
    }
}
