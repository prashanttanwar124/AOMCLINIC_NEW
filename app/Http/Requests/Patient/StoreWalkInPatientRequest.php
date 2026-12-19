<?php

namespace App\Http\Requests\Patient;

use App\Models\Patient;
use App\Rules\ValidPersonName;
use App\Rules\ValidPhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class StoreWalkInPatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $clean = static fn (mixed $value): mixed => is_string($value)
            ? trim(preg_replace('/\s+/', ' ', $value) ?? $value)
            : $value;

        $gender = $this->input('gender');
        if (is_string($gender)) {
            $normalizedGender = Str::of($gender)
                ->trim()
                ->lower()
                ->replace(['-', ' '], '_')
                ->replaceMatches('/_+/', '_')
                ->toString();
            $gender = match ($normalizedGender) {
                '' => null,
                'm' => 'male',
                'f' => 'female',
                default => $normalizedGender,
            };
        }

        $email = $this->input('email');
        if (is_string($email)) {
            $email = trim($email);
            $email = $email !== '' ? $email : null;
        }

        $this->merge([
            'first_name' => $clean($this->input('first_name')),
            'middle_name' => $clean($this->input('middle_name')),
            'last_name' => $clean($this->input('last_name')),
            'phone' => is_string($this->input('phone')) ? trim($this->input('phone')) : $this->input('phone'),
            'email' => $email,
            'gender' => $gender,
            'marital_status' => Patient::normalizeMaritalStatus($this->input('marital_status')),
            'city' => $clean($this->input('city')),
            'address' => is_string($this->input('address')) ? trim($this->input('address')) : $this->input('address'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'min:2', 'max:80', new ValidPersonName('First name')],
            'middle_name' => ['required', 'string', 'min:2', 'max:80', new ValidPersonName('Middle name')],
            'last_name' => ['required', 'string', 'min:2', 'max:80', new ValidPersonName('Last name')],
            'phone' => ['required', 'string', 'max:30', new ValidPhoneNumber],
            'country_code' => ['nullable', 'string', 'size:2'],
            'country_calling_code' => ['nullable', 'string', 'max:6'],
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique(Patient::class, 'email')],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'gender' => ['required', 'string', Rule::in(['male', 'female', 'other', 'prefer_not_to_say'])],
            'marital_status' => ['required', 'string', Rule::in(Patient::MARITAL_STATUS_VALUES)],
            'city' => ['required', 'string', 'max:255', 'not_regex:/[<>]/'],
            'address' => ['required', 'string', 'max:1000', 'not_regex:/[<>]/'],
            'password' => ['required', 'string', 'confirmed', Password::default()],
        ];
    }

    /**
     * Configure post-validation cross-field checks across name parts.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                ValidPersonName::validateFullNameParts(
                    $validator,
                    $this->input('first_name'),
                    $this->input('middle_name'),
                    $this->input('last_name'),
                );
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'first_name.required' => 'Please enter your first name.',
            'first_name.min' => 'First name must be at least 2 letters.',
            'middle_name.required' => 'Please enter your middle name.',
            'middle_name.min' => 'Middle name must be at least 2 letters.',
            'last_name.required' => 'Please enter your last name.',
            'last_name.min' => 'Last name must be at least 2 letters.',
            'phone.required' => 'Please enter your mobile number.',
            'gender.required' => 'Please select your gender.',
            'marital_status.required' => 'Please select your marital status.',
            'city.required' => 'Please enter your city.',
            'address.required' => 'Please enter your address.',
        ];
    }
}
