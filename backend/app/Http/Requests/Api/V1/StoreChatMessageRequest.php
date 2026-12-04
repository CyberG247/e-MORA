<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreChatMessageRequest extends FormRequest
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
            'body' => ['required', 'string', 'min:1', 'max:2000'],
            'topic' => ['nullable', 'string', 'in:general,logistics,accreditation,safety,guidance'],
            'reply_to_message_id' => ['nullable', 'integer', 'exists:chat_messages,id'],
        ];
    }
}
