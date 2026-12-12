<?php

namespace App\Http\Requests\Admin\Appointments;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreAppointmentRubricChartRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() instanceof User && $this->user()->can('manage patients');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'images' => ['required', 'array', 'min:1', 'max:10'],
            'images.*' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:10240'],
            'caption' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Custom validation messages for rubric chart uploads.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'images.required' => 'Please select at least one rubric chart image to upload.',
            'images.max' => 'You can upload up to 10 rubric chart images at once.',
            'images.*.image' => 'Each uploaded file must be a valid image.',
            'images.*.mimes' => 'Only JPG, PNG, WebP, and GIF images are supported.',
            'images.*.max' => 'Each rubric chart image must be 10 MB or smaller.',
        ];
    }
}
