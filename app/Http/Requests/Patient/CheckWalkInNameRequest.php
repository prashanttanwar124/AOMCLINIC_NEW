<?php

namespace App\Http\Requests\Patient;

use App\Rules\ValidPersonName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CheckWalkInNameRequest extends FormRequest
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

        $this->merge([
            'first_name' => $clean($this->input('first_name')),
            'middle_name' => $clean($this->input('middle_name')),
            'last_name' => $clean($this->input('last_name')),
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
        ];
    }
}
