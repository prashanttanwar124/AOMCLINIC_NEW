<?php

namespace App\Http\Controllers\Patient;

use App\Events\QueueUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\Appointments\StorePatientAppointmentRequest;
use App\Http\Requests\Patient\Appointments\UpdatePatientAppointmentRequest;
use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\Patient;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PatientAppointmentController extends Controller
{
    /**
     * Show the patient's upcoming and past appointments with edit/cancel actions.
     */
    public function index(Request $request): Response
    {
        $patient = $request->user('patient');
        $settings = BookingSetting::current();

        $visiblePatientIds = $this->visiblePatientIds($patient);

        $upcomingAppointments = Appointment::query()
            ->select([
                'id',
                'patient_id',
                'appointment_date',
                'appointment_number',
                'appointment_order',
                'slot',
                'status',
                'appointment_type',
                'purpose_of_appointment',
                'created_at',
            ])
            ->with('patient:id,name')
            ->whereIn('patient_id', $visiblePatientIds)
            ->dateFrom(BookingSetting::clinicToday())
            ->whereNotIn('status', ['complete', 'Complete'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (Appointment $appointment) use ($patient, $settings): array {
                $sessionLabel = Appointment::sessionLabelForSlot($appointment->slot);
                $canModify = $appointment->appointment_date !== null
                    && Str::lower((string) $appointment->status) !== 'complete'
                    && ! $settings->hasSessionStarted($appointment->appointment_date, (string) $appointment->slot);

                return [
                    'id' => $appointment->id,
                    'date' => $appointment->appointment_date?->format('D, d M Y'),
                    'dateValue' => $appointment->appointment_date?->toDateString(),
                    'number' => $appointment->appointment_number,
                    'sequence' => (int) $appointment->appointment_order,
                    'patientId' => $appointment->patient_id,
                    'patientName' => $appointment->patient?->name ?? $patient->name,
                    'reason' => $appointment->purpose_of_appointment,
                    'session' => $sessionLabel,
                    'sessionValue' => Str::lower($sessionLabel),
                    'sessionStartLabel' => $appointment->appointment_date
                        ? $settings->sessionStartAt($appointment->appointment_date, (string) $appointment->slot)->format('g:i A')
                        : null,
                    'status' => $appointment->status,
                    'type' => $appointment->appointment_type,
                    'typeValue' => Str::of((string) $appointment->appointment_type)->lower()->replace(' ', '_')->toString(),
                    'canModify' => $canModify,
                ];
            })
            ->values();

        $pastAppointments = Appointment::query()
            ->select([
                'id',
                'patient_id',
                'appointment_date',
                'slot',
                'status',
                'appointment_type',
                'purpose_of_appointment',
            ])
            ->with('patient:id,name')
            ->whereIn('patient_id', $visiblePatientIds)
            ->whereIn('status', ['complete', 'Complete'])
            ->orderByDesc('appointment_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Appointment $appointment): array => [
                'id' => $appointment->id,
                'date' => $appointment->appointment_date?->format('D, d M Y'),
                'session' => Appointment::sessionLabelForSlot($appointment->slot),
                'patientId' => $appointment->patient_id,
                'patientName' => $appointment->patient?->name ?? $patient->name,
                'type' => $appointment->appointment_type,
                'reason' => $appointment->purpose_of_appointment,
            ])
            ->values();

        $familyMembers = count($visiblePatientIds) > 1
            ? Patient::query()
                ->select(['id', 'name', 'parent_id'])
                ->whereIn('id', $visiblePatientIds)
                ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$patient->id])
                ->orderBy('name')
                ->get()
                ->map(fn (Patient $member): array => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'isSelf' => $member->id === $patient->id,
                ])
                ->values()
                ->all()
            : [];

        return Inertia::render('patient/Appointments', [
            'upcomingAppointments' => $upcomingAppointments,
            'pastAppointments' => $pastAppointments,
            'familyMembers' => $familyMembers,
            'appointmentTypes' => [
                ['label' => 'New consultation', 'value' => 'new'],
                ['label' => 'Follow up', 'value' => 'follow_up'],
            ],
            'dateOptions' => $this->dateOptions($settings),
            'bookingEnabled' => (bool) $settings->booking_enabled,
        ]);
    }

    /**
     * Show patient booking form.
     */
    public function create(Request $request): Response
    {
        $settings = BookingSetting::current();
        /** @var Patient $patient */
        $patient = $request->user('patient');
        $manageableIds = $patient->manageablePatientIds();

        $familyPatients = Patient::query()
            ->whereIn('id', $manageableIds)
            ->withCount('appointments')
            ->orderBy('name')
            ->get();

        $activeAppointmentsByPatient = Appointment::query()
            ->whereIn('patient_id', $manageableIds)
            ->dateFrom(BookingSetting::clinicToday())
            ->notCompleted()
            ->orderBy('appointment_date')
            ->get()
            ->groupBy('patient_id');

        $accountBlocked = $patient->isFamilyBookingBlocked();
        $accountBlockedReason = $accountBlocked
            ? ($patient->familyBookingBlockedReason() ?? Patient::defaultBookingBlockedMessage())
            : null;

        $bookablePatients = $familyPatients->map(function (Patient $p) use ($patient, $activeAppointmentsByPatient, $accountBlocked, $accountBlockedReason): array {
            /** @var Appointment|null $activeApt */
            $activeApt = $activeAppointmentsByPatient->get($p->id)?->first();
            $memberBlocked = $accountBlocked || (bool) $p->booking_blocked;

            return [
                'id' => $p->id,
                'name' => $p->name.($p->id === $patient->id ? ' (Self)' : ''),
                'has_prior_appointments' => $p->appointments_count > 0,
                'active_appointment' => Appointment::activeUpcomingSummary($activeApt),
                'booking_blocked' => $memberBlocked,
                'booking_blocked_reason' => $memberBlocked
                    ? ($p->booking_blocked_reason ?: $accountBlockedReason)
                    : null,
            ];
        });

        return Inertia::render('patient/Booking', [
            'appointmentTypes' => [
                ['label' => 'New consultation', 'value' => 'new'],
                ['label' => 'Follow up', 'value' => 'follow_up'],
            ],
            'bookablePatients' => $bookablePatients,
            'defaultPatientId' => $patient->id,
            'dateOptions' => $this->dateOptions($settings),
            'bookingEnabled' => (bool) $settings->booking_enabled,
            'accountBookingBlocked' => $accountBlocked,
            'accountBookingBlockedReason' => $accountBlockedReason,
            'noticeEnabled' => (bool) $settings->notice_enabled,
            'noticeText' => $settings->notice_text,
        ]);
    }

    /**
     * Store patient booking.
     */
    public function store(StorePatientAppointmentRequest $request): RedirectResponse|JsonResponse
    {
        /** @var Patient $authPatient */
        $authPatient = $request->user('patient');
        $validated = $request->validated();
        $selectedPatientId = (int) $validated['patient_id'];
        $appointmentDate = CarbonImmutable::createFromFormat('Y-m-d', (string) $validated['appointment_date'], BookingSetting::CLINIC_TIMEZONE)->startOfDay();
        $appointmentDateString = $appointmentDate->toDateString();
        $slot = Appointment::slotForSession($validated['appointment_session']);
        $requestedToken = (int) $validated['appointment_number'];

        $appointment = Cache::lock("appointment-slot:{$appointmentDateString}:{$slot}", 10)->block(
            5,
            fn (): Appointment => DB::transaction(function () use ($authPatient, $validated, $selectedPatientId, $appointmentDate, $appointmentDateString, $slot, $requestedToken): Appointment {
                /** @var Patient $targetPatient */
                $targetPatient = Patient::query()->whereKey($selectedPatientId)->lockForUpdate()->firstOrFail();

                if ($authPatient->isFamilyBookingBlocked() || $targetPatient->isFamilyBookingBlocked()) {
                    $reason = $targetPatient->familyBookingBlockedReason()
                        ?? $authPatient->familyBookingBlockedReason()
                        ?? Patient::defaultBookingBlockedMessage();

                    throw ValidationException::withMessages([
                        'patient_id' => $reason,
                    ]);
                }

                $settings = BookingSetting::current();
                $capacity = $settings->capacityForSession($validated['appointment_session']);

                if (! $settings->booking_enabled) {
                    throw ValidationException::withMessages([
                        'appointment_date' => 'Appointment booking is currently closed.',
                    ]);
                }

                if ($appointmentDate->gt($settings->maxBookableDate())) {
                    throw ValidationException::withMessages([
                        'appointment_date' => "Appointments can only be booked until {$settings->maxBookableDate()->toDateString()}.",
                    ]);
                }

                if ($settings->isClosedOn($appointmentDate, $validated['appointment_session'])) {
                    throw ValidationException::withMessages([
                        'appointment_session' => 'Selected slot is unavailable for this date.',
                    ]);
                }

                if ($settings->isBookingCutoffPassed($appointmentDate, $validated['appointment_session'])) {
                    throw ValidationException::withMessages([
                        'appointment_session' => 'Booking for this session has closed (closes 15 minutes before session end).',
                    ]);
                }

                if ($requestedToken > $capacity) {
                    throw ValidationException::withMessages([
                        'appointment_number' => 'Selected token is no longer available. Please choose another token.',
                    ]);
                }

                $existingUpcoming = Appointment::activeUpcomingForPatient($selectedPatientId, lockForUpdate: true);

                if ($existingUpcoming !== null) {
                    throw ValidationException::withMessages([
                        'appointment_number' => $existingUpcoming->activeBookingConflictMessage('edit or cancel it'),
                    ]);
                }

                $slotAppointments = Appointment::query()
                    ->select('appointment_order', 'patient_id')
                    ->onDate($appointmentDateString)
                    ->where('slot', $slot)
                    ->lockForUpdate()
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
                    throw ValidationException::withMessages([
                        'appointment_session' => 'Selected slot is already full.',
                    ]);
                }

                if ($slotAppointments->contains('patient_id', $selectedPatientId)) {
                    throw ValidationException::withMessages([
                        'appointment_number' => 'This patient already has an appointment booked for this session.',
                    ]);
                }

                $assignedToken = Appointment::resolveAvailableTokenInGroup($requestedToken, $capacity, $bookedOrders);

                if ($assignedToken === null) {
                    ['start' => $groupStart, 'end' => $groupEnd] = Appointment::tokenGroupBounds($requestedToken, $capacity);

                    throw ValidationException::withMessages([
                        'appointment_number' => "Token group {$groupStart}–{$groupEnd} is now full. Please select another available group.",
                    ]);
                }

                $hasPriorAppointment = Appointment::query()
                    ->where('patient_id', $selectedPatientId)
                    ->exists();
                $appointmentType = ! empty($validated['appointment_type'])
                    ? Str::of($validated['appointment_type'])->replace('_', ' ')->title()->toString()
                    : ($hasPriorAppointment ? 'Follow Up' : 'New');

                try {
                    return Appointment::query()->create([
                        'patient_id' => $selectedPatientId,
                        'appointment_date' => $appointmentDateString,
                        'appointment_number' => (string) $assignedToken,
                        'appointment_order' => $assignedToken,
                        'slot' => $slot,
                        'appointment_type' => $appointmentType,
                        'purpose_of_appointment' => $validated['reason_for_visit'] ?? null,
                        'status' => 'pending',
                    ]);
                } catch (UniqueConstraintViolationException) {
                    throw ValidationException::withMessages([
                        'appointment_number' => 'Selected token is no longer available. Please choose another token.',
                    ]);
                }
            }),
        );

        $sessionLabel = Appointment::sessionLabelForSlot($appointment->slot);
        $isToday = $appointment->appointment_date?->toDateString() === BookingSetting::clinicToday()->toDateString();

        broadcast(new QueueUpdated($sessionLabel, affectsPublicQueue: $isToday, affectsBooking: true))->toOthers();

        $assignedToken = (int) $appointment->appointment_order;
        $toastMessage = $assignedToken !== $requestedToken
            ? "Token #{$requestedToken} was just booked, so you were assigned Token #{$assignedToken} for {$appointment->appointment_date->format('d M Y')} ({$sessionLabel})."
            : "Appointment booked for {$appointment->appointment_date->format('d M Y')} ({$sessionLabel}) with token {$appointment->appointment_number}.";

        $toast = [
            'type' => 'success',
            'message' => $toastMessage,
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'toast' => $toast,
                'redirect' => route('patient.dashboard'),
            ]);
        }

        Inertia::flash('toast', $toast);

        return to_route('patient.dashboard');
    }

    /**
     * Reschedule or edit an upcoming patient appointment before its clinic session starts.
     */
    public function update(UpdatePatientAppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        $validated = $request->validated();
        $appointmentDate = CarbonImmutable::createFromFormat('Y-m-d', (string) $validated['appointment_date'], BookingSetting::CLINIC_TIMEZONE)->startOfDay();
        $appointmentDateString = $appointmentDate->toDateString();
        $newSlot = Appointment::slotForSession($validated['appointment_session']);
        $requestedToken = (int) $validated['appointment_number'];

        [$updated, $oldSessionLabel, $oldDateString] = Cache::lock("appointment-slot:{$appointmentDateString}:{$newSlot}", 10)->block(
            5,
            fn (): array => DB::transaction(function () use ($appointment, $validated, $appointmentDate, $appointmentDateString, $newSlot, $requestedToken): array {
                Patient::query()->whereKey($appointment->patient_id)->lockForUpdate()->firstOrFail();

                $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();
                $oldSessionLabel = Appointment::sessionLabelForSlot($locked->slot);
                $oldDateString = $locked->appointment_date?->toDateString();
                $settings = BookingSetting::current();
                $capacity = $settings->capacityForSession($validated['appointment_session']);

                if (! $settings->booking_enabled) {
                    throw ValidationException::withMessages([
                        'appointment_date' => 'Appointment booking is currently closed.',
                    ]);
                }

                if (
                    Str::lower((string) $locked->status) === 'complete'
                    || $locked->appointment_date === null
                    || $settings->hasSessionStarted($locked->appointment_date, (string) $locked->slot)
                ) {
                    throw ValidationException::withMessages([
                        'appointment' => 'This appointment cannot be edited because the clinic session has already started.',
                    ]);
                }

                if ($appointmentDate->gt($settings->maxBookableDate())) {
                    throw ValidationException::withMessages([
                        'appointment_date' => "Appointments can only be scheduled until {$settings->maxBookableDate()->toDateString()}.",
                    ]);
                }

                if ($settings->isClosedOn($appointmentDate, $validated['appointment_session'])) {
                    throw ValidationException::withMessages([
                        'appointment_session' => 'Selected slot is unavailable for this date.',
                    ]);
                }

                if ($settings->hasSessionStarted($appointmentDate, $validated['appointment_session'])) {
                    throw ValidationException::withMessages([
                        'appointment_session' => 'Cannot reschedule into a session that has already started.',
                    ]);
                }

                if ($settings->isBookingCutoffPassed($appointmentDate, $validated['appointment_session'])) {
                    throw ValidationException::withMessages([
                        'appointment_session' => 'Booking for this session has closed (closes 15 minutes before session end).',
                    ]);
                }

                $otherAppointmentsInSlot = Appointment::query()
                    ->select('appointment_order', 'patient_id')
                    ->onDate($appointmentDateString)
                    ->where('slot', $newSlot)
                    ->where('id', '!=', $locked->id)
                    ->lockForUpdate()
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
                    throw ValidationException::withMessages([
                        'appointment_session' => 'Selected slot is already full.',
                    ]);
                }

                if ($otherAppointmentsInSlot->contains('patient_id', $locked->patient_id)) {
                    throw ValidationException::withMessages([
                        'appointment_number' => 'This patient already has an appointment booked for this session.',
                    ]);
                }

                if ($requestedToken > $capacity) {
                    throw ValidationException::withMessages([
                        'appointment_number' => 'Selected token is no longer available. Please choose another token.',
                    ]);
                }

                $assignedToken = Appointment::resolveAvailableTokenInGroup($requestedToken, $capacity, $bookedOrders);

                if ($assignedToken === null) {
                    ['start' => $groupStart, 'end' => $groupEnd] = Appointment::tokenGroupBounds($requestedToken, $capacity);

                    throw ValidationException::withMessages([
                        'appointment_number' => "Token group {$groupStart}–{$groupEnd} is now full. Please select another available group.",
                    ]);
                }

                $updateData = [
                    'appointment_date' => $appointmentDateString,
                    'appointment_number' => (string) $assignedToken,
                    'appointment_order' => $assignedToken,
                    'slot' => $newSlot,
                    'purpose_of_appointment' => $validated['reason_for_visit'] ?? null,
                ];

                if (! empty($validated['appointment_type'])) {
                    $updateData['appointment_type'] = Str::of($validated['appointment_type'])->replace('_', ' ')->title()->toString();
                }

                try {
                    $locked->update($updateData);
                } catch (UniqueConstraintViolationException) {
                    throw ValidationException::withMessages([
                        'appointment_number' => 'Selected token is no longer available. Please choose another token.',
                    ]);
                }

                return [$locked->fresh(), $oldSessionLabel, $oldDateString];
            }),
        );

        $newSessionLabel = Appointment::sessionLabelForSlot($updated->slot);
        $todayIso = BookingSetting::clinicToday()->toDateString();
        $affectsTodayQueue = $oldDateString === $todayIso || $updated->appointment_date?->toDateString() === $todayIso;
        $broadcastSession = $oldSessionLabel !== $newSessionLabel ? 'All' : $newSessionLabel;

        broadcast(new QueueUpdated($broadcastSession, affectsPublicQueue: $affectsTodayQueue, affectsBooking: true))->toOthers();

        $assignedToken = (int) $updated->appointment_order;
        $toastMessage = $assignedToken !== $requestedToken
            ? "Token #{$requestedToken} was just booked, so your appointment was updated to {$updated->appointment_date->format('d M Y')} ({$newSessionLabel}) with token {$updated->appointment_number}."
            : "Appointment updated to {$updated->appointment_date->format('d M Y')} ({$newSessionLabel}) with token {$updated->appointment_number}.";

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $toastMessage,
        ]);

        return back();
    }

    /**
     * Cancel/delete an upcoming patient appointment before its clinic session starts.
     */
    public function destroy(Request $request, Appointment $appointment): RedirectResponse
    {
        /** @var Patient $patient */
        $patient = $request->user('patient');
        $allowedPatientIds = $this->visiblePatientIds($patient);

        abort_unless(in_array((int) $appointment->patient_id, $allowedPatientIds, true), 403);

        $result = DB::transaction(function () use ($appointment): array {
            /** @var Appointment $locked */
            $locked = Appointment::query()
                ->lockForUpdate()
                ->findOrFail($appointment->id);

            if (Str::lower((string) $locked->status) === 'complete') {
                return [
                    'error' => 'Completed appointments cannot be cancelled.',
                ];
            }

            $settings = BookingSetting::current();

            if (
                $locked->appointment_date === null
                || $settings->hasSessionStarted($locked->appointment_date, (string) $locked->slot)
            ) {
                return [
                    'error' => 'This appointment cannot be cancelled because the clinic session has already started.',
                ];
            }

            $sessionLabel = Appointment::sessionLabelForSlot($locked->slot);
            $tokenNumber = $locked->appointment_number;
            $dateLabel = $locked->appointment_date->format('d M Y');
            $dateIso = $locked->appointment_date->toDateString();

            $locked->delete();

            return [
                'error' => null,
                'sessionLabel' => $sessionLabel,
                'tokenNumber' => $tokenNumber,
                'dateLabel' => $dateLabel,
                'dateIso' => $dateIso,
            ];
        });

        if ($result['error'] !== null) {
            return back()->withErrors([
                'appointment' => $result['error'],
            ]);
        }

        $isToday = $result['dateIso'] === BookingSetting::clinicToday()->toDateString();
        broadcast(new QueueUpdated($result['sessionLabel'], affectsPublicQueue: $isToday, affectsBooking: true))->toOthers();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Appointment (Token {$result['tokenNumber']} on {$result['dateLabel']}) cancelled successfully.",
        ]);

        if ($request->boolean('rebook')) {
            return to_route('patient.appointments.create');
        }

        return back();
    }

    /**
     * Resolve the patient IDs visible to the authenticated patient account.
     *
     * @return list<int>
     */
    private function visiblePatientIds(Patient $patient): array
    {
        return $patient->manageablePatientIds();
    }

    /**
     * Build date options with remaining capacity.
     *
     * @return array<int, array<string, mixed>>
     */
    private function dateOptions(BookingSetting $settings): array
    {
        $startDate = BookingSetting::clinicToday();
        $daysToShow = $settings->effectiveBookingOpenDays();
        $lastDate = $startDate->addDays($daysToShow - 1);

        $bookedSlots = Appointment::query()
            ->select(['appointment_date', 'slot', 'appointment_order'])
            ->betweenDates($startDate, $lastDate)
            ->get()
            ->groupBy(
                fn (Appointment $appointment): string => "{$appointment->appointment_date->toDateString()}-".Str::lower(Appointment::sessionLabelForSlot($appointment->slot))
            );

        return collect(range(0, $daysToShow - 1))
            ->map(function (int $offset) use ($bookedSlots, $settings, $startDate): array {
                $date = $startDate->addDays($offset);

                $sessions = collect(['morning' => 'Morning', 'evening' => 'Evening'])
                    ->map(function (string $label, string $value) use ($bookedSlots, $date, $settings): array {
                        $key = "{$date->toDateString()}-{$value}";
                        $capacity = $settings->capacityForSession($value);
                        $closed = ! $settings->booking_enabled
                            || $settings->isClosedOn($date, $value)
                            || $settings->isBookingCutoffPassed($date, $value);
                        $cutoffAt = $settings->sessionCutoffAt($date, $value);
                        $closingTime = $value === 'evening'
                            ? $settings->evening_closing_time
                            : $settings->morning_closing_time;
                        $bookedTokens = $bookedSlots->get($key, collect())
                            ->pluck('appointment_order')
                            ->map(fn (mixed $sequence): int => (int) $sequence)
                            ->all();
                        $availableTokens = $closed || $capacity < 1
                            ? []
                            : collect(range(1, $capacity))
                                ->reject(fn (int $token): bool => in_array($token, $bookedTokens, true))
                                ->values()
                                ->all();
                        $remaining = count($availableTokens);

                        return [
                            'availableTokens' => $availableTokens,
                            'closed' => $closed,
                            'closingTime' => $closingTime,
                            'cutoffAt' => $cutoffAt?->toIso8601String(),
                            'disabled' => $closed || $remaining < 1,
                            'label' => $label,
                            'remaining' => $remaining,
                            'value' => $value,
                        ];
                    })
                    ->values()
                    ->all();

                $disabled = collect($sessions)->every(fn (array $session): bool => (bool) $session['disabled']);

                return [
                    'label' => $date->format('D, d M Y'),
                    'value' => $date->toDateString(),
                    'sessions' => $sessions,
                    'disabled' => $disabled,
                ];
            })
            ->all();
    }
}
