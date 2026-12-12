<?php

namespace App\Http\Requests\Admin\MedicineTracking;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMedicineTrackingBookingRequest extends FormRequest
{
    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $merged = [
            'payment_type' => $this->filled('payment_type') ? trim((string) $this->input('payment_type')) : null,
        ];

        if ($this->has('delivery_address')) {
            $merged['delivery_address'] = $this->filled('delivery_address')
                ? trim((string) $this->input('delivery_address'))
                : null;
        }

        if ($this->has('staff_notes')) {
            $merged['staff_notes'] = $this->filled('staff_notes')
                ? trim((string) $this->input('staff_notes'))
                : null;
        }

        $this->merge($merged);
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('manage patients');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'medicines' => ['nullable', 'array'],
            'medicines.*.name' => ['required', 'string', 'max:255'],
            'medicines.*.category' => ['nullable', 'string', 'max:50'],
            'medicines.*.size' => ['nullable', 'string', 'max:50'],
            'medicines.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'amount' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'payment_type' => ['required', 'string', 'max:50'],
            'delivery_address' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'staff_notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
