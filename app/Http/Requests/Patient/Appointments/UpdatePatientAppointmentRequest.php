<?php

namespace App\Http\Requests\Patient\Appointments;

use App\Models\Appointment;
use App\Models\BookingSetting;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdatePatientAppointmentRequest extends FormRequest
{
    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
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
        $patient = $this->user('patient');
        /** @var Appointment|null $appointment */
        $appointment = $this->route('appointment');

        if (! $patient || ! $appointment) {
            return false;
        }

        if ($patient->parent_id !== null) {
            return $appointment->patient_id === $patient->id;
        }

        $allowedIds = $patient->newQuery()
            ->where('id', $patient->id)
            ->orWhere('parent_id', $patient->id)
            ->pluck('id')
            ->all();

        return in_array($appointment->patient_id, $allowedIds, true);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'appointment_date' => ['required', 'date', 'after_or_equal:'.BookingSetting::clinicToday()->toDateString()],
            'appointment_session' => ['required', 'string', Rule::in(['morning', 'evening'])],
            'appointment_number' => ['required', 'integer', 'min:1'],
            'appointment_type' => ['nullable', 'string', Rule::in(['new', 'follow_up'])],
            'reason_for_visit' => ['nullable', 'string', 'max:1000'],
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

                /** @var Appointment $appointment */
                $appointment = $this->route('appointment');
                $settings = BookingSetting::current();

                if (Str::lower((string) $appointment->status) === 'complete') {
                    $validator->errors()->add('appointment', 'Completed appointments cannot be edited.');

                    return;
                }

                if (
                    $appointment->appointment_date === null
                    || $settings->hasSessionStarted($appointment->appointment_date, (string) $appointment->slot)
                ) {
                    $validator->errors()->add(
                        'appointment',
                        'This appointment cannot be edited because the clinic session has already started.',
                    );

                    return;
                }

                if (! $settings->booking_enabled) {
                    $validator->errors()->add('appointment_date', 'Appointment booking is currently closed.');

                    return;
                }

                $newDate = CarbonImmutable::parse((string) $this->input('appointment_date'), BookingSetting::CLINIC_TIMEZONE);
                $newSession = (string) $this->input('appointment_session');
                $maxBookableDate = $settings->maxBookableDate();

                if ($newDate->gt($maxBookableDate)) {
                    $validator->errors()->add(
                        'appointment_date',
                        "Appointments can only be scheduled until {$maxBookableDate->toDateString()}.",
                    );
                }

                if ($settings->isClosedOn($newDate, $newSession)) {
                    $validator->errors()->add(
                        'appointment_session',
                        'Selected slot is unavailable for this date.',
                    );
                }

                if ($settings->hasSessionStarted($newDate, $newSession)) {
                    $validator->errors()->add(
                        'appointment_session',
                        'Cannot reschedule into a session that has already started.',
                    );
                }

                if ($settings->isBookingCutoffPassed($newDate, $newSession)) {
                    $validator->errors()->add(
                        'appointment_session',
                        'Booking for this session has closed (closes 15 minutes before session end).',
                    );
                }

                $otherActiveUpcoming = Appointment::activeUpcomingForPatient(
                    $appointment->patient_id,
                    excludeAppointmentId: $appointment->id,
                );

                if ($otherActiveUpcoming !== null) {
                    $validator->errors()->add(
                        'appointment_number',
                        $otherActiveUpcoming->activeBookingConflictMessage('edit or cancel it'),
                    );
                }

                $capacity = $settings->capacityForSession($newSession);
                $newSlot = Appointment::slotForSession($newSession);
                $selectedToken = (int) $this->input('appointment_number');

                $otherAppointmentsInSlot = Appointment::query()
                    ->whereDate('appointment_date', $newDate)
                    ->where('slot', $newSlot)
                    ->where('id', '!=', $appointment->id);
                $bookedWithinCapacity = $capacity > 0
                    ? (clone $otherAppointmentsInSlot)
                        ->whereBetween('appointment_order', [1, $capacity])
                        ->distinct('appointment_order')
                        ->count('appointment_order')
                    : 0;

                if ($capacity < 1 || $bookedWithinCapacity >= $capacity) {
                    $validator->errors()->add('appointment_session', 'Selected slot is already full.');
                }

                if ((clone $otherAppointmentsInSlot)
                    ->where('patient_id', $appointment->patient_id)
                    ->exists()) {
                    $validator->errors()->add(
                        'appointment_number',
                        'This patient already has an appointment booked for this session.',
                    );
                }

                if ($selectedToken > $capacity || (clone $otherAppointmentsInSlot)
                    ->where('appointment_order', $selectedToken)
                    ->exists()) {
                    $validator->errors()->add(
                        'appointment_number',
                        'Selected token is no longer available. Please choose another token.',
                    );
                }
            },
        ];
    }
}
