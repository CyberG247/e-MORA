<?php

namespace App\Http\Requests\Api\V1;

use App\Domains\Compliance\Enums\VerificationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewRecordRequest extends FormRequest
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
            'verification_status' => ['required', Rule::enum(VerificationStatus::class)],
            'decision' => ['required', 'in:comment,corroborate,verify,flag_discrepancy,refer,reject_to_unverified,close'],
            'rationale' => ['required', 'string', 'min:5', 'max:2000'],
        ];
    }
}
