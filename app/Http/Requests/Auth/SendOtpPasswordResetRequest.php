<?php

namespace App\Http\Requests\Auth;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SendOtpPasswordResetRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'identifier' => [
                'nullable',
                'string',
                'max:255',
                'required_without:resend',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null || trim((string) $value) === '') {
                        return;
                    }

                    $trimmed = trim((string) $value);

                    if (filter_var($trimmed, FILTER_VALIDATE_EMAIL) !== false) {
                        return;
                    }

                    if (preg_match('/^[0-9+\-\s()]{7,20}$/', $trimmed) === 1) {
                        return;
                    }

                    $fail('Please enter a valid mobile number or email address.');
                },
            ],
            'resend' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Get custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'identifier.required_without' => 'Please enter your registered mobile number or email address.',
        ];
    }
}
