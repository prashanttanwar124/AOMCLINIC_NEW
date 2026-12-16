<?php

namespace App\Http\Requests\Patient\MedicineBookings;

use App\Models\MedicineBooking;
use App\Models\Patient;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePatientMedicineBookingRequest extends FormRequest
{
    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $fulfillmentType = Str::lower(trim((string) $this->input('fulfillment_type', MedicineBooking::FULFILLMENT_PICKUP)));

        $improvementInput = $this->input('improvement_percentage');
        $improvementPercentage = ($improvementInput !== null && $improvementInput !== '')
            ? (int) $improvementInput
            : null;

        $this->merge([
            'patient_id' => $this->filled('patient_id')
                ? (int) $this->input('patient_id')
                : ($this->user('patient')?->id),
            'fulfillment_type' => $fulfillmentType,
            'improvement_percentage' => $improvementPercentage,
            'delivery_address' => $fulfillmentType === MedicineBooking::FULFILLMENT_COURIER && $this->filled('delivery_address')
                ? trim((string) $this->input('delivery_address'))
                : null,
            'requested_days' => $this->filled('requested_days')
                ? (int) $this->input('requested_days')
                : null,
            'complaints' => $this->filled('complaints')
                ? trim((string) $this->input('complaints'))
                : null,
        ]);
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user('patient') instanceof Patient;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isCourier = $this->input('fulfillment_type') === MedicineBooking::FULFILLMENT_COURIER;

        return [
            'patient_id' => ['required', 'integer', 'exists:patients,id'],
            'fulfillment_type' => ['required', 'string', Rule::in([
                MedicineBooking::FULFILLMENT_PICKUP,
                MedicineBooking::FULFILLMENT_COURIER,
            ])],
            'improvement_percentage' => ['required', 'integer', 'min:0', 'max:100'],
            'delivery_address' => $isCourier
                ? ['required', 'string', 'max:1000']
                : ['nullable', 'string', 'max:1000'],
            'requested_days' => ['nullable', 'integer', 'min:1', 'max:180'],
            'complaints' => ['nullable', 'string', 'max:2000'],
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
            'delivery_address.required' => 'Please enter your delivery address for courier dispatch.',
            'improvement_percentage.required' => 'Please select how much better you are feeling.',
            'improvement_percentage.min' => 'Improvement percentage must be between 0% and 100%.',
            'improvement_percentage.max' => 'Improvement percentage must be between 0% and 100%.',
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

                /** @var Patient $patient */
                $patient = $this->user('patient');
                $selectedPatientId = (int) $this->input('patient_id');

                if (! in_array($selectedPatientId, $patient->manageablePatientIds(), true)) {
                    $validator->errors()->add('patient_id', 'Invalid family member selected.');

                    return;
                }

                $activeBooking = MedicineBooking::activeForPatient($selectedPatientId);

                if ($activeBooking !== null) {
                    $validator->errors()->add(
                        'patient_id',
                        "This member already has an active medicine booking ({$activeBooking->patientStatusLabel()}). Please wait until it is completed or cancel it first.",
                    );
                }
            },
        ];
    }
}
