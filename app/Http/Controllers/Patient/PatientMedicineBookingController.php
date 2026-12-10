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
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PatientMedicineBookingController extends Controller
{
    /**
     * Show the patient medicine booking form and family medicine booking history.
     */
    public function index(Request $request): Response
    {
        /** @var Patient $patient */
        $patient = $request->user('patient');
        $ownerId = (int) ($patient->parent_id ?? $patient->id);

        $familyPatients = Patient::query()
            ->with('parent:id,city,address,phone,country_calling_code')
            ->where('id', $ownerId)
            ->orWhere('parent_id', $ownerId)
            ->withCount(['appointments', 'medicineBookings'])
            ->orderByRaw('CASE WHEN id = ? THEN 0 WHEN id = ? THEN 1 ELSE 2 END', [$patient->id, $ownerId])
            ->orderBy('name')
            ->get();

        $familyIds = $familyPatients->pluck('id')->all();

        $activeByPatient = MedicineBooking::query()
            ->whereIn('patient_id', $familyIds)
            ->whereIn('status', MedicineBooking::ACTIVE_STATUSES)
            ->orderByDesc('id')
            ->get()
            ->groupBy('patient_id');

        $bookablePatients = $familyPatients->map(function (Patient $member) use ($patient, $ownerId, $activeByPatient): array {
            /** @var MedicineBooking|null $activeBooking */
            $activeBooking = $activeByPatient->get($member->id)?->first();

            $defaultAddress = collect([
                $member->effectiveAddress(),
                $member->effectiveCity(),
            ])->filter(fn ($v) => filled($v))->unique()->implode(', ');

            return [
                'id' => $member->id,
                'name' => $member->name.($member->id === $patient->id ? ' (Self)' : ($member->id === $ownerId ? ' (Account Holder)' : '')),
                'shortName' => $member->name,
                'hasPriorHistory' => ($member->appointments_count + $member->medicine_bookings_count) > 0,
                'defaultAddress' => $defaultAddress,
                'activeBooking' => MedicineBooking::activeSummary($activeBooking),
            ];
        })->values()->all();

        $bookings = MedicineBooking::query()
            ->with('patient:id,name')
            ->whereIn('patient_id', $familyIds)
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
            ->limit(30)
            ->get()
            ->map(function (MedicineBooking $booking) use ($patient): array {
                $showDispensed = in_array($booking->status, [
                    MedicineBooking::STATUS_READY,
                    MedicineBooking::STATUS_DISPATCHED,
                    MedicineBooking::STATUS_COMPLETED,
                ], true);

                return [
                    'id' => $booking->id,
                    'patientId' => $booking->patient_id,
                    'patientName' => $booking->patient?->name ?? $patient->name,
                    'requestType' => $booking->request_type,
                    'requestTypeLabel' => $booking->requestTypeLabel(),
                    'fulfillmentType' => $booking->fulfillment_type,
                    'fulfillmentLabel' => $booking->fulfillmentTypeLabel(),
                    'status' => $booking->status,
                    'statusLabel' => $booking->statusLabel(),
                    'preferredDate' => $booking->preferred_date?->format('D, d M Y'),
                    'preferredSession' => $booking->preferred_session ? Str::title($booking->preferred_session) : null,
                    'deliveryAddress' => $booking->delivery_address,
                    'requestedDays' => $booking->requested_days,
                    'complaints' => $booking->complaints,
                    'medicines' => $showDispensed ? $booking->parsedMedicines() : [],
                    'daysPrescription' => $showDispensed ? $booking->days_prescription : null,
                    'followUpDate' => $showDispensed ? $booking->follow_up_date?->format('d M Y') : null,
                    'medicationInstructions' => $showDispensed ? $booking->medication_instructions : null,
                    'amount' => $showDispensed && $booking->amount !== null ? (string) $booking->amount : null,
                    'paymentStatus' => $booking->payment_status,
                    'paymentType' => $booking->payment_type,
                    'canCancel' => $booking->canPatientCancel(),
                    'createdAtLabel' => $booking->created_at?->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y, g:i A'),
                ];
            })
            ->values()
            ->all();

        $today = BookingSetting::clinicToday();
        $pickupDateOptions = collect(range(0, 6))
            ->map(function (int $offset) use ($today): array {
                $date = $today->addDays($offset);

                return [
                    'label' => $date->format('D, d M Y'),
                    'shortLabel' => $offset === 0 ? 'Today' : ($offset === 1 ? 'Tomorrow' : $date->format('D')),
                    'dayLabel' => $date->format('d M'),
                    'value' => $date->toDateString(),
                ];
            })
            ->all();

        return Inertia::render('patient/MedicineBooking', [
            'bookablePatients' => $bookablePatients,
            'defaultPatientId' => $patient->id,
            'pickupDateOptions' => $pickupDateOptions,
            'bookings' => $bookings,
            'familyChannelToken' => MedicineBooking::familyChannelToken($ownerId),
        ]);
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

            $existing = MedicineBooking::activeForPatient($selectedPatientId, lockForUpdate: true);

            if ($existing !== null) {
                throw ValidationException::withMessages([
                    'patient_id' => "This patient already has an active medicine booking ({$existing->statusLabel()}).",
                ]);
            }

            return MedicineBooking::query()->create([
                'patient_id' => $selectedPatientId,
                'booked_by_patient_id' => $authPatient->id,
                'request_type' => $validated['request_type'],
                'fulfillment_type' => $validated['fulfillment_type'],
                'status' => MedicineBooking::STATUS_PENDING,
                'preferred_date' => $validated['fulfillment_type'] === MedicineBooking::FULFILLMENT_PICKUP
                    ? $validated['preferred_date']
                    : null,
                'preferred_session' => $validated['fulfillment_type'] === MedicineBooking::FULFILLMENT_PICKUP
                    ? $validated['preferred_session']
                    : null,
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
            'message' => "Medicine booking submitted for {$patientName} ({$booking->fulfillmentTypeLabel()}). The clinic will review and prepare your medicines shortly.",
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'toast' => $toast,
                'bookingId' => $booking->id,
            ]);
        }

        Inertia::flash('toast', $toast);

        return to_route('patient.medicines.index');
    }

    /**
     * Cancel a pending medicine booking belonging to the authenticated patient's family.
     */
    public function destroy(Request $request, MedicineBooking $medicineBooking): RedirectResponse|JsonResponse
    {
        /** @var Patient $patient */
        $patient = $request->user('patient');
        $ownerId = (int) ($patient->parent_id ?? $patient->id);

        $medicineBooking->loadMissing('patient:id,parent_id,name');
        $bookingOwnerId = (int) ($medicineBooking->patient?->parent_id ?? $medicineBooking->patient_id);

        if ($bookingOwnerId !== $ownerId) {
            abort(403, 'You are not authorized to cancel this medicine booking.');
        }

        if (! $medicineBooking->canPatientCancel()) {
            $message = 'This medicine booking can no longer be cancelled because the clinic has already processed it.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 422);
            }

            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $message,
            ]);

            return to_route('patient.medicines.index');
        }

        $medicineBooking->update([
            'status' => MedicineBooking::STATUS_CANCELLED,
        ]);

        broadcast(new MedicineBookingUpdated($medicineBooking, 'cancelled'));

        $toast = [
            'type' => 'info',
            'message' => 'Medicine booking cancelled.',
        ];

        if ($request->expectsJson()) {
            return response()->json(['toast' => $toast]);
        }

        Inertia::flash('toast', $toast);

        return to_route('patient.medicines.index');
    }
}
