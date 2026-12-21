<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\CourierParcel;
use App\Models\MedicineBooking;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MedicineBookingService
{
    public function __construct(
        private readonly BalancePaymentService $balancePaymentService,
    ) {}

    /**
     * Update/dispense a medicine booking with atomic MedicineStock inventory delta handling.
     *
     * @param  array<string, mixed>  $validated
     */
    public function fulfill(MedicineBooking $booking, array $validated, User $staff): MedicineBooking
    {
        return DB::transaction(function () use ($booking, $validated, $staff): MedicineBooking {
            /** @var MedicineBooking $lockedBooking */
            $lockedBooking = MedicineBooking::query()
                ->lockForUpdate()
                ->findOrFail($booking->id);

            $targetStatus = (string) ($validated['status'] ?? $lockedBooking->status);
            $wasCancelled = $lockedBooking->status === MedicineBooking::STATUS_CANCELLED;
            $targetIsActive = in_array($targetStatus, MedicineBooking::ACTIVE_STATUSES, true);

            if ($wasCancelled && $targetIsActive) {
                Patient::query()
                    ->whereKey($lockedBooking->patient_id)
                    ->lockForUpdate()
                    ->first();

                $otherActive = MedicineBooking::query()
                    ->where('patient_id', $lockedBooking->patient_id)
                    ->where('id', '!=', $lockedBooking->id)
                    ->whereIn('status', MedicineBooking::ACTIVE_STATUSES)
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first();

                if ($otherActive !== null) {
                    throw ValidationException::withMessages([
                        'status' => "Cannot reactivate this booking because the patient already has an active medicine booking (#{$otherActive->id} · {$otherActive->statusLabel()}).",
                    ]);
                }
            }

            $shouldDeductStock = in_array($targetStatus, MedicineBooking::STOCK_DEDUCTED_STATUSES, true);
            $wasStockDeducted = (bool) $lockedBooking->stock_deducted;

            $existingQuantities = $wasStockDeducted
                ? $this->extractDeductedQuantities($lockedBooking->parsedMedicines())
                : [];

            $rawMedicines = array_key_exists('medicines', $validated)
                ? (is_array($validated['medicines']) ? $validated['medicines'] : [])
                : $lockedBooking->parsedMedicines();

            $consolidatedItems = $this->consolidateMedicineItems($rawMedicines);
            $storedMedicines = [];
            $newStockIds = [];

            foreach ($consolidatedItems as $item) {
                $stock = $this->findMedicineStock($item['name'], $item['category'], $item['size'], lockForUpdate: true);

                if ($stock) {
                    $idKey = "{$stock->medicine_id} | {$stock->category_id} | {$stock->size_id}";
                    $quantity = (int) $item['quantity'];

                    if ($shouldDeductStock) {
                        $newStockIds[] = $idKey;
                        $existingQty = $existingQuantities[$idKey] ?? 0;
                        $diff = $quantity - $existingQty;

                        if ($diff !== 0) {
                            $stock->update([
                                'quantity' => $stock->quantity - $diff,
                            ]);
                        }
                    }

                    $storedMedicines[] = [
                        'id' => $idKey,
                        'label' => collect([
                            Str::upper((string) ($stock->medicine?->name ?? $item['name'])),
                            trim((string) ($stock->category?->name ?? $item['category'])),
                            trim((string) ($stock->size?->name ?? $item['size'])),
                        ])->filter(fn (string $part): bool => $part !== '')->implode(' | '),
                        'name' => $stock->medicine?->name ?? $item['name'],
                        'category' => $stock->category?->name ?? $item['category'],
                        'size' => $stock->size?->name ?? $item['size'],
                        'quantity' => $quantity,
                    ];
                } else {
                    $label = collect([
                        Str::upper($item['name']),
                        trim($item['category']),
                        trim($item['size']),
                    ])->filter(fn (string $part): bool => $part !== '')->implode(' | ');

                    $storedMedicines[] = [
                        'id' => $label,
                        'label' => $label,
                        'name' => $item['name'],
                        'category' => $item['category'],
                        'size' => $item['size'],
                        'quantity' => (int) $item['quantity'],
                    ];
                }
            }

            if ($wasStockDeducted) {
                $idsToKeep = $shouldDeductStock ? $newStockIds : [];
                $this->restoreRemovedStockQuantities($existingQuantities, $idsToKeep);
            }

            $hasPaymentType = array_key_exists('payment_type', $validated);
            $paymentType = $hasPaymentType
                ? (filled($validated['payment_type']) ? trim((string) $validated['payment_type']) : null)
                : $lockedBooking->payment_type;

            $hasPaymentStatus = array_key_exists('payment_status', $validated);
            $paymentStatus = $hasPaymentStatus
                ? (string) $validated['payment_status']
                : ($lockedBooking->payment_status ?? 'unpaid');

            if (
                $paymentType !== null
                && in_array(Str::lower($paymentType), ['unpaid', 'balance'], true)
                && ! in_array($paymentStatus, [MedicineBooking::PAYMENT_STATUS_UNPAID, MedicineBooking::PAYMENT_STATUS_PARTIAL], true)
            ) {
                $paymentStatus = MedicineBooking::PAYMENT_STATUS_UNPAID;
            }

            $amount = array_key_exists('amount', $validated)
                ? ($validated['amount'] !== null && $validated['amount'] !== '' ? $validated['amount'] : null)
                : $lockedBooking->amount;

            $hasPaidAmount = array_key_exists('paid_amount', $validated);
            $paidAmount = $hasPaidAmount
                ? ($validated['paid_amount'] !== null && $validated['paid_amount'] !== '' ? round(max(0.0, (float) $validated['paid_amount']), 2) : null)
                : $lockedBooking->paid_amount;

            $hasSettledAt = array_key_exists('payment_settled_at', $validated);
            $paymentSettledAt = $hasSettledAt
                ? $validated['payment_settled_at']
                : $lockedBooking->payment_settled_at;

            if (! $hasPaidAmount && array_key_exists('amount', $validated) && $amount !== null) {
                $reconciled = $this->balancePaymentService->reconcileEditedAmount($lockedBooking, (float) $amount);
                if ($reconciled !== null) {
                    $paidAmount = $reconciled['paid_amount'];
                    $paymentStatus = $reconciled['payment_status'];
                    $paymentType = $reconciled['payment_type'];
                    $paymentSettledAt = $reconciled['payment_settled_at'];
                }
            }

            $nextFollowUpDate = array_key_exists('follow_up_date', $validated)
                ? ($validated['follow_up_date'] ?: null)
                : $lockedBooking->follow_up_date?->toDateString();

            $followUpDateChanged = $lockedBooking->follow_up_date?->toDateString() !== $nextFollowUpDate;

            $lockedBooking->update([
                'status' => $targetStatus,
                'medicines' => $storedMedicines,
                'days_prescription' => array_key_exists('days_prescription', $validated)
                    ? ($validated['days_prescription'] !== null ? (int) $validated['days_prescription'] : null)
                    : $lockedBooking->days_prescription,
                'follow_up_date' => $nextFollowUpDate,
                'follow_up_message_sent' => $followUpDateChanged
                    ? false
                    : (bool) $lockedBooking->follow_up_message_sent,
                'follow_up_reminder_blocked' => array_key_exists('follow_up_reminder_blocked', $validated)
                    ? (bool) $validated['follow_up_reminder_blocked']
                    : (bool) $lockedBooking->follow_up_reminder_blocked,
                'chief_complaint' => array_key_exists('chief_complaint', $validated)
                    ? (filled($validated['chief_complaint']) ? trim((string) $validated['chief_complaint']) : null)
                    : $lockedBooking->chief_complaint,
                'medication_instructions' => array_key_exists('medication_instructions', $validated)
                    ? (filled($validated['medication_instructions']) ? trim((string) $validated['medication_instructions']) : null)
                    : $lockedBooking->medication_instructions,
                'staff_notes' => array_key_exists('staff_notes', $validated)
                    ? (filled($validated['staff_notes']) ? trim((string) $validated['staff_notes']) : null)
                    : $lockedBooking->staff_notes,
                'delivery_address' => array_key_exists('delivery_address', $validated)
                    ? (filled($validated['delivery_address']) ? trim((string) $validated['delivery_address']) : null)
                    : $lockedBooking->delivery_address,
                'amount' => $amount,
                'paid_amount' => $paidAmount,
                'payment_type' => $paymentType,
                'payment_status' => $paymentStatus,
                'payment_settled_at' => $paymentSettledAt,
                'stock_deducted' => $shouldDeductStock && ! empty($storedMedicines),
                'fulfilled_by_user_id' => $shouldDeductStock ? $staff->id : $lockedBooking->fulfilled_by_user_id,
                'fulfilled_at' => $shouldDeductStock
                    ? ($lockedBooking->fulfilled_at ?? now())
                    : ($targetStatus === MedicineBooking::STATUS_CANCELLED ? null : $lockedBooking->fulfilled_at),
            ]);

            return $lockedBooking->fresh(['patient.parent', 'courierParcel', 'fulfilledByUser']);
        });
    }

    /**
     * Dispense medicines and collect payment from the Medicine Tracking counter desk.
     * Pickup bookings move to `completed`; Courier bookings move to `dispatched` and auto-sync a CourierParcel.
     *
     * @param  array<string, mixed>  $validated
     */
    public function dispenseFromTracking(MedicineBooking $booking, array $validated, User $staff): MedicineBooking
    {
        return DB::transaction(function () use ($booking, $validated, $staff): MedicineBooking {
            /** @var MedicineBooking $lockedBooking */
            $lockedBooking = MedicineBooking::query()
                ->lockForUpdate()
                ->findOrFail($booking->id);

            if (in_array($lockedBooking->status, [MedicineBooking::STATUS_CANCELLED, MedicineBooking::STATUS_COMPLETED], true)) {
                throw ValidationException::withMessages([
                    'status' => "Cannot dispense a {$lockedBooking->statusLabel()} medicine booking.",
                ]);
            }

            $isCourier = $lockedBooking->fulfillment_type === MedicineBooking::FULFILLMENT_COURIER;
            $targetStatus = $isCourier
                ? MedicineBooking::STATUS_DISPATCHED
                : MedicineBooking::STATUS_COMPLETED;

            $previouslyPaid = $lockedBooking->collectedAmount();
            $resolvedPayment = $this->balancePaymentService->resolveCounterPayment(
                totalAmount: (float) $validated['amount'],
                paymentType: (string) ($validated['payment_type'] ?? 'Cash'),
                paidNow: isset($validated['paid_amount']) ? (float) $validated['paid_amount'] : null,
                receivedMethod: isset($validated['paid_payment_method']) ? (string) $validated['paid_payment_method'] : null,
                previouslyPaid: $previouslyPaid,
            );

            $payload = [
                'status' => $targetStatus,
                'amount' => $validated['amount'],
                'paid_amount' => $resolvedPayment['paid_amount'],
                'payment_type' => $resolvedPayment['payment_type'],
                'payment_status' => $resolvedPayment['payment_status'],
                'payment_settled_at' => $resolvedPayment['payment_settled_at'],
            ];

            if (array_key_exists('medicines', $validated)) {
                $payload['medicines'] = $validated['medicines'] ?? [];
            }

            if (array_key_exists('delivery_address', $validated)) {
                $payload['delivery_address'] = $validated['delivery_address'];
            }

            if (array_key_exists('staff_notes', $validated)) {
                $payload['staff_notes'] = $validated['staff_notes'];
            }

            $updated = $this->fulfill($lockedBooking, $payload, $staff);

            if ($resolvedPayment['transaction_amount'] > 0.0 && $resolvedPayment['transaction_method'] !== null) {
                $this->balancePaymentService->logTransaction(
                    patientId: $updated->patient_id ? (int) $updated->patient_id : null,
                    source: PaymentTransaction::SOURCE_MEDICINE_BOOKING,
                    recordId: $updated->id,
                    amount: $resolvedPayment['transaction_amount'],
                    paymentMethod: $resolvedPayment['transaction_method'],
                    staff: $staff,
                    kind: PaymentTransaction::KIND_INITIAL,
                );
            }

            if ($isCourier) {
                $this->sendToCourierParcel($updated, syncExisting: true);
                $updated = $updated->fresh(['patient.parent', 'courierParcel', 'fulfilledByUser']);
            }

            return $updated;
        });
    }

    /**
     * Restore previously deducted MedicineStock quantities (e.g., before deleting or cancelling).
     */
    public function restoreStock(MedicineBooking $booking): void
    {
        if (! $booking->stock_deducted) {
            return;
        }

        $existingQuantities = $this->extractDeductedQuantities($booking->parsedMedicines());
        $this->restoreRemovedStockQuantities($existingQuantities, []);

        $booking->update([
            'stock_deducted' => false,
        ]);
    }

    /**
     * Create (or optionally update existing) linked CourierParcel record for a courier medicine booking.
     */
    public function sendToCourierParcel(MedicineBooking $booking, bool $syncExisting = false): CourierParcel
    {
        return DB::transaction(function () use ($booking, $syncExisting): CourierParcel {
            /** @var MedicineBooking $lockedBooking */
            $lockedBooking = MedicineBooking::query()
                ->with(['patient.parent', 'courierParcel'])
                ->lockForUpdate()
                ->findOrFail($booking->id);

            if ($lockedBooking->fulfillment_type !== MedicineBooking::FULFILLMENT_COURIER) {
                throw ValidationException::withMessages([
                    'fulfillment_type' => 'Only courier delivery medicine bookings can be sent to Courier Parcels.',
                ]);
            }

            if ($lockedBooking->status === MedicineBooking::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'status' => 'Cancelled medicine bookings cannot be sent to Courier Parcels.',
                ]);
            }

            $patient = $lockedBooking->patient;
            $fallbackAddress = collect([
                $patient?->effectiveAddress(),
                $patient?->effectiveCity(),
            ])->filter(fn ($v) => filled($v))->unique()->implode(', ');

            $address = filled($lockedBooking->delivery_address)
                ? trim((string) $lockedBooking->delivery_address)
                : ($fallbackAddress !== '' ? $fallbackAddress : null);

            $medicineLabels = collect($lockedBooking->parsedMedicines())
                ->map(fn (array $item): string => $item['label'])
                ->filter(fn (string $label): bool => $label !== '')
                ->values()
                ->all();

            $parcelStatus = match ($lockedBooking->status) {
                MedicineBooking::STATUS_DISPATCHED => 'dispatched',
                MedicineBooking::STATUS_COMPLETED => 'delivered',
                MedicineBooking::STATUS_READY => 'packed',
                default => 'order_received',
            };

            $parcelComplaints = collect([
                $lockedBooking->chief_complaint,
                $lockedBooking->complaints,
            ])
                ->map(fn ($v): string => trim((string) $v))
                ->filter(fn (string $v): bool => $v !== '')
                ->unique()
                ->implode(' · ');

            $parcelPayload = [
                'patient_id' => $lockedBooking->patient_id,
                'parcel_status' => $parcelStatus,
                'parcel_date' => BookingSetting::clinicToday()->toDateString(),
                'amount' => $lockedBooking->amount ?? 0,
                'paid_amount' => $lockedBooking->collectedAmount(),
                'payment_type' => $lockedBooking->payment_type,
                'payment_status' => in_array($lockedBooking->payment_status, ['paid', 'partial'], true)
                    ? $lockedBooking->payment_status
                    : 'unpaid',
                'payment_settled_at' => $lockedBooking->payment_settled_at,
                'medicines' => $medicineLabels,
                'address' => $address,
                'complaints' => $parcelComplaints !== '' ? $parcelComplaints : null,
                'days_prescription' => $lockedBooking->days_prescription ?? $lockedBooking->requested_days,
                'notes' => trim(collect([
                    "Synced from Medicine Booking #{$lockedBooking->id}",
                    $lockedBooking->improvement_percentage !== null ? "Feeling {$lockedBooking->improvement_percentage}% better" : null,
                    $lockedBooking->staff_notes,
                ])->filter(fn ($v) => filled($v))->implode(' · ')),
                'delivered_date' => $lockedBooking->status === MedicineBooking::STATUS_COMPLETED
                    ? BookingSetting::clinicToday()->toDateString()
                    : null,
                'instructions_given' => filled($lockedBooking->medication_instructions),
                'instruction_note' => $lockedBooking->medication_instructions,
            ];

            if ($lockedBooking->courierParcel !== null) {
                if ($syncExisting) {
                    $lockedBooking->courierParcel->update($parcelPayload);
                }

                return $lockedBooking->courierParcel->fresh();
            }

            $parcel = CourierParcel::query()->create($parcelPayload);

            $lockedBooking->update([
                'courier_parcel_id' => $parcel->id,
            ]);

            return $parcel;
        });
    }

    /**
     * Build a complete chronological clinical & medicine history for a patient:
     * all past appointments (with complaints, diagnosis, treatment, vitals & medicines),
     * past medicine bookings, and courier parcels.
     *
     * @return array<int, array<string, mixed>>
     */
    public function patientClinicalHistory(Patient $patient, ?int $excludeMedicineBookingId = null): array
    {
        $allAppointments = $patient->appointments()
            ->with('vital')
            ->orderByDesc('appointment_date')
            ->orderByDesc('id')
            ->get();

        $patient->setRelation('appointments', $allAppointments);

        $allParcels = $patient->courierParcels()
            ->orderByDesc('parcel_date')
            ->orderByDesc('id')
            ->get();

        $allMedicineBookings = $patient->medicineBookings()
            ->when($excludeMedicineBookingId !== null, fn ($q) => $q->where('id', '!=', $excludeMedicineBookingId))
            ->where('status', '!=', MedicineBooking::STATUS_CANCELLED)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $stockLookup = $this->buildStockLookup();

        $appointmentEntries = $allAppointments
            ->map(function (Appointment $apt) use ($patient, $stockLookup): array {
                $medicines = $this->normalizeHistoryMedicines($apt->parsedMedicines(), $stockLookup);
                $daysPrescription = $apt->days_prescription !== null && (int) $apt->days_prescription > 0
                    ? (int) $apt->days_prescription
                    : null;

                $complaintsList = collect([
                    'Chief Complaint' => $apt->chief_complaint,
                    'Reason' => $apt->purpose_of_appointment,
                    'Present Complaint' => $apt->present_complaint,
                    'Associated Complaint' => $apt->associated_complaint,
                    'Past History' => $apt->past_history,
                ])
                    ->filter(fn ($v) => filled($v))
                    ->map(fn ($v, string $label): array => [
                        'label' => $label,
                        'text' => trim((string) $v),
                    ])
                    ->values()
                    ->all();

                $vitals = $apt->vital ? array_filter([
                    'temperature' => $apt->vital->temperature,
                    'weight' => $apt->vital->weight,
                    'blood_pressure' => $apt->vital->blood_pressure,
                    'pulse_rate' => $apt->vital->pulse_rate,
                    'spo2' => $apt->vital->spo2,
                    'medical_history' => is_array($apt->vital->medical_history) ? $apt->vital->medical_history : [],
                    'medical_history_other' => $apt->vital->medical_history_other,
                    'notes' => $apt->vital->notes,
                ], fn ($v) => is_array($v) ? ! empty($v) : filled($v)) : [];

                $sessionLabel = Appointment::sessionLabelForSlot($apt->slot);
                $typeLabel = $apt->setRelation('patient', $patient)->displayAppointmentType();

                return [
                    'key' => "appointment-{$apt->id}",
                    'source' => 'appointment',
                    'sourceId' => $apt->id,
                    'date' => $apt->appointment_date?->toDateString(),
                    'dateLabel' => $apt->appointment_date?->format('d M Y') ?? 'Unknown Date',
                    'badge' => "{$sessionLabel} · {$typeLabel}",
                    'status' => Str::title((string) ($apt->status ?: 'pending')),
                    'medicines' => $medicines,
                    'daysPrescription' => $daysPrescription,
                    'instructions' => $apt->medication_instructions,
                    'diagnosis' => $apt->diagnosis,
                    'treatment' => $apt->treatment,
                    'complaints' => $complaintsList,
                    'vitals' => ! empty($vitals) ? $vitals : null,
                    'amount' => $apt->amount !== null ? (string) $apt->amount : null,
                    'paymentType' => $apt->payment_type,
                    'sortKey' => ($apt->appointment_date?->toDateString() ?? '0000-00-00').'-2-'.str_pad((string) $apt->id, 10, '0', STR_PAD_LEFT),
                ];
            });

        $bookingEntries = $allMedicineBookings
            ->map(function (MedicineBooking $mb) use ($stockLookup): array {
                $medicines = $this->normalizeHistoryMedicines($mb->parsedMedicines(), $stockLookup);
                $date = $mb->fulfilled_at ?? $mb->created_at;
                $daysPrescription = $mb->days_prescription !== null && (int) $mb->days_prescription > 0
                    ? (int) $mb->days_prescription
                    : ($mb->requested_days !== null && (int) $mb->requested_days > 0 ? (int) $mb->requested_days : null);

                $complaintsList = [];
                if (filled($mb->chief_complaint)) {
                    $complaintsList[] = [
                        'label' => 'Chief Complaint',
                        'text' => trim((string) $mb->chief_complaint),
                    ];
                }
                if ($mb->improvement_percentage !== null) {
                    $complaintsList[] = [
                        'label' => 'Feeling Better',
                        'text' => "{$mb->improvement_percentage}% better",
                    ];
                }
                if (filled($mb->complaints)) {
                    $complaintsList[] = [
                        'label' => 'New Complaints',
                        'text' => trim((string) $mb->complaints),
                    ];
                }

                return [
                    'key' => "medicine-booking-{$mb->id}",
                    'source' => 'medicine_booking',
                    'sourceId' => $mb->id,
                    'date' => $date?->toDateString(),
                    'dateLabel' => $date?->format('d M Y') ?? 'Unknown Date',
                    'badge' => $mb->fulfillmentTypeLabel(),
                    'status' => $mb->statusLabel(),
                    'improvementPercentage' => $mb->improvement_percentage,
                    'medicines' => $medicines,
                    'daysPrescription' => $daysPrescription,
                    'instructions' => $mb->medication_instructions,
                    'diagnosis' => null,
                    'treatment' => $mb->staff_notes,
                    'complaints' => $complaintsList,
                    'vitals' => null,
                    'amount' => $mb->amount !== null ? (string) $mb->amount : null,
                    'paymentType' => $mb->payment_type,
                    'sortKey' => ($date?->toDateString() ?? '0000-00-00').'-3-'.str_pad((string) $mb->id, 10, '0', STR_PAD_LEFT),
                ];
            });

        $parcelEntries = $allParcels
            ->map(function (CourierParcel $parcel) use ($stockLookup): array {
                $medicines = $this->normalizeHistoryMedicines($parcel->medicines ?? [], $stockLookup);
                $daysPrescription = $parcel->days_prescription !== null && (int) $parcel->days_prescription > 0
                    ? (int) $parcel->days_prescription
                    : null;

                $complaintsList = filled($parcel->complaints)
                    ? [['label' => 'Parcel Complaints', 'text' => trim((string) $parcel->complaints)]]
                    : [];

                return [
                    'key' => "parcel-{$parcel->id}",
                    'source' => 'parcel',
                    'sourceId' => $parcel->id,
                    'date' => $parcel->parcel_date?->toDateString(),
                    'dateLabel' => $parcel->parcel_date?->format('d M Y') ?? 'Unknown Date',
                    'badge' => 'Courier Parcel',
                    'status' => Str::headline((string) ($parcel->parcel_status ?: 'order_received')),
                    'medicines' => $medicines,
                    'daysPrescription' => $daysPrescription,
                    'instructions' => $parcel->instruction_note,
                    'diagnosis' => null,
                    'treatment' => $parcel->notes,
                    'complaints' => $complaintsList,
                    'vitals' => null,
                    'amount' => $parcel->amount !== null ? (string) $parcel->amount : null,
                    'paymentType' => Str::title((string) $parcel->payment_status),
                    'sortKey' => ($parcel->parcel_date?->toDateString() ?? '0000-00-00').'-1-'.str_pad((string) $parcel->id, 10, '0', STR_PAD_LEFT),
                ];
            });

        return $appointmentEntries
            ->concat($bookingEntries)
            ->concat($parcelEntries)
            ->sortByDesc('sortKey')
            ->map(function (array $entry): array {
                unset($entry['sortKey']);

                return $entry;
            })
            ->values()
            ->all();
    }

    /**
     * Consolidate duplicate incoming medicine entries by name|category|size.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, array{name: string, category: string, size: string, quantity: int}>
     */
    private function consolidateMedicineItems(array $items): array
    {
        $consolidated = [];

        foreach ($items as $item) {
            $name = trim((string) ($item['name'] ?? ''));
            $category = trim((string) ($item['category'] ?? ''));
            $size = trim((string) ($item['size'] ?? ''));
            $quantity = max(1, (int) ($item['quantity'] ?? 1));

            if ($name === '') {
                continue;
            }

            $key = mb_strtolower($name).'|'.mb_strtolower($category).'|'.mb_strtolower($size);

            if (! isset($consolidated[$key])) {
                $consolidated[$key] = [
                    'name' => $name,
                    'category' => $category,
                    'size' => $size,
                    'quantity' => $quantity,
                ];
            } else {
                $consolidated[$key]['quantity'] += $quantity;
            }
        }

        return $consolidated;
    }

    /**
     * Find a matching MedicineStock row by medicine name, category name, and size name.
     */
    private function findMedicineStock(string $name, string $category, string $size, bool $lockForUpdate = false): ?MedicineStock
    {
        if ($name === '' || $category === '' || $size === '') {
            return null;
        }

        $query = MedicineStock::query()
            ->with(['medicine', 'category', 'size'])
            ->whereHas('medicine', fn ($q) => $q->where('name', $name))
            ->whereHas('category', fn ($q) => $q->where('name', $category))
            ->whereHas('size', fn ($q) => $q->where('name', $size));

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    /**
     * Extract previously deducted MedicineStock quantities keyed by "medId | catId | sizeId".
     *
     * @param  array<int, array<string, mixed>>  $medicines
     * @return array<string, int>
     */
    private function extractDeductedQuantities(array $medicines): array
    {
        $quantities = [];

        foreach ($medicines as $med) {
            $id = (string) ($med['id'] ?? '');
            if ($id !== '' && preg_match('/^\d+\s*\|\s*\d+\s*\|\s*\d+$/', $id)) {
                $quantities[$id] = ($quantities[$id] ?? 0) + max(1, (int) ($med['quantity'] ?? 1));
            }
        }

        return $quantities;
    }

    /**
     * Restore stock quantities for any medicine stock IDs that were removed or reverted.
     *
     * @param  array<string, int>  $existingQuantities
     * @param  array<int, string>  $keepIds
     */
    private function restoreRemovedStockQuantities(array $existingQuantities, array $keepIds): void
    {
        foreach ($existingQuantities as $idKey => $oldQty) {
            if (in_array($idKey, $keepIds, true) || $oldQty <= 0) {
                continue;
            }

            $parts = array_map('trim', explode('|', $idKey));
            if (count($parts) === 3 && is_numeric($parts[0]) && is_numeric($parts[1]) && is_numeric($parts[2])) {
                $stock = MedicineStock::query()
                    ->where('medicine_id', (int) $parts[0])
                    ->where('category_id', (int) $parts[1])
                    ->where('size_id', (int) $parts[2])
                    ->lockForUpdate()
                    ->first();

                if ($stock) {
                    $stock->update([
                        'quantity' => $stock->quantity + $oldQty,
                    ]);
                }
            }
        }
    }

    /**
     * Build lookup map of all MedicineStock rows for resolving string/legacy medicine entries.
     *
     * @return array<string, array{id: string, label: string, name: string, category: string, size: string, quantity: int}>
     */
    private function buildStockLookup(): array
    {
        $lookup = [];

        MedicineStock::query()
            ->with(['medicine', 'category', 'size'])
            ->get()
            ->each(function (MedicineStock $stock) use (&$lookup): void {
                $name = trim((string) ($stock->medicine?->name ?? ''));
                $category = trim((string) ($stock->category?->name ?? ''));
                $size = trim((string) ($stock->size?->name ?? ''));

                if ($name === '') {
                    return;
                }

                $parts = collect([$name, $category, $size])->filter(fn (string $p): bool => $p !== '')->values();
                $normalizedKey = Str::upper($parts->implode(' | '));
                $label = Str::upper($name).($category !== '' ? " | {$category}" : '').($size !== '' ? " | {$size}" : '');

                $lookup[$normalizedKey] = [
                    'id' => "{$stock->medicine_id} | {$stock->category_id} | {$stock->size_id}",
                    'label' => $label,
                    'name' => $name,
                    'category' => $category,
                    'size' => $size,
                    'quantity' => 1,
                ];
            });

        return $lookup;
    }

    /**
     * Normalize medicines from appointments, parcels, or medicine bookings into structured dispensing items.
     *
     * @param  array<int, mixed>  $rawMedicines
     * @param  array<string, array{id: string, label: string, name: string, category: string, size: string, quantity: int}>  $stockLookup
     * @return array<int, array{id: string, label: string, name: string, category: string, size: string, quantity: int}>
     */
    private function normalizeHistoryMedicines(array $rawMedicines, array $stockLookup): array
    {
        $normalized = [];

        foreach ($rawMedicines as $med) {
            if (is_array($med)) {
                $label = trim((string) ($med['label'] ?? ''));
                $name = trim((string) ($med['name'] ?? ''));
                $category = trim((string) ($med['category'] ?? ''));
                $size = trim((string) ($med['size'] ?? ''));
                $quantity = max(1, (int) ($med['quantity'] ?? 1));

                if ($name === '' && $label !== '') {
                    $parts = array_map('trim', explode('|', $label));
                    $name = $parts[0] ?? '';
                    $category = $category !== '' ? $category : ($parts[1] ?? '');
                    $size = $size !== '' ? $size : ($parts[2] ?? '');
                }

                if ($label === '' && $name === '') {
                    continue;
                }

                $lookupKey = Str::upper(
                    collect([$name, $category, $size])
                        ->filter(fn (string $p): bool => $p !== '')
                        ->implode(' | ')
                );

                if (isset($stockLookup[$lookupKey])) {
                    $resolved = $stockLookup[$lookupKey];
                    $resolved['quantity'] = $quantity;
                    $normalized[] = $resolved;

                    continue;
                }

                $finalLabel = $label !== ''
                    ? $label
                    : collect([Str::upper($name), $category, $size])->filter(fn (string $p): bool => $p !== '')->implode(' | ');

                $normalized[] = [
                    'id' => trim((string) ($med['id'] ?? $finalLabel)) ?: $finalLabel,
                    'label' => $finalLabel,
                    'name' => $name !== '' ? $name : $finalLabel,
                    'category' => $category,
                    'size' => $size,
                    'quantity' => $quantity,
                ];

                continue;
            }

            if (is_string($med) && trim($med) !== '') {
                $trimmed = trim($med);
                $parts = array_values(array_filter(array_map('trim', explode('|', $trimmed)), fn (string $p): bool => $p !== ''));
                $lookupKey = Str::upper(implode(' | ', $parts));

                if (isset($stockLookup[$lookupKey])) {
                    $normalized[] = $stockLookup[$lookupKey];
                } else {
                    $normalized[] = [
                        'id' => $trimmed,
                        'label' => $trimmed,
                        'name' => $parts[0] ?? $trimmed,
                        'category' => $parts[1] ?? '',
                        'size' => $parts[2] ?? '',
                        'quantity' => 1,
                    ];
                }
            }
        }

        return $normalized;
    }

    /**
     * Load all pending medicine bookings (across all days, oldest first) for the Booking Desk tab.
     *
     * @return list<array<string, mixed>>
     */
    public function pendingDeskBookings(int $limit = 100): array
    {
        $bookings = MedicineBooking::query()
            ->where('status', MedicineBooking::STATUS_PENDING)
            ->with([
                'patient:id,parent_id,name,email,phone,country_calling_code,date_of_birth,gender,marital_status,city,address',
                'patient.parent:id,name,phone,country_calling_code,city,address',
                'bookedByPatient:id,name',
                'bookedByUser:id,name',
                'fulfilledByUser:id,name',
                'courierParcel:id,parcel_status,payment_status',
            ])
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $balanceTotals = $this->balancePaymentService->patientBalanceTotals(
            $bookings->pluck('patient_id')->filter()->all(),
        );

        return $bookings
            ->map(function (MedicineBooking $booking) use ($balanceTotals): array {
                $patientBalance = $booking->patient_id !== null
                    ? ($balanceTotals[(int) $booking->patient_id] ?? null)
                    : null;

                return $this->transformBooking($booking, false, $patientBalance);
            })
            ->values()
            ->all();
    }

    /**
     * Transform a MedicineBooking model for the Admin Vue workspaces and Booking Desk popup.
     *
     * @param  array{total_due: float, due_count: int}|null  $patientBalance
     * @return array<string, mixed>
     */
    public function transformBooking(
        MedicineBooking $booking,
        bool $detailed = false,
        ?array $patientBalance = null,
    ): array {
        $patient = $booking->patient;
        $fallbackAddress = collect([
            $patient?->effectiveAddress(),
            $patient?->effectiveCity(),
        ])->filter(fn ($v) => filled($v))->unique()->implode(', ');

        $createdClinicTime = $booking->created_at?->timezone(BookingSetting::CLINIC_TIMEZONE);
        $clinicNow = BookingSetting::clinicNow();

        $waitingMinutes = $createdClinicTime !== null
            ? max(0, (int) $createdClinicTime->diffInMinutes($clinicNow, false))
            : 0;
        $waitingHours = (int) floor($waitingMinutes / 60);
        $isOverdue24h = $waitingHours >= 24;

        if ($createdClinicTime === null) {
            $waitingLabel = null;
        } elseif ($waitingMinutes < 1) {
            $waitingLabel = 'Just now';
        } elseif ($waitingMinutes < 60) {
            $waitingLabel = "{$waitingMinutes}m ago";
        } elseif ($waitingHours < 24) {
            $waitingLabel = "{$waitingHours}h ago";
        } else {
            $waitingDays = (int) floor($waitingHours / 24);
            $waitingLabel = "{$waitingDays}d ago";
        }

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
            'dateOfBirth' => $patient?->date_of_birth?->toDateString(),
            'phone' => $patient?->effectivePhone(),
            'email' => $patient?->email,
            'city' => $patient?->effectiveCity(),
            'address' => $patient?->effectiveAddress(),
            'fulfillmentType' => $booking->fulfillment_type,
            'fulfillmentLabel' => $booking->fulfillmentTypeLabel(),
            'improvementPercentage' => $booking->improvement_percentage,
            'status' => $booking->status,
            'statusLabel' => $booking->statusLabel(),
            'deliveryAddress' => filled($booking->delivery_address) ? $booking->delivery_address : ($fallbackAddress !== '' ? $fallbackAddress : null),
            'requestedDays' => $booking->requested_days,
            'chiefComplaint' => $booking->chief_complaint,
            'complaints' => $booking->complaints,
            'daysPrescription' => $booking->days_prescription,
            'followUpDate' => $booking->follow_up_date?->toDateString(),
            'followUpDateLabel' => $booking->follow_up_date?->format('d M Y'),
            'followUpReminderBlocked' => (bool) $booking->follow_up_reminder_blocked,
            'amount' => $booking->amount !== null ? (string) $booking->amount : null,
            'paidAmount' => $booking->collectedAmount(),
            'balanceDue' => $booking->balanceDue(),
            'paymentType' => $booking->payment_type,
            'paymentStatus' => $booking->payment_status,
            'patientBalanceDue' => $patientBalance['total_due'] ?? 0.0,
            'patientBalanceCount' => $patientBalance['due_count'] ?? 0,
            'stockDeducted' => (bool) $booking->stock_deducted,
            'medicinesCount' => count($medicines),
            'courierParcelId' => $booking->courier_parcel_id,
            'courierParcelStatus' => $booking->courierParcel?->parcel_status
                ? Str::headline((string) $booking->courierParcel->parcel_status)
                : null,
            'bookedByLabel' => $booking->bookedByPatient
                ? "Online by {$booking->bookedByPatient->name}"
                : ($booking->bookedByUser ? "Desk by {$booking->bookedByUser->name}" : 'Online'),
            'fulfilledByName' => $booking->fulfilledByUser?->name,
            'createdDateIso' => $createdClinicTime?->toDateString(),
            'createdDateLabel' => $createdClinicTime?->format('d M Y'),
            'createdTimeLabel' => $createdClinicTime?->format('g:i A'),
            'createdAtLabel' => $createdClinicTime?->format('d M Y, g:i A'),
            'fulfilledAtLabel' => $booking->fulfilled_at?->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y, g:i A'),
            'waitingHours' => $waitingHours,
            'waitingLabel' => $waitingLabel,
            'isOverdue24h' => $isOverdue24h,
        ];

        if ($detailed) {
            $data['medicines'] = $medicines;
            $data['medicationInstructions'] = $booking->medication_instructions;
            $data['staffNotes'] = $booking->staff_notes;
        }

        return $data;
    }
}
