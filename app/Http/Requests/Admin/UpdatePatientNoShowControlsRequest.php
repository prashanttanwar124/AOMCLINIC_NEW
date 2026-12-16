<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePatientNoShowControlsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'no_show_flagged' => ['sometimes', 'boolean'],
            'booking_blocked' => ['sometimes', 'boolean'],
            'booking_blocked_reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
