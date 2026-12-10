<?php

namespace App\Http\Requests\Admin\MedicineBookings;

use App\Models\MedicineBooking;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAdminMedicineBookingRequest extends FormRequest
{
    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $fulfillmentType = Str::lower(trim((string) $this->input('fulfillment_type', MedicineBooking::FULFILLMENT_PICKUP)));

        $this->merge([
            'patient_id' => $this->filled('patient_id') ? (int) $this->input('patient_id') : null,
            'request_type' => Str::lower(trim((string) $this->input('request_type', MedicineBooking::REQUEST_REPEAT))),
            'fulfillment_type' => $fulfillmentType,
            'preferred_date' => $fulfillmentType === MedicineBooking::FULFILLMENT_PICKUP && $this->filled('preferred_date')
                ? trim((string) $this->input('preferred_date'))
                : null,
            'preferred_session' => $fulfillmentType === MedicineBooking::FULFILLMENT_PICKUP && $this->filled('preferred_session')
                ? Str::lower(trim((string) $this->input('preferred_session')))
                : null,
            'delivery_address' => $fulfillmentType === MedicineBooking::FULFILLMENT_COURIER && $this->filled('delivery_address')
                ? trim((string) $this->input('delivery_address'))
                : null,
            'requested_days' => $this->filled('requested_days') ? (int) $this->input('requested_days') : null,
            'complaints' => $this->filled('complaints') ? trim((string) $this->input('complaints')) : null,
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
        $isPickup = $this->input('fulfillment_type') === MedicineBooking::FULFILLMENT_PICKUP;
        $isCourier = $this->input('fulfillment_type') === MedicineBooking::FULFILLMENT_COURIER;

        return [
            'patient_id' => ['required', 'integer', 'exists:patients,id'],
            'request_type' => ['required', 'string', Rule::in([
                MedicineBooking::REQUEST_REPEAT,
                MedicineBooking::REQUEST_NEW_COMPLAINTS,
            ])],
            'fulfillment_type' => ['required', 'string', Rule::in([
                MedicineBooking::FULFILLMENT_PICKUP,
                MedicineBooking::FULFILLMENT_COURIER,
            ])],
            'preferred_date' => $isPickup ? ['required', 'date'] : ['nullable', 'date'],
            'preferred_session' => $isPickup ? ['required', 'string', Rule::in(['morning', 'evening'])] : ['nullable', 'string'],
            'delivery_address' => $isCourier ? ['required', 'string', 'max:1000'] : ['nullable', 'string', 'max:1000'],
            'requested_days' => ['nullable', 'integer', 'min:1', 'max:180'],
            'complaints' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Configure validator after callbacks.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $active = MedicineBooking::activeForPatient((int) $this->input('patient_id'));

                if ($active !== null) {
                    $validator->errors()->add(
                        'patient_id',
                        "This patient already has an active medicine booking (#{$active->id} · {$active->statusLabel()}).",
                    );
                }
            },
        ];
    }
}
