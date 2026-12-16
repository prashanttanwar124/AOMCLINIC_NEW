<?php

namespace App\Http\Controllers\Patient;

use App\Events\MedicineBookingUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\MedicineBookings\StorePatientMedicineBookingRequest;
use App\Models\BookingSetting;
use App\Models\MedicineBooking;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PatientMedicineBookingController extends Controller
{
    /**
     * Show the dedicated Book Medicine page.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        if ($request->query('tab') === 'bookings') {
            return to_route('patient.medicines.bookings');
        }

        /** @var Patient $patient */
        $patient = $request->user('patient');

        return Inertia::render('patient/MedicineBooking', $this->buildFamilyMedicineContext($patient));
    }

    /**
     * Show the dedicated Booked & Past Medicines page.
     */
    public function bookings(Request $request): Response
    {
        /** @var Patient $patient */
        $patient = $request->user('patient');
        $context = $this->buildFamilyMedicineContext($patient);
        $allowedMemberIds = array_column($context['bookablePatients'], 'id');

        $memberParam = $request->query('member');
        $requestedMemberId = is_numeric($memberParam) ? (int) $memberParam : null;
        $initialMemberId = $requestedMemberId !== null && in_array($requestedMemberId, $allowedMemberIds, true)
            ? $requestedMemberId
            : null;
        $filterParam = (string) $request->query('filter', '');
        $initialFilter = in_array($filterParam, ['active', 'past', 'all'], true) ? $filterParam : null;

        return Inertia::render('patient/MedicineBookings', [
            ...$context,
            'initialMemberId' => $initialMemberId,
            'initialFilter' => $initialFilter,
        ]);
    }

    /**
     * Build shared family medicine context for Book Medicine and My Medicine Bookings pages.
     *
     * @return array<string, mixed>
     */
    private function buildFamilyMedicineContext(Patient $patient): array
    {
        $manageableIds = $patient->manageablePatientIds();

        $familyPatients = Patient::query()
            ->with('parent:id,city,address,phone,country_calling_code')
            ->whereIn('id', $manageableIds)
            ->withCount(['appointments', 'medicineBookings'])
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$patient->id])
            ->orderBy('name')
            ->get();

        $activeByPatient = MedicineBooking::query()
            ->whereIn('patient_id', $manageableIds)
            ->whereIn('status', MedicineBooking::ACTIVE_STATUSES)
            ->orderByDesc('id')
            ->get()
            ->groupBy('patient_id');

        $accountBlocked = $patient->isFamilyBookingBlocked();
        $accountBlockedReason = $accountBlocked
            ? ($patient->familyBookingBlockedReason() ?? Patient::defaultBookingBlockedMessage())
            : null;

        $bookablePatients = $familyPatients->map(function (Patient $member) use ($patient, $activeByPatient, $accountBlocked, $accountBlockedReason): array {
            /** @var MedicineBooking|null $activeBooking */
            $activeBooking = $activeByPatient->get($member->id)?->first();
            $memberBlocked = $accountBlocked || (bool) $member->booking_blocked;

            $defaultAddress = collect([
                $member->effectiveAddress(),
                $member->effectiveCity(),
            ])->filter(fn ($v) => filled($v))->unique()->implode(', ');

            return [
                'id' => $member->id,
                'name' => $member->name.($member->id === $patient->id ? ' (Self)' : ''),
                'shortName' => $member->name,
                'hasPriorHistory' => ($member->appointments_count + $member->medicine_bookings_count) > 0,
                'defaultAddress' => $defaultAddress,
                'activeBooking' => MedicineBooking::activeSummary($activeBooking),
                'bookingBlocked' => $memberBlocked,
                'bookingBlockedReason' => $memberBlocked
                    ? ($member->booking_blocked_reason ?: $accountBlockedReason)
                    : null,
            ];
        })->values()->all();

        $bookings = MedicineBooking::query()
            ->with('patient:id,name')
            ->whereIn('patient_id', $manageableIds)
            ->orderByRaw(
                "CASE status
                    WHEN 'ready' THEN 0
                    WHEN 'dispatched' THEN 1
                    WHEN 'pending' THEN 2
                    WHEN 'completed' THEN 3
                    ELSE 4
                END",
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(function (MedicineBooking $booking) use ($patient): array {
                $showDispensed = in_array($booking->status, [
                    MedicineBooking::STATUS_DISPATCHED,
                    MedicineBooking::STATUS_COMPLETED,
                ], true);

                return [
                    'id' => $booking->id,
                    'patientId' => $booking->patient_id,
                    'patientName' => $booking->patient?->name ?? $patient->name,
                    'fulfillmentType' => $booking->fulfillment_type,
                    'fulfillmentLabel' => $booking->fulfillmentTypeLabel(),
                    'improvementPercentage' => $booking->improvement_percentage,
                    'status' => $booking->status,
                    'statusLabel' => $booking->patientStatusLabel(),
                    'deliveryAddress' => $booking->delivery_address,
                    'requestedDays' => $booking->requested_days,
                    'complaints' => $booking->complaints,
                    'medicines' => $showDispensed ? $booking->parsedMedicines() : [],
                    'daysPrescription' => $showDispensed ? $booking->days_prescription : null,
                    'followUpDate' => $showDispensed ? $booking->follow_up_date?->format('d M Y') : null,
                    'medicationInstructions' => $showDispensed ? $booking->medication_instructions : null,
                    'amount' => $showDispensed && $booking->amount !== null ? (string) $booking->amount : null,
                    'paidAmount' => $showDispensed ? $booking->collectedAmount() : 0.0,
                    'balanceDue' => $showDispensed ? $booking->balanceDue() : 0.0,
                    'paymentStatus' => $booking->payment_status,
                    'paymentType' => $booking->payment_type,
                    'canCancel' => $booking->canPatientCancel(),
                    'createdAtLabel' => $booking->created_at?->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y, g:i A'),
                ];
            })
            ->values()
            ->all();

        $activeBookingsCount = collect($bookings)
            ->filter(fn (array $b): bool => in_array($b['status'], MedicineBooking::ACTIVE_STATUSES, true))
            ->count();

        return [
            'bookablePatients' => $bookablePatients,
            'defaultPatientId' => $patient->id,
            'bookings' => $bookings,
            'activeBookingsCount' => $activeBookingsCount,
            'totalBookingsCount' => count($bookings),
            'familyChannelToken' => MedicineBooking::familyChannelToken((int) $patient->id),
            'accountBookingBlocked' => $accountBlocked,
            'accountBookingBlockedReason' => $accountBlockedReason,
        ];
    }

    /**
     * Store a new medicine booking submitted by the patient for self or dependent.
     */
    public function store(StorePatientMedicineBookingRequest $request): RedirectResponse|JsonResponse
    {
        /** @var Patient $authPatient */
        $authPatient = $request->user('patient');
        $validated = $request->validated();

        $booking = DB::transaction(function () use ($validated, $authPatient): MedicineBooking {
            $selectedPatientId = (int) $validated['patient_id'];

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

            $existing = MedicineBooking::activeForPatient($selectedPatientId, lockForUpdate: true);

            if ($existing !== null) {
                throw ValidationException::withMessages([
                    'patient_id' => "This member already has an active medicine booking ({$existing->patientStatusLabel()}).",
                ]);
            }

            return MedicineBooking::query()->create([
                'patient_id' => $selectedPatientId,
                'booked_by_patient_id' => $authPatient->id,
                'fulfillment_type' => $validated['fulfillment_type'],
                'improvement_percentage' => $validated['improvement_percentage'],
                'status' => MedicineBooking::STATUS_PENDING,
                'delivery_address' => $validated['fulfillment_type'] === MedicineBooking::FULFILLMENT_COURIER
                    ? $validated['delivery_address']
                    : null,
                'requested_days' => $validated['requested_days'],
                'complaints' => $validated['complaints'],
                'medicines' => [],
                'payment_status' => 'unpaid',
            ]);
        });

        $booking->load('patient:id,name,parent_id');

        broadcast(new MedicineBookingUpdated($booking, 'created'));

        $patientName = $booking->patient?->name ?? $authPatient->name;
        $toast = [
            'type' => 'success',
            'message' => "Medicine booking submitted for {$patientName} ({$booking->fulfillmentTypeLabel()}). The doctor will review and prescribe your medicines shortly.",
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'toast' => $toast,
                'bookingId' => $booking->id,
            ]);
        }

        Inertia::flash('toast', $toast);

        return to_route('patient.medicines.bookings');
    }

    /**
     * Cancel a pending medicine booking belonging to the authenticated patient's family.
     */
    public function destroy(Request $request, MedicineBooking $medicineBooking): RedirectResponse|JsonResponse
    {
        /** @var Patient $patient */
        $patient = $request->user('patient');

        if (! in_array((int) $medicineBooking->patient_id, $patient->manageablePatientIds(), true)) {
            abort(403, 'You are not authorized to cancel this medicine booking.');
        }

        $cancelledBooking = DB::transaction(function () use ($medicineBooking): ?MedicineBooking {
            /** @var MedicineBooking $locked */
            $locked = MedicineBooking::query()
                ->lockForUpdate()
                ->findOrFail($medicineBooking->id);

            if (! $locked->canPatientCancel()) {
                return null;
            }

            $locked->update([
                'status' => MedicineBooking::STATUS_CANCELLED,
            ]);

            return $locked->fresh();
        });

        if ($cancelledBooking === null) {
            $message = 'This medicine booking can no longer be cancelled because the clinic has already processed it.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 422);
            }

            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $message,
            ]);

            return to_route('patient.medicines.bookings');
        }

        broadcast(new MedicineBookingUpdated($cancelledBooking, 'cancelled'));

        $toast = [
            'type' => 'info',
            'message' => 'Medicine booking cancelled.',
        ];

        if ($request->expectsJson()) {
            return response()->json(['toast' => $toast]);
        }

        Inertia::flash('toast', $toast);

        return to_route('patient.medicines.bookings');
    }
}
