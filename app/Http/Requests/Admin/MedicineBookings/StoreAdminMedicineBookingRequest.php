<?php

namespace App\Http\Requests\Admin\MedicineBookings;

use App\Models\MedicineBooking;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAdminMedicineBookingRequest extends FormRequest
{
    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'fulfillment_type' => $this->filled('fulfillment_type')
                ? strtolower(trim((string) $this->input('fulfillment_type')))
                : MedicineBooking::FULFILLMENT_PICKUP,
            'improvement_percentage' => $this->filled('improvement_percentage')
                ? (int) $this->input('improvement_percentage')
                : null,
            'requested_days' => $this->filled('requested_days')
                ? (int) $this->input('requested_days')
                : null,
            'delivery_address' => $this->filled('delivery_address')
                ? trim((string) $this->input('delivery_address'))
                : null,
            'complaints' => $this->filled('complaints')
                ? trim((string) $this->input('complaints'))
                : null,
            'chief_complaint' => $this->filled('chief_complaint')
                ? trim((string) $this->input('chief_complaint'))
                : null,
        ]);
    }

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
            'patient_id' => ['required', 'integer', 'exists:patients,id'],
            'fulfillment_type' => ['required', 'string', Rule::in([
                MedicineBooking::FULFILLMENT_PICKUP,
                MedicineBooking::FULFILLMENT_COURIER,
            ])],
            'improvement_percentage' => ['nullable', 'integer', 'min:0', 'max:100'],
            'requested_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'delivery_address' => [
                Rule::requiredIf(fn (): bool => $this->input('fulfillment_type') === MedicineBooking::FULFILLMENT_COURIER),
                'nullable',
                'string',
                'max:1000',
            ],
            'complaints' => ['nullable', 'string', 'max:2000'],
            'chief_complaint' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * Custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'patient_id.required' => 'Please select a patient.',
            'delivery_address.required' => 'Please enter a delivery address for courier delivery.',
        ];
    }
}
