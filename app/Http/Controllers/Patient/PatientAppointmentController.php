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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            ->with('patient:id,name')
            ->whereIn('patient_id', $visiblePatientIds)
            ->whereDate('appointment_date', '>=', today()->toDateString())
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
                'diagnosis' => $appointment->diagnosis,
                'treatment' => $appointment->treatment,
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
    public function create(): Response
    {
        $settings = BookingSetting::current();
        $patient = request()->user('patient');
        $ownerId = $patient->parent_id ?? $patient->id;

        $familyPatients = Patient::where('parent_id', $ownerId)
            ->orWhere('id', $ownerId)
            ->withCount('appointments')
            ->orderBy('name')
            ->get();

        $activeAppointmentsByPatient = Appointment::query()
            ->whereIn('patient_id', $familyPatients->pluck('id'))
            ->whereDate('appointment_date', '>=', today()->toDateString())
            ->whereRaw("LOWER(COALESCE(status, '')) != ?", ['complete'])
            ->orderBy('appointment_date')
            ->get()
            ->groupBy('patient_id');

        $bookablePatients = $familyPatients->map(function (Patient $p) use ($patient, $ownerId, $activeAppointmentsByPatient): array {
            /** @var Appointment|null $activeApt */
            $activeApt = $activeAppointmentsByPatient->get($p->id)?->first();

            return [
                'id' => $p->id,
                'name' => $p->name.($p->id === $patient->id ? ' (Self)' : ($p->id === $ownerId ? ' (Account Holder)' : '')),
                'has_prior_appointments' => $p->appointments_count > 0,
                'active_appointment' => $activeApt ? [
                    'id' => $activeApt->id,
                    'date' => $activeApt->appointment_date?->format('D, d M Y'),
                    'session' => Appointment::sessionLabelForSlot($activeApt->slot),
                    'token' => $activeApt->appointment_number,
                ] : null,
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
            'noticeEnabled' => (bool) $settings->notice_enabled,
            'noticeText' => $settings->notice_text,
        ]);
    }

    /**
     * Store patient booking.
     */
    public function store(StorePatientAppointmentRequest $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $selectedPatientId = (int) $validated['patient_id'];

        $appointment = DB::transaction(function () use ($validated, $selectedPatientId): Appointment {
            $slot = Appointment::slotForSession($validated['appointment_session']);
            $selectedToken = (int) $validated['appointment_number'];
            $settings = BookingSetting::current();
            $capacity = $settings->capacityForSession($validated['appointment_session']);
            $appointmentDate = CarbonImmutable::parse((string) $validated['appointment_date']);

            if ($settings->isBookingCutoffPassed($appointmentDate, $validated['appointment_session'])) {
                throw ValidationException::withMessages([
                    'appointment_session' => 'Booking for this session has closed (closes 15 minutes before session end).',
                ]);
            }

            if ($selectedToken > $capacity) {
                throw ValidationException::withMessages([
                    'appointment_number' => 'Selected token is no longer available. Please choose another token.',
                ]);
            }

            $slotAppointments = Appointment::query()
                ->select('appointment_order', 'patient_id')
                ->whereDate('appointment_date', $validated['appointment_date'])
                ->where('slot', $slot)
                ->lockForUpdate()
                ->get();

            $bookedWithinCapacity = $slotAppointments
                ->pluck('appointment_order')
                ->map(fn (mixed $order): int => (int) $order)
                ->filter(fn (int $order): bool => $order >= 1 && $order <= $capacity)
                ->unique()
                ->count();

            if ($capacity < 1 || $bookedWithinCapacity >= $capacity) {
                throw ValidationException::withMessages([
                    'appointment_session' => 'Selected slot is already full.',
                ]);
            }

            $existingUpcoming = Appointment::query()
                ->where('patient_id', $selectedPatientId)
                ->whereDate('appointment_date', '>=', today()->toDateString())
                ->whereRaw("LOWER(COALESCE(status, '')) != ?", ['complete'])
                ->lockForUpdate()
                ->first();

            if ($existingUpcoming !== null) {
                $existingDate = $existingUpcoming->appointment_date?->format('d M Y') ?? 'an upcoming date';
                $existingSession = Appointment::sessionLabelForSlot($existingUpcoming->slot);
                throw ValidationException::withMessages([
                    'appointment_number' => "This patient already has an active appointment on {$existingDate} ({$existingSession}, Token #{$existingUpcoming->appointment_number}). Please edit or cancel it before booking a new one.",
                ]);
            }

            if ($slotAppointments->contains('patient_id', $selectedPatientId)) {
                throw ValidationException::withMessages([
                    'appointment_number' => 'This patient already has an appointment booked for this session.',
                ]);
            }

            if ($slotAppointments->contains('appointment_order', $selectedToken)) {
                throw ValidationException::withMessages([
                    'appointment_number' => 'Selected token is no longer available. Please choose another token.',
                ]);
            }

            $hasPriorAppointment = Appointment::query()
                ->where('patient_id', $selectedPatientId)
                ->exists();
            $appointmentType = ! empty($validated['appointment_type'])
                ? Str::of($validated['appointment_type'])->replace('_', ' ')->title()->toString()
                : ($hasPriorAppointment ? 'Follow Up' : 'New');

            return Appointment::query()->create([
                'patient_id' => $selectedPatientId,
                'appointment_date' => $validated['appointment_date'],
                'appointment_number' => (string) $selectedToken,
                'appointment_order' => $selectedToken,
                'slot' => $slot,
                'appointment_type' => $appointmentType,
                'purpose_of_appointment' => $validated['reason_for_visit'] ?? null,
                'status' => 'pending',
            ]);
        });

        $sessionLabel = Appointment::sessionLabelForSlot($appointment->slot);

        broadcast(new QueueUpdated($sessionLabel))->toOthers();

        $toast = [
            'type' => 'success',
            'message' => "Appointment booked for {$appointment->appointment_date->format('d M Y')} ({$sessionLabel}) with token {$appointment->appointment_number}.",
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
        $oldSessionLabel = Appointment::sessionLabelForSlot($appointment->slot);

        $updated = DB::transaction(function () use ($appointment, $validated): Appointment {
            $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $settings = BookingSetting::current();
            $newSlot = Appointment::slotForSession($validated['appointment_session']);
            $selectedToken = (int) $validated['appointment_number'];
            $capacity = $settings->capacityForSession($validated['appointment_session']);

            if (
                Str::lower((string) $locked->status) === 'complete'
                || $locked->appointment_date === null
                || $settings->hasSessionStarted($locked->appointment_date, (string) $locked->slot)
            ) {
                throw ValidationException::withMessages([
                    'appointment' => 'This appointment cannot be edited because the clinic session has already started.',
                ]);
            }

            $otherAppointmentsInSlot = Appointment::query()
                ->select('appointment_order', 'patient_id')
                ->whereDate('appointment_date', $validated['appointment_date'])
                ->where('slot', $newSlot)
                ->where('id', '!=', $locked->id)
                ->lockForUpdate()
                ->get();

            $bookedWithinCapacity = $otherAppointmentsInSlot
                ->pluck('appointment_order')
                ->map(fn (mixed $order): int => (int) $order)
                ->filter(fn (int $order): bool => $order >= 1 && $order <= $capacity)
                ->unique()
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

            if ($selectedToken > $capacity || $otherAppointmentsInSlot->contains('appointment_order', $selectedToken)) {
                throw ValidationException::withMessages([
                    'appointment_number' => 'Selected token is no longer available. Please choose another token.',
                ]);
            }

            $updateData = [
                'appointment_date' => $validated['appointment_date'],
                'appointment_number' => (string) $selectedToken,
                'appointment_order' => $selectedToken,
                'slot' => $newSlot,
                'purpose_of_appointment' => $validated['reason_for_visit'] ?? null,
            ];

            if (! empty($validated['appointment_type'])) {
                $updateData['appointment_type'] = Str::of($validated['appointment_type'])->replace('_', ' ')->title()->toString();
            }

            $locked->update($updateData);

            return $locked->fresh();
        });

        $newSessionLabel = Appointment::sessionLabelForSlot($updated->slot);

        broadcast(new QueueUpdated($newSessionLabel))->toOthers();
        if ($oldSessionLabel !== $newSessionLabel) {
            broadcast(new QueueUpdated($oldSessionLabel))->toOthers();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Appointment updated to {$updated->appointment_date->format('d M Y')} ({$newSessionLabel}) with token {$updated->appointment_number}.",
        ]);

        return back();
    }

    /**
     * Cancel/delete an upcoming patient appointment before its clinic session starts.
     */
    public function destroy(Request $request, Appointment $appointment): RedirectResponse
    {
        $patient = $request->user('patient');
        $allowedPatientIds = $this->visiblePatientIds($patient);

        abort_unless(in_array($appointment->patient_id, $allowedPatientIds, true), 403);

        if (Str::lower((string) $appointment->status) === 'complete') {
            return back()->withErrors([
                'appointment' => 'Completed appointments cannot be cancelled.',
            ]);
        }

        $settings = BookingSetting::current();

        if (
            $appointment->appointment_date === null
            || $settings->hasSessionStarted($appointment->appointment_date, (string) $appointment->slot)
        ) {
            return back()->withErrors([
                'appointment' => 'This appointment cannot be cancelled because the clinic session has already started.',
            ]);
        }

        $sessionLabel = Appointment::sessionLabelForSlot($appointment->slot);
        $tokenNumber = $appointment->appointment_number;
        $dateLabel = $appointment->appointment_date->format('d M Y');

        $appointment->delete();

        broadcast(new QueueUpdated($sessionLabel))->toOthers();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Appointment (Token {$tokenNumber} on {$dateLabel}) cancelled successfully.",
        ]);

        if ($request->boolean('rebook')) {
            return to_route('patient.appointments.create');
        }

        return back();
    }

    /**
     * Resolve the patient IDs visible to the authenticated patient account.
     *
     * @return array<int, int>
     */
    private function visiblePatientIds(Patient $patient): array
    {
        if ($patient->parent_id !== null) {
            return [$patient->id];
        }

        return $patient->newQuery()
            ->where('id', $patient->id)
            ->orWhere('parent_id', $patient->id)
            ->pluck('id')
            ->all();
    }

    /**
     * Build date options with remaining capacity.
     *
     * @return array<int, array<string, mixed>>
     */
    private function dateOptions(BookingSetting $settings): array
    {
        $startDate = today();
        $daysToShow = max((int) $settings->booking_open_days, 1);
        $lastDate = $startDate->copy()->addDays($daysToShow - 1);

        $bookedSlots = Appointment::query()
            ->select(['appointment_date', 'slot', 'appointment_order'])
            ->whereBetween('appointment_date', [$startDate->toDateString(), $lastDate->toDateString()])
            ->get()
            ->groupBy(
                fn (Appointment $appointment): string => "{$appointment->appointment_date->toDateString()}-".Str::lower(Appointment::sessionLabelForSlot($appointment->slot))
            );

        return collect(range(0, $daysToShow - 1))
            ->map(function (int $offset) use ($bookedSlots, $settings, $startDate): array {
                $date = CarbonImmutable::instance($startDate->copy()->addDays($offset));

                $sessions = collect(['morning' => 'Morning', 'evening' => 'Evening'])
                    ->map(function (string $label, string $value) use ($bookedSlots, $date, $settings): array {
                        $key = "{$date->toDateString()}-{$value}";
                        $capacity = $settings->capacityForSession($value);
                        $closed = ! $settings->booking_enabled
                            || $settings->isClosedOn($date, $value)
                            || $settings->isBookingCutoffPassed($date, $value);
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
