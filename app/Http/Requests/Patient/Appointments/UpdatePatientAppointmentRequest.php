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

        if (! $patient instanceof Patient || ! $appointment instanceof Appointment) {
            return false;
        }

        return in_array((int) $appointment->patient_id, $patient->manageablePatientIds(), true);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'appointment_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.BookingSetting::clinicToday()->toDateString()],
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
            function (Validator $validator): void {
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

                $newDate = CarbonImmutable::createFromFormat('Y-m-d', (string) $this->input('appointment_date'), BookingSetting::CLINIC_TIMEZONE)->startOfDay();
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
                    ->select(['appointment_order', 'patient_id'])
                    ->onDate($newDate)
                    ->where('slot', $newSlot)
                    ->where('id', '!=', $appointment->id)
                    ->get();

                $bookedOrders = $otherAppointmentsInSlot
                    ->pluck('appointment_order')
                    ->map(fn (mixed $order): int => (int) $order)
                    ->filter(fn (int $order): bool => $order >= 1)
                    ->unique()
                    ->values()
                    ->all();

                $bookedWithinCapacity = collect($bookedOrders)
                    ->filter(fn (int $order): bool => $order <= $capacity)
                    ->count();

                if ($capacity < 1 || $bookedWithinCapacity >= $capacity) {
                    $validator->errors()->add('appointment_session', 'Selected slot is already full.');
                }

                if ($otherAppointmentsInSlot->contains('patient_id', $appointment->patient_id)) {
                    $validator->errors()->add(
                        'appointment_number',
                        'This patient already has an appointment booked for this session.',
                    );
                }

                if ($selectedToken > $capacity) {
                    $validator->errors()->add(
                        'appointment_number',
                        'Selected token is no longer available. Please choose another token.',
                    );
                } elseif ($capacity >= 1 && $bookedWithinCapacity < $capacity) {
                    $resolvedToken = Appointment::resolveAvailableTokenInGroup($selectedToken, $capacity, $bookedOrders);

                    if ($resolvedToken === null) {
                        ['start' => $groupStart, 'end' => $groupEnd] = Appointment::tokenGroupBounds($selectedToken, $capacity);
                        $validator->errors()->add(
                            'appointment_number',
                            "Token group {$groupStart}–{$groupEnd} is now full. Please select another available group.",
                        );
                    }
                }
            },
        ];
    }
}
