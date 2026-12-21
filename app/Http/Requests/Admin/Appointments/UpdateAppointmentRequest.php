<?php

namespace App\Http\Requests\Admin\Appointments;

use App\Models\AppointmentVital;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAppointmentRequest extends FormRequest
{
    /**
     * Editable clinical / history columns the admin can write to from the
     * booking desk detail form. Patient identity fields are intentionally
     * excluded—they belong to the patient profile.
     *
     * @var list<string>
     */
    public const EDITABLE_FIELDS = [
        'purpose_of_appointment',
        'chief_complaint',
        'present_complaint',
        'associated_complaint',
        'past_history',
        'family_history_father_side',
        'family_history_mother_side',
        'history_of_vaccination',
        'addiction',
        'diet',
        'occupation',
        'number_of_children',
        'medicine_taking',
        'appetite',
        'thirst',
        'sleep',
        'urine',
        'stool',
        'pysical_examination',
        'as_a_person',
        'nature_of_person',
        'anxiety',
        'fear',
        'nature',
        'dreams',
        'desire',
        'craving',
        'diagnosis',
        'treatment',
        'medication_instructions',
        'staff_notes',
        'amount',
    ];

    /**
     * Text columns backed by TEXT in the database schema.
     *
     * @var list<string>
     */
    private const LONG_TEXT_FIELDS = [
        'purpose_of_appointment',
        'chief_complaint',
        'present_complaint',
        'associated_complaint',
        'history_of_vaccination',
        'diagnosis',
        'treatment',
        'staff_notes',
    ];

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
        $rules = [
            'follow_up_day' => ['nullable', 'date'],
            'follow_up_reminder_blocked' => ['sometimes', 'boolean'],
            'days_prescription' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'complete' => ['sometimes', 'boolean'],
            'medicines' => ['required', 'array', 'min:1'],
            'medicines.*.id' => ['required', 'string', 'max:255'],
            'medicines.*.label' => ['required', 'string', 'max:500'],
            'medicines.*.medicine_id' => ['nullable', 'string', 'max:50'],
            'medicines.*.category_id' => ['nullable', 'string', 'max:50'],
            'medicines.*.size_id' => ['nullable', 'string', 'max:50'],
            'medicines.*.quantity' => ['nullable', 'integer', 'min:0'],
            'temperature' => ['nullable', 'string', 'max:50'],
            'weight' => ['nullable', 'string', 'max:50'],
            'blood_pressure' => ['nullable', 'string', 'max:50'],
            'pulse_rate' => ['nullable', 'string', 'max:50'],
            'spo2' => ['nullable', 'string', 'max:50'],
            'medical_history' => ['nullable', 'array'],
            'medical_history.*' => ['string', Rule::in(AppointmentVital::MEDICAL_HISTORY_OPTIONS)],
            'medical_history_other' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'chief_complaint' => ['required', 'string', 'max:5000'],
            'present_complaint' => ['required', 'string', 'max:5000'],
            'treatment' => ['required', 'string', 'max:5000'],
            'medication_instructions' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
        ];

        foreach (self::EDITABLE_FIELDS as $field) {
            if (! in_array($field, ['chief_complaint', 'present_complaint', 'treatment', 'medication_instructions', 'amount'], true)) {
                $maxRule = in_array($field, self::LONG_TEXT_FIELDS, true) ? 'max:5000' : 'max:255';
                $rules[$field] = ['nullable', 'string', $maxRule];
            }
        }

        return $rules;
    }

    /**
     * Custom attribute names for clear clinical validation messages.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'chief_complaint' => 'chief complaint',
            'present_complaint' => 'presenting complaint',
            'treatment' => 'rubric chart data',
            'medication_instructions' => 'medication instructions',
        ];
    }
}
