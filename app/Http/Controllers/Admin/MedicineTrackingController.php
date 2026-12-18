<?php

namespace App\Http\Controllers\Admin;

use App\Events\MedicineBookingUpdated;
use App\Events\QueueUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MedicineTracking\UpdateMedicineTrackingAppointmentRequest;
use App\Http\Requests\Admin\MedicineTracking\UpdateMedicineTrackingBookingRequest;
use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\Category;
use App\Models\MedicineBooking;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\PaymentTransaction;
use App\Models\Size;
use App\Models\User;
use App\Services\BalancePaymentService;
use App\Services\MedicineBookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class MedicineTrackingController extends Controller
{
    public function __construct(
        private readonly MedicineBookingService $medicineBookingService,
        private readonly BalancePaymentService $balancePaymentService,
    ) {}

    /**
     * Show today's appointments queue AND doctor-prescribed medicine bookings awaiting counter dispensing & billing.
     */
    public function index(Request $request): Response
    {
        $today = BookingSetting::clinicToday()->toDateString();
        $activeQueueTab = $request->query('tab') === 'bookings' ? 'bookings' : 'appointments';

        $appointments = Appointment::query()
            ->with([
                'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,city,address',
                'patient.parent:id,phone,country_calling_code,city,address',
            ])
            ->onDate($today)
            ->where('status', 'complete')
            ->where('medicine_status', false)
            ->orderByRaw(
                "CASE slot
                    WHEN '".Appointment::SLOT_MORNING."' THEN 0
                    WHEN '".Appointment::SLOT_EVENING."' THEN 1
                    ELSE 2
                END",
            )
            ->orderBy('appointment_order')
            ->get();

        $selectedId = $request->query('selected');
        if (! $selectedId && $appointments->isNotEmpty()) {
            $selectedId = (string) $appointments->first()->id;
        }

        $selectedAppointment = null;
        $previousMedicines = [];

        if ($selectedId) {
            $selectedAppointment = $appointments->firstWhere('id', $selectedId);
            if (! $selectedAppointment) {
                $selectedAppointment = Appointment::with([
                    'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,city,address',
                    'patient.parent:id,phone,country_calling_code,city,address',
                ])->find($selectedId);
            }

            if ($selectedAppointment && $selectedAppointment->patient) {
                $previousMedicines = Appointment::query()
                    ->where('patient_id', $selectedAppointment->patient_id)
                    ->where('status', 'complete')
                    ->where('id', '!=', $selectedAppointment->id)
                    ->orderByDesc('appointment_date')
                    ->orderByDesc('id')
                    ->get(['id', 'appointment_date', 'medicines', 'treatment', 'diagnosis', 'medication_instructions', 'staff_notes', 'days_prescription', 'amount', 'payment_type'])
                    ->map(fn (Appointment $apt): array => [
                        'id' => $apt->id,
                        'date' => $apt->appointment_date?->toDateString(),
                        'dateLabel' => $apt->appointment_date?->format('d M Y'),
                        'medicines' => $apt->parsedMedicines(),
                        'treatment' => $apt->treatment,
                        'diagnosis' => $apt->diagnosis,
                        'medicationInstructions' => $apt->medication_instructions,
                        'staffNotes' => $apt->staff_notes,
                        'daysPrescription' => $apt->days_prescription,
                        'amount' => $apt->amount,
                        'paymentType' => $apt->payment_type,
                    ])
                    ->all();
            }
        }

        $medicineBookings = MedicineBooking::query()
            ->with([
                'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,marital_status,city,address',
                'patient.parent:id,name,phone,country_calling_code,city,address',
                'bookedByPatient:id,name',
                'bookedByUser:id,name',
                'courierParcel:id,parcel_status,payment_status',
            ])
            ->where('status', MedicineBooking::STATUS_READY)
            ->orderBy('updated_at')
            ->orderBy('id')
            ->get();

        $allQueuePatientIds = $appointments->pluck('patient_id')
            ->merge($medicineBookings->pluck('patient_id'))
            ->when($selectedAppointment?->patient_id, fn ($c) => $c->push($selectedAppointment->patient_id))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $balanceTotals = $this->balancePaymentService->patientBalanceTotals($allQueuePatientIds);

        $transformedAppointments = $appointments->map(function (Appointment $apt) use ($balanceTotals): array {
            $patientBalance = $apt->patient_id !== null ? ($balanceTotals[(int) $apt->patient_id] ?? null) : null;

            return [
                'id' => $apt->id,
                'patientId' => $apt->patient?->id,
                'patientName' => $apt->patient?->name ?? 'Walk-in patient',
                'gender' => $apt->patient?->gender ? str($apt->patient->gender)->headline()->toString() : null,
                'age' => $apt->patient?->date_of_birth?->age,
                'phone' => $apt->patient?->effectivePhone(),
                'session' => Appointment::sessionLabelForSlot($apt->slot),
                'appointmentNumber' => $apt->appointment_number,
                'appointmentSequence' => (int) $apt->appointment_order,
                'appointmentType' => $apt->appointment_type,
                'status' => $apt->status,
                'medicineStatus' => (bool) $apt->medicine_status,
                'amount' => $apt->amount,
                'paidAmount' => $apt->collectedAmount(),
                'balanceDue' => $apt->balanceDue(),
                'paymentType' => $apt->payment_type,
                'paymentStatus' => $apt->effectivePaymentStatus(),
                'patientBalanceDue' => $patientBalance['total_due'] ?? 0.0,
                'patientBalanceCount' => $patientBalance['due_count'] ?? 0,
                'daysPrescription' => $apt->days_prescription,
                'followUpDate' => $apt->follow_up_day?->format('d M Y'),
                'diagnosis' => $apt->diagnosis,
                'treatment' => $apt->treatment,
                'medicationInstructions' => $apt->medication_instructions,
                'staffNotes' => $apt->staff_notes,
            ];
        })->all();

        $selectedBookingId = $request->query('booking');
        $selectedMedicineBooking = null;
        $bookingPatientHistory = [];

        if ($selectedBookingId) {
            $selectedMedicineBooking = $medicineBookings->firstWhere('id', (int) $selectedBookingId);
            if (! $selectedMedicineBooking) {
                $selectedMedicineBooking = MedicineBooking::query()
                    ->where('status', MedicineBooking::STATUS_READY)
                    ->with([
                        'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,marital_status,city,address',
                        'patient.parent:id,name,phone,country_calling_code,city,address',
                        'bookedByPatient:id,name',
                        'bookedByUser:id,name',
                        'courierParcel:id,parcel_status,payment_status',
                    ])
                    ->find((int) $selectedBookingId);
            }
        }

        if (! $selectedMedicineBooking && $medicineBookings->isNotEmpty()) {
            $selectedMedicineBooking = $medicineBookings->first();
        }

        if ($selectedMedicineBooking?->patient !== null) {
            $bookingPatientHistory = $this->medicineBookingService->patientClinicalHistory(
                $selectedMedicineBooking->patient,
                excludeMedicineBookingId: $selectedMedicineBooking->id,
            );
        }

        $transformedMedicineBookings = $medicineBookings
            ->map(function (MedicineBooking $booking) use ($balanceTotals): array {
                $patientBalance = $booking->patient_id !== null ? ($balanceTotals[(int) $booking->patient_id] ?? null) : null;

                return $this->transformMedicineBooking($booking, false, $patientBalance);
            })
            ->values()
            ->all();

        $medicinesInventory = MedicineStock::with(['medicine', 'category', 'size'])
            ->get()
            ->map(fn (MedicineStock $stock): array => [
                'id' => $stock->id,
                'medicine_id' => $stock->medicine_id,
                'category_id' => $stock->category_id,
                'size_id' => $stock->size_id,
                'name' => $stock->medicine?->name ?? '',
                'category' => $stock->category?->name,
                'size' => $stock->size?->name,
                'quantity' => $stock->quantity,
            ])
            ->sortBy('name')
            ->values()
            ->all();

        $categories = Category::orderBy('name')->pluck('name')->all();
        $sizes = Size::orderBy('name')->pluck('name')->all();

        $transformedSelected = null;
        if ($selectedAppointment) {
            $selectedBalance = $selectedAppointment->patient_id !== null
                ? ($balanceTotals[(int) $selectedAppointment->patient_id] ?? null)
                : null;

            $transformedSelected = [
                'id' => $selectedAppointment->id,
                'patientId' => $selectedAppointment->patient?->id,
                'patientName' => $selectedAppointment->patient?->name ?? 'Walk-in patient',
                'gender' => $selectedAppointment->patient?->gender ? str($selectedAppointment->patient->gender)->headline()->toString() : null,
                'age' => $selectedAppointment->patient?->date_of_birth?->age,
                'phone' => $selectedAppointment->patient?->effectivePhone(),
                'session' => Appointment::sessionLabelForSlot($selectedAppointment->slot),
                'appointmentNumber' => $selectedAppointment->appointment_number,
                'appointmentSequence' => (int) $selectedAppointment->appointment_order,
                'appointmentType' => $selectedAppointment->appointment_type,
                'status' => $selectedAppointment->status,
                'medicineStatus' => (bool) $selectedAppointment->medicine_status,
                'amount' => $selectedAppointment->amount,
                'paidAmount' => $selectedAppointment->collectedAmount(),
                'balanceDue' => $selectedAppointment->balanceDue(),
                'paymentType' => $selectedAppointment->payment_type,
                'paymentStatus' => $selectedAppointment->effectivePaymentStatus(),
                'patientBalanceDue' => $selectedBalance['total_due'] ?? 0.0,
                'patientBalanceCount' => $selectedBalance['due_count'] ?? 0,
                'daysPrescription' => $selectedAppointment->days_prescription,
                'followUpDate' => $selectedAppointment->follow_up_day?->format('d M Y'),
                'diagnosis' => $selectedAppointment->diagnosis,
                'treatment' => $selectedAppointment->treatment,
                'medicationInstructions' => $selectedAppointment->medication_instructions,
                'staffNotes' => $selectedAppointment->staff_notes,
                'medicines' => $selectedAppointment->parsedMedicines(),
            ];
        }

        $selectedBookingBalance = $selectedMedicineBooking?->patient_id !== null
            ? ($balanceTotals[(int) $selectedMedicineBooking->patient_id] ?? null)
            : null;

        return Inertia::render('admin/MedicineTracking', [
            'activeQueueTab' => $activeQueueTab,
            'appointments' => $transformedAppointments,
            'selectedId' => $selectedId ? (int) $selectedId : null,
            'selectedAppointment' => $transformedSelected,
            'previousMedicines' => $previousMedicines,
            'medicineBookings' => $transformedMedicineBookings,
            'selectedBookingId' => $selectedMedicineBooking?->id,
            'selectedMedicineBooking' => $selectedMedicineBooking
                ? $this->transformMedicineBooking($selectedMedicineBooking, true, $selectedBookingBalance)
                : null,
            'bookingPatientHistory' => $bookingPatientHistory,
            'medicinesInventory' => $medicinesInventory,
            'categories' => $categories,
            'sizes' => $sizes,
        ]);
    }

    /**
     * Update current appointment prescription medicines and log payment details.
     */
    public function update(UpdateMedicineTrackingAppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        /** @var User $staff */
        $staff = $request->user();
        $validated = $request->validated();

        DB::transaction(function () use ($appointment, $validated, $staff): void {
            $lockedAppointment = Appointment::query()
                ->lockForUpdate()
                ->findOrFail($appointment->id);

            $wasDispensed = (bool) $lockedAppointment->medicine_status;
            $existingMedicines = $wasDispensed ? ($lockedAppointment->medicines ?? []) : [];
            $existingQuantities = [];

            if ($wasDispensed) {
                foreach ($existingMedicines as $med) {
                    if (! is_array($med) || ! isset($med['id'])) {
                        continue;
                    }

                    $idParts = array_map('trim', explode('|', (string) $med['id']));
                    $normalizedId = (
                        count($idParts) === 3
                        && ctype_digit($idParts[0])
                        && ctype_digit($idParts[1])
                        && ctype_digit($idParts[2])
                    )
                        ? "{$idParts[0]} | {$idParts[1]} | {$idParts[2]}"
                        : (string) $med['id'];

                    $existingQuantities[$normalizedId] = ($existingQuantities[$normalizedId] ?? 0) + (int) ($med['quantity'] ?? 0);
                }
            }

            // Consolidate duplicate medicine entries in the incoming payload
            $consolidatedItems = [];
            foreach ($validated['medicines'] ?? [] as $item) {
                $name = trim((string) ($item['name'] ?? ''));
                $category = trim((string) ($item['category'] ?? ''));
                $size = trim((string) ($item['size'] ?? ''));

                if ($name === '') {
                    continue;
                }

                $compositeKey = mb_strtolower($name).'|'.mb_strtolower($category).'|'.mb_strtolower($size);
                if (! isset($consolidatedItems[$compositeKey])) {
                    $consolidatedItems[$compositeKey] = [
                        'name' => $name,
                        'category' => $category,
                        'size' => $size,
                        'quantity' => (int) $item['quantity'],
                    ];
                } else {
                    $consolidatedItems[$compositeKey]['quantity'] += (int) $item['quantity'];
                }
            }

            $storedMedicines = [];
            $newIds = [];
            foreach ($consolidatedItems as $item) {
                $stock = null;
                if ($item['category'] !== '' && $item['size'] !== '') {
                    $stock = MedicineStock::whereHas('medicine', function ($q) use ($item) {
                        $q->where('name', $item['name']);
                    })
                        ->whereHas('category', function ($q) use ($item) {
                            $q->where('name', $item['category']);
                        })
                        ->whereHas('size', function ($q) use ($item) {
                            $q->where('name', $item['size']);
                        })
                        ->lockForUpdate()
                        ->first();
                }

                if ($stock) {
                    $idKey = "{$stock->medicine_id} | {$stock->category_id} | {$stock->size_id}";
                    $newIds[] = $idKey;

                    $quantityReduction = (int) $item['quantity'];
                    $existingReduction = $existingQuantities[$idKey] ?? 0;
                    $diff = $quantityReduction - $existingReduction;

                    if ($diff !== 0) {
                        $stock->update([
                            'quantity' => $stock->quantity - $diff,
                        ]);
                    }

                    $storedMedicines[] = [
                        'id' => $idKey,
                        'label' => collect([
                            Str::upper((string) ($stock->medicine?->name ?? '')),
                            trim((string) ($stock->category?->name ?? '')),
                            trim((string) ($stock->size?->name ?? '')),
                        ])->filter(fn (string $part): bool => $part !== '')->implode(' | '),
                        'quantity' => $quantityReduction,
                    ];
                } else {
                    $label = collect([
                        Str::upper($item['name']),
                        Str::upper($item['category']),
                        Str::upper($item['size']),
                    ])->filter(fn (string $part): bool => $part !== '')->implode(' | ');

                    $storedMedicines[] = [
                        'id' => $label,
                        'label' => $label,
                        'quantity' => (int) $item['quantity'],
                    ];
                }
            }

            // Restore stock for any removed inventory medicines only when previously dispensed
            if ($wasDispensed) {
                foreach ($existingQuantities as $idKey => $oldQuantity) {
                    if ($oldQuantity <= 0 || in_array($idKey, $newIds, true)) {
                        continue;
                    }

                    $idParts = array_map('trim', explode('|', (string) $idKey));
                    if (
                        count($idParts) === 3
                        && ctype_digit($idParts[0])
                        && ctype_digit($idParts[1])
                        && ctype_digit($idParts[2])
                    ) {
                        $stock = MedicineStock::where('medicine_id', (int) $idParts[0])
                            ->where('category_id', (int) $idParts[1])
                            ->where('size_id', (int) $idParts[2])
                            ->lockForUpdate()
                            ->first();

                        if ($stock) {
                            $stock->update([
                                'quantity' => $stock->quantity + $oldQuantity,
                            ]);
                        }
                    }
                }
            }

            $previouslyPaid = $wasDispensed ? $lockedAppointment->collectedAmount() : 0.0;
            $resolvedPayment = $this->balancePaymentService->resolveCounterPayment(
                totalAmount: (float) $validated['amount'],
                paymentType: (string) $validated['payment_type'],
                paidNow: isset($validated['paid_amount']) ? (float) $validated['paid_amount'] : null,
                receivedMethod: isset($validated['paid_payment_method']) ? (string) $validated['paid_payment_method'] : null,
                previouslyPaid: $previouslyPaid,
            );

            $lockedAppointment->update([
                'medicines' => $storedMedicines,
                'amount' => (string) $validated['amount'],
                'paid_amount' => $resolvedPayment['paid_amount'],
                'payment_type' => $resolvedPayment['payment_type'],
                'payment_status' => $resolvedPayment['payment_status'],
                'payment_settled_at' => $resolvedPayment['payment_settled_at'],
                'medicine_status' => true,
            ]);

            if ($resolvedPayment['transaction_amount'] > 0.0 && $resolvedPayment['transaction_method'] !== null) {
                $this->balancePaymentService->logTransaction(
                    patientId: $lockedAppointment->patient_id ? (int) $lockedAppointment->patient_id : null,
                    source: PaymentTransaction::SOURCE_APPOINTMENT,
                    recordId: $lockedAppointment->id,
                    amount: $resolvedPayment['transaction_amount'],
                    paymentMethod: $resolvedPayment['transaction_method'],
                    staff: $staff,
                    kind: PaymentTransaction::KIND_INITIAL,
                );
            }
        });

        $sessionLabel = Appointment::sessionLabelForSlot($appointment->slot);
        broadcast(new QueueUpdated($sessionLabel, affectsPublicQueue: false, affectsBooking: false))->toOthers();

        $patientName = $appointment->patient?->name ?? 'Walk-in patient';

        return redirect()->route('admin.medicine-tracking')->with('toast', [
            'type' => 'success',
            'message' => "Medicine tracking and payment updated for {$patientName}.",
        ]);
    }

    /**
     * Dispense a doctor-prescribed medicine booking, deduct stock, collect payment, and auto-link Courier Parcel if courier.
     */
    public function updateMedicineBooking(
        UpdateMedicineTrackingBookingRequest $request,
        MedicineBooking $medicineBooking,
    ): RedirectResponse {
        /** @var User $staff */
        $staff = $request->user();

        $updated = $this->medicineBookingService->dispenseFromTracking(
            $medicineBooking,
            $request->validated(),
            $staff,
        );

        broadcast(new MedicineBookingUpdated($updated, 'updated'));

        $patientName = $updated->patient?->name ?? 'Patient';
        $message = $updated->fulfillment_type === MedicineBooking::FULFILLMENT_COURIER && $updated->courier_parcel_id
            ? "Medicines dispensed, payment logged, and Courier Parcel #{$updated->courier_parcel_id} created for {$patientName}."
            : "Medicines dispensed and payment logged for {$patientName}.";

        return redirect()
            ->route('admin.medicine-tracking', ['tab' => 'bookings'])
            ->with('toast', [
                'type' => 'success',
                'message' => $message,
            ]);
    }

    /**
     * Transform a MedicineBooking for the Medicine Tracking counter workspace.
     *
     * @param  array{total_due: float, due_count: int}|null  $patientBalance
     * @return array<string, mixed>
     */
    private function transformMedicineBooking(
        MedicineBooking $booking,
        bool $detailed = false,
        ?array $patientBalance = null,
    ): array {
        $patient = $booking->patient;
        $fallbackAddress = collect([
            $patient?->effectiveAddress(),
            $patient?->effectiveCity(),
        ])->filter(fn ($v) => filled($v))->unique()->implode(', ');

        $medicines = $booking->parsedMedicines();

        $data = [
            'id' => $booking->id,
            'patientId' => $patient?->id,
            'patientName' => $patient?->name ?? 'Unknown Patient',
            'parentName' => $patient?->parent?->name,
            'isDependent' => $patient?->parent_id !== null,
            'gender' => $patient?->gender ? Str::headline((string) $patient->gender) : null,
            'maritalStatus' => Patient::formatMaritalStatus($patient?->marital_status),
            'age' => $patient?->date_of_birth?->age,
            'phone' => $patient?->effectivePhone(),
            'city' => $patient?->effectiveCity(),
            'fulfillmentType' => $booking->fulfillment_type,
            'fulfillmentLabel' => $booking->fulfillmentTypeLabel(),
            'improvementPercentage' => $booking->improvement_percentage,
            'status' => $booking->status,
            'statusLabel' => $booking->statusLabel(),
            'deliveryAddress' => filled($booking->delivery_address)
                ? $booking->delivery_address
                : ($fallbackAddress !== '' ? $fallbackAddress : null),
            'requestedDays' => $booking->requested_days,
            'daysPrescription' => $booking->days_prescription ?? $booking->requested_days,
            'followUpDate' => $booking->follow_up_date?->format('d M Y'),
            'complaints' => $booking->complaints,
            'medicationInstructions' => $booking->medication_instructions,
            'staffNotes' => $booking->staff_notes,
            'amount' => $booking->amount !== null ? (string) $booking->amount : null,
            'paidAmount' => $booking->collectedAmount(),
            'balanceDue' => $booking->balanceDue(),
            'paymentType' => $booking->payment_type,
            'paymentStatus' => $booking->payment_status,
            'patientBalanceDue' => $patientBalance['total_due'] ?? 0.0,
            'patientBalanceCount' => $patientBalance['due_count'] ?? 0,
            'courierParcelId' => $booking->courier_parcel_id,
            'medicinesCount' => count($medicines),
            'bookedByLabel' => $booking->bookedByPatient
                ? "Online by {$booking->bookedByPatient->name}"
                : ($booking->bookedByUser ? "Desk by {$booking->bookedByUser->name}" : 'Online'),
            'createdAtLabel' => $booking->created_at?->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y, g:i A'),
        ];

        if ($detailed) {
            $data['medicines'] = $medicines;
        }

        return $data;
    }
}
