<?php

namespace App\Http\Requests\Admin\MedicineBookings;

use App\Models\MedicineBooking;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateAdminMedicineBookingRequest extends FormRequest
{
    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'status' => $this->filled('status') ? Str::lower(trim((string) $this->input('status'))) : MedicineBooking::STATUS_PENDING,
            'payment_status' => $this->filled('payment_status') ? Str::lower(trim((string) $this->input('payment_status'))) : 'unpaid',
            'days_prescription' => $this->filled('days_prescription') ? (int) $this->input('days_prescription') : null,
            'amount' => $this->filled('amount') ? $this->input('amount') : null,
            'follow_up_date' => $this->filled('follow_up_date') ? trim((string) $this->input('follow_up_date')) : null,
            'medication_instructions' => $this->filled('medication_instructions') ? trim((string) $this->input('medication_instructions')) : null,
            'staff_notes' => $this->filled('staff_notes') ? trim((string) $this->input('staff_notes')) : null,
            'delivery_address' => $this->filled('delivery_address') ? trim((string) $this->input('delivery_address')) : null,
            'payment_type' => $this->filled('payment_type') ? trim((string) $this->input('payment_type')) : null,
        ]);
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
            'status' => ['required', 'string', Rule::in([
                MedicineBooking::STATUS_PENDING,
                MedicineBooking::STATUS_READY,
                MedicineBooking::STATUS_DISPATCHED,
                MedicineBooking::STATUS_COMPLETED,
                MedicineBooking::STATUS_CANCELLED,
            ])],
            'medicines' => ['nullable', 'array'],
            'medicines.*.name' => ['required', 'string', 'max:255'],
            'medicines.*.category' => ['nullable', 'string', 'max:50'],
            'medicines.*.size' => ['nullable', 'string', 'max:50'],
            'medicines.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'days_prescription' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'follow_up_date' => ['nullable', 'date'],
            'medication_instructions' => ['nullable', 'string', 'max:2000'],
            'staff_notes' => ['nullable', 'string', 'max:1000'],
            'delivery_address' => ['nullable', 'string', 'max:1000'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'payment_type' => ['nullable', 'string', 'max:50'],
            'payment_status' => ['required', 'string', Rule::in(['paid', 'unpaid'])],
        ];
    }
}
