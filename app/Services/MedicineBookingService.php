<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\CourierParcel;
use App\Models\MedicineBooking;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MedicineBookingService
{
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
            $shouldDeductStock = in_array($targetStatus, MedicineBooking::STOCK_DEDUCTED_STATUSES, true);
            $wasStockDeducted = (bool) $lockedBooking->stock_deducted;

            $existingQuantities = $wasStockDeducted
                ? $this->extractDeductedQuantities($lockedBooking->parsedMedicines())
                : [];

            $consolidatedItems = $this->consolidateMedicineItems($validated['medicines'] ?? []);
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

                        if ($diff > 0 && $stock->quantity < $diff) {
                            throw ValidationException::withMessages([
                                'medicines' => "Insufficient stock for {$item['name']} ({$stock->quantity} available).",
                            ]);
                        }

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

            $paymentType = filled($validated['payment_type'] ?? null) ? trim((string) $validated['payment_type']) : null;
            $paymentStatus = (string) ($validated['payment_status'] ?? $lockedBooking->payment_status ?? 'unpaid');
            if ($paymentType !== null && in_array(Str::lower($paymentType), ['unpaid', 'balance'], true)) {
                $paymentStatus = 'unpaid';
            }

            $lockedBooking->update([
                'status' => $targetStatus,
                'medicines' => $storedMedicines,
                'days_prescription' => array_key_exists('days_prescription', $validated)
                    ? ($validated['days_prescription'] !== null ? (int) $validated['days_prescription'] : null)
                    : $lockedBooking->days_prescription,
                'follow_up_date' => array_key_exists('follow_up_date', $validated)
                    ? ($validated['follow_up_date'] ?: null)
                    : $lockedBooking->follow_up_date,
                'medication_instructions' => array_key_exists('medication_instructions', $validated)
                    ? (filled($validated['medication_instructions']) ? trim((string) $validated['medication_instructions']) : null)
                    : $lockedBooking->medication_instructions,
                'staff_notes' => array_key_exists('staff_notes', $validated)
                    ? (filled($validated['staff_notes']) ? trim((string) $validated['staff_notes']) : null)
                    : $lockedBooking->staff_notes,
                'delivery_address' => array_key_exists('delivery_address', $validated)
                    ? (filled($validated['delivery_address']) ? trim((string) $validated['delivery_address']) : null)
                    : $lockedBooking->delivery_address,
                'amount' => array_key_exists('amount', $validated) && $validated['amount'] !== null && $validated['amount'] !== ''
                    ? $validated['amount']
                    : null,
                'payment_type' => $paymentType,
                'payment_status' => $paymentStatus,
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
     * Create (or return existing) linked CourierParcel record for a courier medicine booking.
     */
    public function sendToCourierParcel(MedicineBooking $booking): CourierParcel
    {
        return DB::transaction(function () use ($booking): CourierParcel {
            /** @var MedicineBooking $lockedBooking */
            $lockedBooking = MedicineBooking::query()
                ->with(['patient.parent', 'courierParcel'])
                ->lockForUpdate()
                ->findOrFail($booking->id);

            if ($lockedBooking->courierParcel !== null) {
                return $lockedBooking->courierParcel;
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

            $parcel = CourierParcel::query()->create([
                'patient_id' => $lockedBooking->patient_id,
                'parcel_status' => $parcelStatus,
                'parcel_date' => BookingSetting::clinicToday()->toDateString(),
                'amount' => $lockedBooking->amount ?? 0,
                'payment_status' => $lockedBooking->payment_status === 'paid' ? 'paid' : 'unpaid',
                'medicines' => $medicineLabels,
                'address' => $address,
                'complaints' => $lockedBooking->complaints,
                'days_prescription' => $lockedBooking->days_prescription ?? $lockedBooking->requested_days,
                'notes' => trim(collect([
                    "Synced from Medicine Booking #{$lockedBooking->id}",
                    $lockedBooking->staff_notes,
                ])->filter(fn ($v) => filled($v))->implode(' · ')),
                'delivered_date' => $lockedBooking->status === MedicineBooking::STATUS_COMPLETED
                    ? BookingSetting::clinicToday()->toDateString()
                    : null,
                'instructions_given' => filled($lockedBooking->medication_instructions),
                'instruction_note' => $lockedBooking->medication_instructions,
            ]);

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
                    'Reason' => $apt->purpose_of_appointment,
                    'Chief Complaint' => $apt->chief_complaint,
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

                $complaintsList = filled($mb->complaints)
                    ? [['label' => 'Patient Request', 'text' => trim((string) $mb->complaints)]]
                    : [];

                return [
                    'key' => "medicine-booking-{$mb->id}",
                    'source' => 'medicine_booking',
                    'sourceId' => $mb->id,
                    'date' => $date?->toDateString(),
                    'dateLabel' => $date?->format('d M Y') ?? 'Unknown Date',
                    'badge' => "{$mb->fulfillmentTypeLabel()} · {$mb->requestTypeLabel()}",
                    'status' => $mb->statusLabel(),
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
}
