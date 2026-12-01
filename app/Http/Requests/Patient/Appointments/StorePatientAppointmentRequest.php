<?php

namespace App\Http\Requests\Patient\Appointments;

use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\Patient;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePatientAppointmentRequest extends FormRequest
{
    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'patient_id' => $this->filled('patient_id')
                ? (int) $this->input('patient_id')
                : ($this->user('patient')?->id),
            'appointment_session' => Str::lower((string) $this->input('appointment_session')),
            'appointment_type' => $this->filled('appointment_type')
                ? Str::lower((string) $this->input('appointment_type'))
                : null,
            'appointment_number' => $this->filled('appointment_number')
                ? (int) $this->input('appointment_number')
                : null,
            'reason_for_visit' => $this->filled('reason_for_visit')
                ? trim((string) $this->input('reason_for_visit'))
                : null,
        ]);
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user('patient') !== null;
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
            'appointment_date' => ['required', 'date', 'after_or_equal:today'],
            'appointment_session' => ['required', 'string', Rule::in(['morning', 'evening'])],
            'appointment_number' => ['required', 'integer', 'min:1'],
            'appointment_type' => ['nullable', 'string', Rule::in(['new', 'follow_up'])],
            'reason_for_visit' => ['nullable', 'string'],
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
            function ($validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $settings = BookingSetting::current();

                if (! $settings->booking_enabled) {
                    $validator->errors()->add('appointment_date', 'Appointment booking is currently closed.');

                    return;
                }

                $selectedPatientId = (int) $this->input('patient_id');
                $patient = $this->user('patient');
                $ownerId = $patient->parent_id ?? $patient->id;

                // Validate that the selected patient belongs to this account hierarchy
                $isValid = Patient::where('id', $selectedPatientId)
                    ->where(function ($query) use ($ownerId) {
                        $query->where('id', $ownerId)
                            ->orWhere('parent_id', $ownerId);
                    })
                    ->exists();

                if (! $isValid) {
                    $validator->errors()->add('patient_id', 'Invalid patient selected.');

                    return;
                }

                $appointmentDate = CarbonImmutable::parse((string) $this->input('appointment_date'));
                $appointmentSession = (string) $this->input('appointment_session');
                $maxBookableDate = today()->addDays(max(((int) $settings->booking_open_days) - 1, 0));

                if ($appointmentDate->gt($maxBookableDate)) {
                    $validator->errors()->add(
                        'appointment_date',
                        "Appointments can only be booked until {$maxBookableDate->toDateString()}.",
                    );
                }

                if ($settings->isClosedOn($appointmentDate, $appointmentSession)) {
                    $validator->errors()->add(
                        'appointment_session',
                        'Selected slot is unavailable for this date.',
                    );
                }

                if ($settings->isBookingCutoffPassed($appointmentDate, $appointmentSession)) {
                    $validator->errors()->add(
                        'appointment_session',
                        'Booking for this session has closed (closes 15 minutes before session end).',
                    );
                }

                $capacity = $settings->capacityForSession($appointmentSession);
                $appointmentsForSlot = Appointment::query()
                    ->whereDate('appointment_date', $appointmentDate)
                    ->where('slot', Appointment::slotForSession($appointmentSession));
                $selectedToken = (int) $this->input('appointment_number');
                $bookedWithinCapacity = $capacity > 0
                    ? (clone $appointmentsForSlot)
                        ->whereBetween('appointment_order', [1, $capacity])
                        ->distinct('appointment_order')
                        ->count('appointment_order')
                    : 0;

                if ($capacity < 1 || $bookedWithinCapacity >= $capacity) {
                    $validator->errors()->add('appointment_session', 'Selected slot is already full.');
                }

                $existingUpcoming = Appointment::query()
                    ->where('patient_id', $selectedPatientId)
                    ->whereDate('appointment_date', '>=', today()->toDateString())
                    ->whereRaw("LOWER(COALESCE(status, '')) != ?", ['complete'])
                    ->orderBy('appointment_date')
                    ->first();

                if ($existingUpcoming !== null) {
                    $existingDate = $existingUpcoming->appointment_date?->format('d M Y') ?? 'an upcoming date';
                    $existingSession = Appointment::sessionLabelForSlot($existingUpcoming->slot);
                    $validator->errors()->add(
                        'appointment_number',
                        "This patient already has an active appointment on {$existingDate} ({$existingSession}, Token #{$existingUpcoming->appointment_number}). Please edit or cancel it before booking a new one.",
                    );
                }

                if ((clone $appointmentsForSlot)
                    ->where('patient_id', $selectedPatientId)
                    ->exists()) {
                    $validator->errors()->add(
                        'appointment_number',
                        'This patient already has an appointment booked for this session.',
                    );
                }

                if ($selectedToken > $capacity || (clone $appointmentsForSlot)
                    ->where('appointment_order', $selectedToken)
                    ->exists()) {
                    $validator->errors()->add(
                        'appointment_number',
                        'Selected token is not available for this slot.',
                    );
                }
            },
        ];
    }
}
