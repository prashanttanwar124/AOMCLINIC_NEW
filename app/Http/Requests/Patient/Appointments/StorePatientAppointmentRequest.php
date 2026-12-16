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
        return $this->user('patient') instanceof Patient;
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

                $settings = BookingSetting::current();

                if (! $settings->booking_enabled) {
                    $validator->errors()->add('appointment_date', 'Appointment booking is currently closed.');

                    return;
                }

                $selectedPatientId = (int) $this->input('patient_id');
                /** @var Patient $patient */
                $patient = $this->user('patient');

                if (! in_array($selectedPatientId, $patient->manageablePatientIds(), true)) {
                    $validator->errors()->add('patient_id', 'Invalid patient selected.');

                    return;
                }

                $appointmentDate = CarbonImmutable::createFromFormat('Y-m-d', (string) $this->input('appointment_date'), BookingSetting::CLINIC_TIMEZONE)->startOfDay();
                $appointmentSession = (string) $this->input('appointment_session');
                $maxBookableDate = $settings->maxBookableDate();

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
                $selectedToken = (int) $this->input('appointment_number');
                $slotAppointments = Appointment::query()
                    ->select(['appointment_order', 'patient_id'])
                    ->onDate($appointmentDate)
                    ->where('slot', Appointment::slotForSession($appointmentSession))
                    ->get();

                $bookedOrders = $slotAppointments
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

                $existingUpcoming = Appointment::activeUpcomingForPatient($selectedPatientId);

                if ($existingUpcoming !== null) {
                    $validator->errors()->add(
                        'appointment_number',
                        $existingUpcoming->activeBookingConflictMessage('edit or cancel it'),
                    );
                }

                if ($slotAppointments->contains('patient_id', $selectedPatientId)) {
                    $validator->errors()->add(
                        'appointment_number',
                        'This patient already has an appointment booked for this session.',
                    );
                }

                if ($selectedToken > $capacity) {
                    $validator->errors()->add(
                        'appointment_number',
                        'Selected token is not available for this slot.',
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
