<?php

namespace App\Http\Requests\Patient\Auth;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StorePatientLoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize standard HTML checkbox values (e.g. "on") before boolean validation.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('remember')) {
            $this->merge([
                'remember' => $this->boolean('remember'),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $trimmed = trim((string) $value);

                    if (filter_var($trimmed, FILTER_VALIDATE_EMAIL) !== false) {
                        return;
                    }

                    if (preg_match('/^[0-9+\-\s()]{7,20}$/', $trimmed) === 1) {
                        return;
                    }

                    $fail('Please enter a valid email address or mobile number.');
                },
            ],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ];
    }
}
