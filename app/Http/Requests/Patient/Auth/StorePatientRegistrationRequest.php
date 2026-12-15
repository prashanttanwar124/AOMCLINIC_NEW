<?php

namespace App\Http\Requests\Patient\Auth;

use App\Models\Patient;
use App\Rules\ValidPhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class StorePatientRegistrationRequest extends FormRequest
{
    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'country_code' => $this->input('country_code', 'IN'),
            'country_calling_code' => $this->input('country_calling_code', '91'),
        ]);
    }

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
            'name' => ['required', 'string', 'max:255', 'not_regex:/[<>]/'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(Patient::class)],
            'phone' => ['required', 'string', 'max:30', new ValidPhoneNumber],
            'country_code' => ['required', 'string', 'size:2'],
            'country_calling_code' => ['required', 'string', 'max:6'],
            'date_of_birth' => ['required', Rule::date()->beforeToday()],
            'gender' => ['required', 'string', Rule::in(['male', 'female', 'other', 'prefer_not_to_say'])],
            'address' => ['nullable', 'string', 'not_regex:/[<>]/'],
            'city' => ['nullable', 'string', 'max:255', 'not_regex:/[<>]/'],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ];
    }

    /**
     * Configure the validator instance.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('phone')) {
                    return;
                }

                $rawPhone = trim((string) $this->input('phone', ''));
                $callingCode = ltrim((string) $this->input('country_calling_code', '91'), '+') ?: '91';

                if ($rawPhone === '') {
                    return;
                }

                if (Patient::findDuplicateByPhone($rawPhone, $callingCode) !== null) {
                    $validator->errors()->add(
                        'phone',
                        'This phone number is already registered. Please sign in or use Forgot Password instead.',
                    );
                }
            },
        ];
    }
}
