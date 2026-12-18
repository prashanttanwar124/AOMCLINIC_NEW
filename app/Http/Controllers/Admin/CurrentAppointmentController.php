<?php

namespace App\Http\Controllers\Admin;

use App\Events\QueueUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Appointments\UpdateAppointmentHoldRequest;
use App\Http\Requests\Admin\Appointments\UpdateAppointmentRequest;
use App\Models\Appointment;
use App\Models\AppointmentVital;
use App\Models\BookingSetting;
use App\Models\MedicineBooking;
use App\Models\MedicineStock;
use App\Models\MissedAppointment;
use App\Models\Patient;
use App\Services\AppointmentDetailsService;
use App\Services\BalancePaymentService;
use App\Services\MedicineBookingService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class CurrentAppointmentController extends Controller
{
    public function __construct(
        private readonly MedicineBookingService $medicineBookingService,
        private readonly BalancePaymentService $balancePaymentService,
        private readonly AppointmentDetailsService $appointmentDetailsService,
    ) {}

    /**
     * Show the active appointments for the admin booking desk.
     *
     * Defaults to today, but the admin can inspect any date that has
     * appointments by passing a `date` query parameter.
     */
    public function index(Request $request): Response
    {
        $today = BookingSetting::clinicToday();
        $selectedDate = $this->resolveSelectedDate($request->query('date'), $today);
        $initialTab = $request->query('tab') === 'medicines' ? 'medicines' : null;

        $appointments = Appointment::query()
            ->with([
                'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,marital_status,city,address,no_show_flagged,booking_blocked',
                'patient.parent:id,phone,country_calling_code,city,address',
            ])
            ->withCount('rubricCharts')
            ->onDate($selectedDate)
            ->orderByRaw(
                "CASE slot
                    WHEN '".Appointment::SLOT_MORNING."' THEN 0
                    WHEN '".Appointment::SLOT_EVENING."' THEN 1
                    ELSE 2
                END",
            )
            ->orderBy('appointment_order')
            ->get();

        $currentAppointmentIds = $this->currentAppointmentIds($appointments);

        $patientIds = $appointments->pluck('patient_id')->filter()->unique()->values()->all();

        $balanceTotals = $this->balancePaymentService->patientBalanceTotals($patientIds);
        $priorStatsByPatient = $this->appointmentDetailsService->priorVisitStatsByPatient($patientIds);

        $missedCounts = $patientIds !== []
            ? MissedAppointment::query()
                ->selectRaw('patient_id, COUNT(*) as aggregate')
                ->whereIn('patient_id', $patientIds)
                ->groupBy('patient_id')
                ->pluck('aggregate', 'patient_id')
                ->map(fn ($count): int => (int) $count)
                ->all()
            : [];

        $appointmentPayload = $appointments
            ->map(function (Appointment $appointment) use ($currentAppointmentIds, $balanceTotals, $missedCounts, $priorStatsByPatient): array {
                $patientBalance = $appointment->patient_id !== null
                    ? ($balanceTotals[(int) $appointment->patient_id] ?? null)
                    : null;
                $missedCount = $appointment->patient_id !== null
                    ? ($missedCounts[(int) $appointment->patient_id] ?? 0)
                    : 0;
                $priorStats = $appointment->patient_id !== null
                    ? ($priorStatsByPatient[(int) $appointment->patient_id] ?? null)
                    : null;

                return $this->transformAppointment($appointment, $currentAppointmentIds, $patientBalance, $missedCount, $priorStats);
            })
            ->values();

        $pendingMedicinePatientIds = MedicineBooking::query()
            ->where('status', MedicineBooking::STATUS_PENDING)
            ->pluck('patient_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->values();

        $pendingMedicineBookingsCount = $pendingMedicinePatientIds->count();

        $medicineBookingsProp = $initialTab === 'medicines'
            ? $this->medicineBookingService->pendingDeskBookings()
            : Inertia::defer(fn (): array => $this->medicineBookingService->pendingDeskBookings());

        return Inertia::render('admin/Booking', [
            'appointmentDate' => $selectedDate->toDateString(),
            'today' => $today->toDateString(),
            'currentSession' => BookingSetting::current()->activeSessionForTime(),
            'initialTab' => $initialTab,
            'appointments' => $appointmentPayload,
            'currentAppointmentIds' => $currentAppointmentIds,
            'summary' => $this->summary($appointmentPayload),
            'pendingMedicineBookingsCount' => $pendingMedicineBookingsCount,
            'pendingMedicineBookingPatientIds' => $pendingMedicinePatientIds->unique()->values()->all(),
            'medicineBookings' => $medicineBookingsProp,
        ]);
    }

    /**
     * Move an appointment (and any active same-session family/dependent appointments)
     * to or from the hold column.
     */
    public function toggleHold(UpdateAppointmentHoldRequest $request, Appointment $appointment): RedirectResponse|JsonResponse
    {
        $onHold = $request->validated('on_hold');

        $affectedAppointments = DB::transaction(function () use ($appointment, $onHold): Collection {
            $appointment->loadMissing('patient');

            $familyPatientIds = [];
            if ($appointment->patient !== null) {
                $accountHolderId = $appointment->patient->parent_id ?? $appointment->patient->id;
                $familyPatientIds = Patient::query()
                    ->where('id', $accountHolderId)
                    ->orWhere('parent_id', $accountHolderId)
                    ->pluck('id')
                    ->all();
            } elseif ($appointment->patient_id !== null) {
                $familyPatientIds = [$appointment->patient_id];
            }

            $targetAppointments = Appointment::query()
                ->onDate($appointment->appointment_date)
                ->where('slot', $appointment->slot)
                ->where(function ($query) use ($appointment, $familyPatientIds): void {
                    $query->whereKey($appointment->id);
                    if (! empty($familyPatientIds)) {
                        $query->orWhereIn('patient_id', $familyPatientIds);
                    }
                })
                ->notCompleted()
                ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$appointment->id])
                ->orderBy('appointment_order')
                ->lockForUpdate()
                ->get();

            $updated = collect();

            if ($onHold) {
                $nextHoldOrder = (int) Appointment::query()
                    ->onDate($appointment->appointment_date)
                    ->where('slot', $appointment->slot)
                    ->where('on_hold', true)
                    ->max('hold_order');

                foreach ($targetAppointments as $target) {
                    if ($target->on_hold && $target->id !== $appointment->id) {
                        continue;
                    }

                    $nextHoldOrder++;
                    $target->update([
                        'on_hold' => true,
                        'hold_order' => $nextHoldOrder,
                    ]);
                    $updated->push($target);
                }
            } else {
                foreach ($targetAppointments as $target) {
                    if (! $target->on_hold && $target->id !== $appointment->id) {
                        continue;
                    }

                    $target->update([
                        'on_hold' => false,
                        'hold_order' => null,
                    ]);
                    $updated->push($target);
                }
            }

            return $updated;
        });

        $otherAffected = $affectedAppointments
            ->reject(fn (Appointment $item): bool => $item->id === $appointment->id)
            ->values();

        if ($otherAffected->isEmpty()) {
            $message = $onHold
                ? "Appointment {$appointment->appointment_number} moved to hold."
                : "Appointment {$appointment->appointment_number} returned to queue.";
        } else {
            $otherTokens = $otherAffected
                ->map(fn (Appointment $item): string => '#'.$item->appointment_number)
                ->implode(', ');
            $memberWord = $otherAffected->count() === 1 ? 'family member' : 'family members';
            $message = $onHold
                ? "Appointment {$appointment->appointment_number} and {$otherAffected->count()} {$memberWord} ({$otherTokens}) moved to hold."
                : "Appointment {$appointment->appointment_number} and {$otherAffected->count()} {$memberWord} ({$otherTokens}) returned to queue.";
        }

        $toast = [
            'type' => 'success',
            'message' => $message,
        ];

        $sessionLabel = Appointment::sessionLabelForSlot($appointment->slot);
        $isToday = $appointment->appointment_date?->toDateString() === BookingSetting::clinicToday()->toDateString();
        broadcast(new QueueUpdated($sessionLabel, affectsPublicQueue: $isToday, affectsBooking: false))->toOthers();

        if ($request->expectsJson()) {
            return response()->json([
                'toast' => $toast,
                'affectedIds' => $affectedAppointments->pluck('id')->all(),
            ]);
        }

        Inertia::flash('toast', $toast);

        return to_route('booking', [
            'date' => $appointment->appointment_date?->toDateString(),
        ]);
    }

    /**
     * Save the editable clinical form, optionally marking the case complete.
     *
     * Completing a case clears any hold and drops it out of the live queue.
     */
    public function update(UpdateAppointmentRequest $request, Appointment $appointment): RedirectResponse|JsonResponse
    {
        $data = $request->safe()->except('complete');
        $complete = $request->boolean('complete');

        $vitalsFields = ['temperature', 'weight', 'blood_pressure', 'pulse_rate', 'spo2', 'medical_history', 'medical_history_other', 'notes'];
        $vitalsData = array_intersect_key($data, array_flip($vitalsFields));
        $appointmentData = array_diff_key($data, array_flip($vitalsFields));

        $lockedAppointment = DB::transaction(function () use ($appointment, $appointmentData, $vitalsData, $complete): Appointment {
            /** @var Appointment $lockedAppointment */
            $lockedAppointment = Appointment::query()
                ->with('vital')
                ->lockForUpdate()
                ->findOrFail($appointment->id);

            if (array_key_exists('follow_up_day', $appointmentData)) {
                $nextFollowUpDay = filled($appointmentData['follow_up_day'])
                    ? (string) $appointmentData['follow_up_day']
                    : null;

                if ($lockedAppointment->follow_up_day?->toDateString() !== $nextFollowUpDay) {
                    $appointmentData['follow_up_message_sent'] = false;
                }
            }

            if (array_key_exists('days_prescription', $appointmentData)) {
                $appointmentData['days_prescription'] = (int) ($appointmentData['days_prescription'] ?? 0);
            }

            if ($complete) {
                $appointmentData['status'] = 'complete';
                $appointmentData['on_hold'] = false;
                $appointmentData['hold_order'] = null;
            }

            if ((bool) $lockedAppointment->medicine_status === true && array_key_exists('medicines', $appointmentData)) {
                $appointmentData['medicines'] = $this->reconcileDispensedMedicineStock(
                    $lockedAppointment->medicines ?? [],
                    is_array($appointmentData['medicines']) ? $appointmentData['medicines'] : [],
                );
            }

            if (array_key_exists('amount', $appointmentData) && $appointmentData['amount'] !== null && $appointmentData['amount'] !== '') {
                $reconciled = $this->balancePaymentService->reconcileEditedAmount(
                    $lockedAppointment,
                    (float) $appointmentData['amount'],
                );

                if ($reconciled !== null) {
                    $appointmentData['paid_amount'] = $reconciled['paid_amount'];
                    $appointmentData['payment_status'] = $reconciled['payment_status'];
                    $appointmentData['payment_type'] = $reconciled['payment_type'];
                    $appointmentData['payment_settled_at'] = $reconciled['payment_settled_at'];
                }
            }

            $lockedAppointment->update($appointmentData);

            $vitalPayload = $this->buildPartialVitalPayload($vitalsData, $lockedAppointment->vital);
            if ($vitalPayload !== []) {
                $lockedAppointment->vital()->updateOrCreate([], $vitalPayload);
            }

            return $lockedAppointment;
        });

        $sessionLabel = Appointment::sessionLabelForSlot($lockedAppointment->slot);
        $isToday = $lockedAppointment->appointment_date?->toDateString() === BookingSetting::clinicToday()->toDateString();
        $affectsPublicQueue = $complete && $isToday;
        broadcast(new QueueUpdated($sessionLabel, affectsPublicQueue: $affectsPublicQueue, affectsBooking: false))->toOthers();

        $toast = [
            'type' => 'success',
            'message' => $complete
                ? "Appointment {$lockedAppointment->appointment_number} marked complete and removed from the queue."
                : "Appointment {$lockedAppointment->appointment_number} details saved.",
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'toast' => $toast,
                'redirect' => null,
            ]);
        }

        Inertia::flash('toast', $toast);

        return to_route('booking', [
            'date' => $lockedAppointment->appointment_date?->toDateString(),
        ]);
    }

    /**
     * Resolve the running appointment per session (first eligible card).
     *
     * @param  Collection<int, Appointment>  $appointments
     * @return array<string, int|null>
     */
    private function currentAppointmentIds(Collection $appointments): array
    {
        return collect(['Morning', 'Evening'])
            ->mapWithKeys(function (string $session) use ($appointments): array {
                $id = $appointments
                    ->filter(fn (Appointment $appointment): bool => Appointment::sessionLabelForSlot($appointment->slot) === $session)
                    ->first(fn (Appointment $appointment): bool => ! $appointment->on_hold && Str::lower((string) $appointment->status) !== 'complete')
                    ?->id;

                return [$session => $id];
            })
            ->all();
    }

    /**
     * Build a lightweight queue card payload for the booking desk.
     * Full clinical details, vitals, and past-visit history are lazy-loaded when opening a case.
     *
     * @param  array<string, int|null>  $currentAppointmentIds
     * @param  array{total_due: float, due_count: int}|null  $patientBalance
     * @return array<string, mixed>
     */
    private function transformAppointment(
        Appointment $appointment,
        array $currentAppointmentIds,
        ?array $patientBalance = null,
        int $missedAppointmentsCount = 0,
        ?object $priorStats = null,
    ): array {
        $patient = $appointment->patient;
        $age = $patient?->date_of_birth?->age;
        $phone = $patient?->effectivePhone();
        $session = Appointment::sessionLabelForSlot($appointment->slot);
        $queueStatus = match (true) {
            $appointment->isCompleted() => 'complete',
            (bool) $appointment->on_hold => 'on_hold',
            $appointment->id === ($currentAppointmentIds[$session] ?? null) => 'running',
            default => 'pending',
        };

        $isNewPatient = $this->appointmentDetailsService->isFirstTimeVisitFromStats($appointment, $priorStats);
        $appointmentType = $this->appointmentDetailsService->displayAppointmentTypeFromStats($appointment, $priorStats);

        return [
            'id' => $appointment->id,
            'rubricChartsCount' => (int) ($appointment->rubric_charts_count ?? 0),
            'appointmentDate' => $appointment->appointment_date?->toDateString(),
            'appointmentNumber' => $appointment->appointment_number,
            'appointmentSequence' => (int) $appointment->appointment_order,
            'appointmentType' => $appointmentType,
            'isNewPatient' => $isNewPatient,
            'amount' => $appointment->amount,
            'paidAmount' => $appointment->collectedAmount(),
            'balanceDue' => $appointment->balanceDue(),
            'paymentType' => $appointment->payment_type,
            'paymentStatus' => $appointment->effectivePaymentStatus(),
            'patientBalanceDue' => $patientBalance['total_due'] ?? 0.0,
            'patientBalanceCount' => $patientBalance['due_count'] ?? 0,
            'patientName' => $patient?->name ?? 'Walk-in patient',
            'patientNumber' => null,
            'patientId' => $patient?->id,
            'noShowFlagged' => (bool) ($patient?->no_show_flagged ?? false),
            'bookingBlocked' => (bool) ($patient?->booking_blocked ?? false),
            'missedAppointmentsCount' => $missedAppointmentsCount,
            'familyGroupId' => $patient ? ($patient->parent_id ?? $patient->id) : null,
            'gender' => $patient?->gender ? str($patient->gender)->headline()->toString() : null,
            'maritalStatus' => Patient::formatMaritalStatus($patient?->marital_status),
            'age' => $age,
            'dateOfBirth' => $patient?->date_of_birth?->toDateString(),
            'phone' => $phone,
            'email' => $patient?->email,
            'city' => $patient?->effectiveCity(),
            'address' => $patient?->effectiveAddress(),
            'session' => $session,
            'onHold' => (bool) $appointment->on_hold,
            'holdOrder' => $appointment->hold_order,
            'queueStatus' => $queueStatus,
            'status' => $appointment->status,
            'reasonForVisit' => $appointment->purpose_of_appointment,
        ];
    }

    /**
     * Build summary counters for the admin header cards.
     *
     * @param  Collection<int, array<string, mixed>>  $appointments
     * @return array<string, int>
     */
    private function summary(Collection $appointments): array
    {
        return [
            'total' => $appointments->count(),
            'running' => $appointments->where('queueStatus', 'running')->count(),
            'pending' => $appointments->where('queueStatus', 'pending')->count(),
            'onHold' => $appointments->where('queueStatus', 'on_hold')->count(),
            'complete' => $appointments->where('queueStatus', 'complete')->count(),
        ];
    }

    private function formatDate(?CarbonInterface $date): ?string
    {
        return $date?->format('d M Y');
    }

    /**
     * Safely parse an optional Y-m-d date query parameter in IST, falling back to today.
     */
    private function resolveSelectedDate(mixed $requestedDate, CarbonImmutable $fallback): CarbonImmutable
    {
        if (! is_string($requestedDate)) {
            return $fallback;
        }

        $trimmed = trim($requestedDate);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            return $fallback;
        }

        try {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $trimmed, BookingSetting::CLINIC_TIMEZONE);

            if ($parsed !== false && $parsed->toDateString() === $trimmed) {
                return $parsed;
            }
        } catch (\Throwable) {
            return $fallback;
        }

        return $fallback;
    }

    /**
     * Build a partial vitals payload containing only keys actually submitted in the request.
     *
     * @param  array<string, mixed>  $vitalsData
     * @return array<string, mixed>
     */
    private function buildPartialVitalPayload(array $vitalsData, ?AppointmentVital $existingVital): array
    {
        $payload = [];

        foreach (['temperature', 'weight', 'blood_pressure', 'pulse_rate', 'spo2', 'notes'] as $field) {
            if (array_key_exists($field, $vitalsData)) {
                $payload[$field] = $vitalsData[$field];
            }
        }

        if (array_key_exists('medical_history', $vitalsData)) {
            $medicalHistory = array_values(array_unique((array) ($vitalsData['medical_history'] ?? [])));
            $payload['medical_history'] = $medicalHistory !== [] ? $medicalHistory : null;

            if (! in_array('Others', $medicalHistory, true)) {
                $payload['medical_history_other'] = null;
            } elseif (array_key_exists('medical_history_other', $vitalsData)) {
                $payload['medical_history_other'] = filled($vitalsData['medical_history_other'])
                    ? trim((string) $vitalsData['medical_history_other'])
                    : null;
            }
        } elseif (array_key_exists('medical_history_other', $vitalsData)) {
            $existingHistory = is_array($existingVital?->medical_history) ? $existingVital->medical_history : [];
            $payload['medical_history_other'] = in_array('Others', $existingHistory, true) && filled($vitalsData['medical_history_other'])
                ? trim((string) $vitalsData['medical_history_other'])
                : null;
        }

        return $payload;
    }

    /**
     * Reconcile MedicineStock inventory deltas when editing medicines on an already-dispensed appointment.
     *
     * @param  array<int, mixed>  $existingMedicines
     * @param  array<int, array<string, mixed>>  $incomingMedicines
     * @return array<int, array<string, mixed>>
     */
    private function reconcileDispensedMedicineStock(array $existingMedicines, array $incomingMedicines): array
    {
        $existingQuantities = [];

        foreach ($existingMedicines as $med) {
            if (! is_array($med) || ! isset($med['id'])) {
                continue;
            }

            $key = $this->extractInventoryKey((string) $med['id']);
            if ($key !== null) {
                $existingQuantities[$key] = ($existingQuantities[$key] ?? 0) + (int) ($med['quantity'] ?? 0);
            }
        }

        $newQuantities = [];
        $normalizedIncoming = [];

        foreach ($incomingMedicines as $med) {
            $key = $this->extractInventoryKey((string) ($med['id'] ?? ''));

            if ($key !== null) {
                if (array_key_exists('quantity', $med) && $med['quantity'] !== null) {
                    $qty = max(0, (int) $med['quantity']);
                } elseif (isset($existingQuantities[$key]) && ! isset($newQuantities[$key])) {
                    $qty = max(1, $existingQuantities[$key]);
                } else {
                    $qty = 1;
                }

                $newQuantities[$key] = ($newQuantities[$key] ?? 0) + $qty;
                $med['id'] = $key;
                $med['quantity'] = $qty;
            }

            $normalizedIncoming[] = $med;
        }

        $allKeys = array_values(array_unique(array_merge(array_keys($existingQuantities), array_keys($newQuantities))));
        sort($allKeys);

        foreach ($allKeys as $key) {
            $oldQty = $existingQuantities[$key] ?? 0;
            $newQty = $newQuantities[$key] ?? 0;
            $diff = $newQty - $oldQty;

            if ($diff === 0) {
                continue;
            }

            [$medicineId, $categoryId, $sizeId] = array_map('intval', explode(' | ', $key));

            $stock = MedicineStock::query()
                ->with('medicine')
                ->where('medicine_id', $medicineId)
                ->where('category_id', $categoryId)
                ->where('size_id', $sizeId)
                ->lockForUpdate()
                ->first();

            if (! $stock) {
                continue;
            }

            $stock->update([
                'quantity' => $stock->quantity - $diff,
            ]);
        }

        return $normalizedIncoming;
    }

    /**
     * Normalize an inventory stock key of the form "medicineId | categoryId | sizeId".
     */
    private function extractInventoryKey(string $id): ?string
    {
        $parts = array_map('trim', explode('|', $id));

        if (
            count($parts) === 3
            && ctype_digit($parts[0])
            && ctype_digit($parts[1])
            && ctype_digit($parts[2])
        ) {
            return "{$parts[0]} | {$parts[1]} | {$parts[2]}";
        }

        return null;
    }
}
