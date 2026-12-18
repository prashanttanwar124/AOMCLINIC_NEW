<?php

namespace App\Http\Controllers\Admin;

use App\Events\QueueUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAdminAppointmentRequest;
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

class AppointmentBookingController extends Controller
{
    /**
     * Show admin booking form.
     */
    public function create(Request $request): Response
    {
        $settings = BookingSetting::current();

        return Inertia::render('admin/BookAppointment', [
            'appointmentTypes' => [
                ['label' => 'New consultation', 'value' => 'new'],
                ['label' => 'Follow up', 'value' => 'follow_up'],
            ],
            'today' => BookingSetting::clinicToday()->toDateString(),
            'currentSession' => Str::lower($settings->activeSessionForTime()),
            'dateOptions' => $this->dateOptions($settings),
        ]);
    }

    /**
     * Store admin booking.
     */
    public function store(StoreAdminAppointmentRequest $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $appointmentDate = CarbonImmutable::createFromFormat('Y-m-d', (string) $validated['appointment_date'], BookingSetting::CLINIC_TIMEZONE)->startOfDay();
        $appointmentDateString = $appointmentDate->toDateString();
        $slot = Appointment::slotForSession($validated['appointment_session']);

        $appointment = Cache::lock("appointment-slot:{$appointmentDateString}:{$slot}", 10)->block(
            5,
            fn (): Appointment => DB::transaction(function () use ($validated, $appointmentDateString, $slot): Appointment {
                $selectedToken = (int) $validated['appointment_number'];
                $patientId = (int) $validated['patient_id'];

                Patient::query()->whereKey($patientId)->lockForUpdate()->firstOrFail();

                $existingUpcoming = Appointment::activeUpcomingForPatient($patientId, lockForUpdate: true);

                if ($existingUpcoming !== null) {
                    throw ValidationException::withMessages([
                        'appointment_number' => $existingUpcoming->activeBookingConflictMessage('complete or cancel it'),
                    ]);
                }

                $slotAppointments = Appointment::query()
                    ->select('appointment_order', 'patient_id')
                    ->onDate($appointmentDateString)
                    ->where('slot', $slot)
                    ->lockForUpdate()
                    ->get();

                if ($slotAppointments->contains('patient_id', $patientId)) {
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
                    ->where('patient_id', $patientId)
                    ->exists();
                $appointmentType = ! empty($validated['appointment_type'])
                    ? Str::of($validated['appointment_type'])->replace('_', ' ')->title()->toString()
                    : ($hasPriorAppointment ? 'Follow Up' : 'New');

                try {
                    return Appointment::query()->create([
                        'patient_id' => $patientId,
                        'appointment_date' => $appointmentDateString,
                        'appointment_number' => (string) $selectedToken,
                        'appointment_order' => $selectedToken,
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

        $toast = [
            'type' => 'success',
            'message' => "Appointment booked for {$appointment->appointment_date->format('d M Y')} ({$sessionLabel}) with token {$appointment->appointment_number}.",
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'toast' => $toast,
                'redirect' => route('booking'),
            ]);
        }

        Inertia::flash('toast', $toast);

        return to_route('booking');
    }

    /**
     * Build date options with remaining capacity for admin.
     *
     * @return array<int, array<string, mixed>>
     */
    private function dateOptions(BookingSetting $settings): array
    {
        $startDate = BookingSetting::clinicToday();
        $daysToShow = max((int) $settings->booking_open_days, 1);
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
                        $closed = $settings->isClosedOn($date, $value);
                        $bookedTokens = $bookedSlots->get($key, collect())
                            ->pluck('appointment_order')
                            ->map(fn (mixed $sequence): int => (int) $sequence)
                            ->filter(fn (int $sequence): bool => $sequence > 0)
                            ->values()
                            ->all();

                        $maxBooked = $bookedTokens !== [] ? max($bookedTokens) : 0;
                        $upperBound = max($capacity, $maxBooked);

                        $availableTokens = $upperBound >= 1
                            ? collect(range(1, $upperBound))
                                ->reject(fn (int $token): bool => in_array($token, $bookedTokens, true))
                                ->values()
                                ->all()
                            : [];

                        if ($availableTokens === []) {
                            $availableTokens[] = $maxBooked + 1;
                        }

                        $remaining = count($availableTokens);

                        return [
                            'availableTokens' => $availableTokens,
                            'closed' => $closed,
                            'disabled' => $closed,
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
