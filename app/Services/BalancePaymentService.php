<?php

namespace App\Services;

use App\Events\MedicineBookingUpdated;
use App\Events\QueueUpdated;
use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\CourierParcel;
use App\Models\MedicineBooking;
use App\Models\Patient;
use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BalancePaymentService
{
    /**
     * Resolve payment columns & transaction delta when recording payment at Medicine Tracking counter.
     *
     * @return array{
     *     payment_type: string,
     *     paid_amount: float,
     *     payment_status: string,
     *     payment_settled_at: Carbon|null,
     *     transaction_amount: float,
     *     transaction_method: string|null,
     * }
     */
    public function resolveCounterPayment(
        float $totalAmount,
        string $paymentType,
        ?float $paidNow,
        ?string $receivedMethod,
        float $previouslyPaid = 0.0,
    ): array {
        $total = round(max(0.0, $totalAmount), 2);
        $trimmedType = trim($paymentType);
        $lowerType = Str::lower($trimmedType);

        if ($lowerType === 'not applicable') {
            return [
                'payment_type' => 'Not Applicable',
                'paid_amount' => 0.0,
                'payment_status' => 'paid',
                'payment_settled_at' => now(),
                'transaction_amount' => 0.0,
                'transaction_method' => null,
            ];
        }

        if (in_array($lowerType, ['balance', 'unpaid'], true)) {
            $paidInput = $paidNow !== null ? round(max(0.0, $paidNow), 2) : 0.0;
            $effectivePaid = round(max($previouslyPaid, $paidInput), 2);

            if ($total <= 0.0) {
                return [
                    'payment_type' => 'Balance',
                    'paid_amount' => 0.0,
                    'payment_status' => 'paid',
                    'payment_settled_at' => now(),
                    'transaction_amount' => 0.0,
                    'transaction_method' => null,
                ];
            }

            if ($effectivePaid >= $total - 0.001) {
                $method = filled($receivedMethod) ? trim((string) $receivedMethod) : 'Cash';
                $delta = round(max(0.0, $total - $previouslyPaid), 2);

                return [
                    'payment_type' => $method,
                    'paid_amount' => $total,
                    'payment_status' => 'paid',
                    'payment_settled_at' => now(),
                    'transaction_amount' => $delta,
                    'transaction_method' => $delta > 0.0 ? $method : null,
                ];
            }

            if ($effectivePaid > 0.0) {
                $method = filled($receivedMethod) ? trim((string) $receivedMethod) : 'Cash';
                $delta = round(max(0.0, $effectivePaid - $previouslyPaid), 2);

                return [
                    'payment_type' => 'Balance',
                    'paid_amount' => $effectivePaid,
                    'payment_status' => 'partial',
                    'payment_settled_at' => null,
                    'transaction_amount' => $delta,
                    'transaction_method' => $delta > 0.0 ? $method : null,
                ];
            }

            return [
                'payment_type' => 'Balance',
                'paid_amount' => 0.0,
                'payment_status' => 'unpaid',
                'payment_settled_at' => null,
                'transaction_amount' => 0.0,
                'transaction_method' => null,
            ];
        }

        $delta = round(max(0.0, $total - $previouslyPaid), 2);

        return [
            'payment_type' => $trimmedType !== '' ? $trimmedType : 'Cash',
            'paid_amount' => $total,
            'payment_status' => 'paid',
            'payment_settled_at' => now(),
            'transaction_amount' => $delta,
            'transaction_method' => $delta > 0.0 ? ($trimmedType !== '' ? $trimmedType : 'Cash') : null,
        ];
    }

    /**
     * Log an initial/counter payment transaction when a positive amount is collected.
     */
    public function logTransaction(
        ?int $patientId,
        string $source,
        int $recordId,
        float $amount,
        string $paymentMethod,
        User $staff,
        string $kind = PaymentTransaction::KIND_INITIAL,
        ?string $notes = null,
    ): ?PaymentTransaction {
        $rounded = round($amount, 2);

        if ($rounded <= 0.0) {
            return null;
        }

        return PaymentTransaction::query()->create([
            'patient_id' => $patientId,
            'payable_type' => $source,
            'payable_id' => $recordId,
            'amount' => $rounded,
            'payment_method' => trim($paymentMethod) !== '' ? trim($paymentMethod) : 'Cash',
            'kind' => $kind,
            'notes' => filled($notes) ? trim((string) $notes) : null,
            'collected_by_user_id' => $staff->id,
            'collected_at' => now(),
        ]);
    }

    /**
     * Reconcile payment_status and payment_type after a bill's total amount is edited.
     *
     * @return array{paid_amount: float, payment_status: string, payment_type: string, payment_settled_at: Carbon|null}|null
     */
    public function reconcileEditedAmount(
        Appointment|MedicineBooking $record,
        float $newAmount,
    ): ?array {
        if ($record->paid_amount === null || $record->isPaymentWaived()) {
            return null;
        }

        $total = round(max(0.0, $newAmount), 2);
        $paid = round(max(0.0, (float) $record->paid_amount), 2);

        if ($total <= 0.0 || $paid >= $total - 0.001) {
            return [
                'paid_amount' => min($paid, $total),
                'payment_status' => 'paid',
                'payment_type' => Str::lower((string) ($record->payment_type ?? '')) === 'balance'
                    ? 'Cash'
                    : (string) ($record->payment_type ?: 'Cash'),
                'payment_settled_at' => $record->payment_settled_at ?? now(),
            ];
        }

        return [
            'paid_amount' => $paid,
            'payment_status' => $paid > 0.0 ? 'partial' : 'unpaid',
            'payment_type' => 'Balance',
            'payment_settled_at' => null,
        ];
    }

    /**
     * Collect full or partial balance payment against an appointment, medicine booking, or courier parcel.
     *
     * @return array<string, mixed>
     */
    public function settleBalance(
        string $source,
        int $recordId,
        float $amount,
        string $paymentMethod,
        User $staff,
        ?string $notes = null,
    ): array {
        $collectAmount = round($amount, 2);

        if ($collectAmount <= 0.0) {
            throw ValidationException::withMessages([
                'amount' => 'Collection amount must be greater than ₹0.',
            ]);
        }

        return DB::transaction(function () use ($source, $recordId, $collectAmount, $paymentMethod, $staff, $notes): array {
            $record = match ($source) {
                PaymentTransaction::SOURCE_APPOINTMENT => Appointment::query()->lockForUpdate()->findOrFail($recordId),
                PaymentTransaction::SOURCE_MEDICINE_BOOKING => MedicineBooking::query()->with('patient:id,name,parent_id')->lockForUpdate()->findOrFail($recordId),
                PaymentTransaction::SOURCE_COURIER_PARCEL => CourierParcel::query()->lockForUpdate()->findOrFail($recordId),
                default => throw ValidationException::withMessages([
                    'source' => 'Unsupported billing record type.',
                ]),
            };

            if ($record instanceof MedicineBooking && $record->status === MedicineBooking::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'amount' => 'Cannot collect balance on a cancelled medicine booking.',
                ]);
            }

            if ($record->isPaymentWaived()) {
                throw ValidationException::withMessages([
                    'amount' => 'Cannot collect balance on a waived (Not Applicable) bill.',
                ]);
            }

            $total = round(max(0.0, (float) ($record->amount ?? 0)), 2);
            $alreadyPaid = $record->collectedAmount();
            $remaining = $record->balanceDue();

            if ($remaining <= 0.0) {
                throw ValidationException::withMessages([
                    'amount' => 'This bill has no pending balance left to collect.',
                ]);
            }

            if ($collectAmount > $remaining + 0.001) {
                $formattedRemaining = number_format($remaining, 2, '.', '');

                throw ValidationException::withMessages([
                    'amount' => "Amount cannot exceed the remaining balance of ₹{$formattedRemaining}.",
                ]);
            }

            $appliedAmount = min($collectAmount, $remaining);
            $newPaid = round($alreadyPaid + $appliedAmount, 2);
            $isFullySettled = $newPaid >= $total - 0.001;

            if ($isFullySettled) {
                $newPaid = $total;
            }

            $newStatus = $isFullySettled ? 'paid' : 'partial';
            $newPaymentType = $isFullySettled ? $paymentMethod : 'Balance';
            $settledAt = $isFullySettled ? now() : null;

            $record->update([
                'paid_amount' => $newPaid,
                'payment_status' => $newStatus,
                'payment_type' => $newPaymentType,
                'payment_settled_at' => $settledAt,
            ]);

            $transaction = $this->logTransaction(
                patientId: $record->patient_id ? (int) $record->patient_id : null,
                source: $source,
                recordId: $record->id,
                amount: $appliedAmount,
                paymentMethod: $paymentMethod,
                staff: $staff,
                kind: PaymentTransaction::KIND_SETTLEMENT,
                notes: $notes,
            );

            // Bidirectional sync between linked MedicineBooking and CourierParcel
            if ($record instanceof MedicineBooking && $record->courier_parcel_id !== null) {
                $linkedParcel = CourierParcel::query()->lockForUpdate()->find($record->courier_parcel_id);
                if ($linkedParcel !== null) {
                    $linkedParcel->update([
                        'paid_amount' => $newPaid,
                        'payment_status' => $newStatus,
                        'payment_type' => $newPaymentType,
                        'payment_settled_at' => $settledAt,
                    ]);
                }
            } elseif ($record instanceof CourierParcel) {
                $linkedBookings = $this->syncParcelToLinkedMedicineBookings($record);
                foreach ($linkedBookings as $linkedBooking) {
                    DB::afterCommit(function () use ($linkedBooking): void {
                        broadcast(new MedicineBookingUpdated($linkedBooking, 'updated'));
                    });
                }
            }

            if ($record instanceof MedicineBooking) {
                $freshBooking = $record->fresh(['patient:id,name,parent_id']);
                DB::afterCommit(function () use ($freshBooking): void {
                    if ($freshBooking !== null) {
                        broadcast(new MedicineBookingUpdated($freshBooking, 'updated'));
                    }
                });
            } elseif ($record instanceof Appointment) {
                $sessionLabel = Appointment::sessionLabelForSlot($record->slot);
                DB::afterCommit(function () use ($sessionLabel): void {
                    broadcast(new QueueUpdated($sessionLabel, affectsPublicQueue: false, affectsBooking: false))->toOthers();
                });
            }

            $newRemaining = round(max(0.0, $total - $newPaid), 2);

            return [
                'source' => $source,
                'recordId' => $record->id,
                'patientId' => $record->patient_id ? (int) $record->patient_id : null,
                'totalAmount' => $total,
                'paidAmount' => $newPaid,
                'balanceDue' => $newRemaining,
                'paymentStatus' => $newStatus,
                'paymentType' => $newPaymentType,
                'collectedNow' => $appliedAmount,
                'paymentMethod' => $paymentMethod,
                'fullySettled' => $isFullySettled,
                'transactionId' => $transaction?->id,
            ];
        });
    }

    /**
     * Synchronize a CourierParcel's payment state back to any linked MedicineBooking rows.
     *
     * @return Collection<int, MedicineBooking>
     */
    public function syncParcelToLinkedMedicineBookings(CourierParcel $parcel): Collection
    {
        $linkedBookings = MedicineBooking::query()
            ->with('patient:id,name,parent_id')
            ->where('courier_parcel_id', $parcel->id)
            ->lockForUpdate()
            ->get();

        if ($linkedBookings->isEmpty()) {
            return collect();
        }

        $parcelPaid = $parcel->collectedAmount();
        $parcelTotal = round(max(0.0, (float) ($parcel->amount ?? 0)), 2);
        $parcelStatus = $parcel->payment_status === 'paid'
            ? MedicineBooking::PAYMENT_STATUS_PAID
            : ($parcelPaid > 0.0 && $parcelPaid < $parcelTotal
                ? MedicineBooking::PAYMENT_STATUS_PARTIAL
                : MedicineBooking::PAYMENT_STATUS_UNPAID);

        $updated = collect();

        foreach ($linkedBookings as $booking) {
            $nextPaymentType = $parcelStatus === MedicineBooking::PAYMENT_STATUS_PAID
                ? ($parcel->payment_type ?: (Str::lower((string) ($booking->payment_type ?? '')) === 'balance' ? 'Cash' : ($booking->payment_type ?: 'Cash')))
                : 'Balance';

            $booking->update([
                'amount' => $parcel->amount,
                'paid_amount' => $parcelPaid,
                'payment_status' => $parcelStatus,
                'payment_type' => $nextPaymentType,
                'payment_settled_at' => $parcelStatus === MedicineBooking::PAYMENT_STATUS_PAID
                    ? ($parcel->payment_settled_at ?? now())
                    : null,
            ]);

            $updated->push($booking->fresh('patient:id,name,parent_id'));
        }

        return $updated->filter()->values();
    }

    /**
     * Batch-compute outstanding balance totals and counts for a list of patient IDs (3 indexed queries, zero N+1).
     *
     * Excludes CourierParcels already linked to a MedicineBooking to prevent double-counting.
     *
     * @param  array<int, int>|Collection<int, int>  $patientIds
     * @return array<int, array{total_due: float, due_count: int}>
     */
    public function patientBalanceTotals(array|Collection $patientIds): array
    {
        $ids = collect($patientIds)
            ->filter(fn ($id): bool => is_numeric($id) && (int) $id > 0)
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return [];
        }

        $totals = [];

        $addDue = function (int $patientId, float $due) use (&$totals): void {
            if ($due <= 0.0) {
                return;
            }

            if (! isset($totals[$patientId])) {
                $totals[$patientId] = ['total_due' => 0.0, 'due_count' => 0];
            }

            $totals[$patientId]['total_due'] = round($totals[$patientId]['total_due'] + $due, 2);
            $totals[$patientId]['due_count'] += 1;
        };

        Appointment::query()
            ->select(['id', 'patient_id', 'amount', 'paid_amount', 'payment_type', 'payment_status'])
            ->whereIn('patient_id', $ids)
            ->withPendingBalance()
            ->chunkById(500, function (Collection $appointments) use ($addDue): void {
                foreach ($appointments as $apt) {
                    if ($apt->patient_id !== null) {
                        $addDue((int) $apt->patient_id, $apt->balanceDue());
                    }
                }
            });

        MedicineBooking::query()
            ->select(['id', 'patient_id', 'status', 'amount', 'paid_amount', 'payment_type', 'payment_status'])
            ->whereIn('patient_id', $ids)
            ->withPendingBalance()
            ->chunkById(500, function (Collection $bookings) use ($addDue): void {
                foreach ($bookings as $booking) {
                    if ($booking->patient_id !== null) {
                        $addDue((int) $booking->patient_id, $booking->balanceDue());
                    }
                }
            });

        CourierParcel::query()
            ->select(['id', 'patient_id', 'amount', 'paid_amount', 'payment_type', 'payment_status'])
            ->whereIn('patient_id', $ids)
            ->standalone()
            ->withPendingBalance()
            ->chunkById(500, function (Collection $parcels) use ($addDue): void {
                foreach ($parcels as $parcel) {
                    if ($parcel->patient_id !== null) {
                        $addDue((int) $parcel->patient_id, $parcel->balanceDue());
                    }
                }
            });

        return $totals;
    }

    /**
     * Compute clinic-wide pending balance totals across Appointments, Medicine Bookings, and standalone Parcels.
     *
     * @return array{total_due: float, due_count: int, patient_ids: list<int>}
     */
    public function clinicPendingBalanceSummary(): array
    {
        $totalDue = 0.0;
        $dueCount = 0;
        $patientIds = [];

        $record = function (?int $patientId, float $due) use (&$totalDue, &$dueCount, &$patientIds): void {
            if ($due <= 0.0) {
                return;
            }

            $totalDue = round($totalDue + $due, 2);
            $dueCount += 1;

            if ($patientId !== null) {
                $patientIds[$patientId] = $patientId;
            }
        };

        Appointment::query()
            ->select(['id', 'patient_id', 'amount', 'paid_amount', 'payment_type', 'payment_status'])
            ->withPendingBalance()
            ->chunkById(500, function (Collection $appointments) use ($record): void {
                foreach ($appointments as $apt) {
                    $record($apt->patient_id !== null ? (int) $apt->patient_id : null, $apt->balanceDue());
                }
            });

        MedicineBooking::query()
            ->select(['id', 'patient_id', 'status', 'amount', 'paid_amount', 'payment_type', 'payment_status'])
            ->withPendingBalance()
            ->chunkById(500, function (Collection $bookings) use ($record): void {
                foreach ($bookings as $booking) {
                    $record($booking->patient_id !== null ? (int) $booking->patient_id : null, $booking->balanceDue());
                }
            });

        CourierParcel::query()
            ->select(['id', 'patient_id', 'amount', 'paid_amount', 'payment_type', 'payment_status'])
            ->standalone()
            ->withPendingBalance()
            ->chunkById(500, function (Collection $parcels) use ($record): void {
                foreach ($parcels as $parcel) {
                    $record($parcel->patient_id !== null ? (int) $parcel->patient_id : null, $parcel->balanceDue());
                }
            });

        return [
            'total_due' => $totalDue,
            'due_count' => $dueCount,
            'patient_ids' => array_values($patientIds),
        ];
    }

    /**
     * Build the full itemized pending balance ledger and recent transactions for a single patient.
     *
     * @return array<string, mixed>
     */
    public function patientBalanceLedger(Patient $patient): array
    {
        $patient->loadMissing('parent:id,name,phone,country_calling_code');

        $transactionsByKey = PaymentTransaction::query()
            ->with('collectedBy:id,name')
            ->where('patient_id', $patient->id)
            ->orderByDesc('collected_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->groupBy(fn (PaymentTransaction $tx): string => "{$tx->payable_type}:{$tx->payable_id}");

        $formatTx = fn (PaymentTransaction $tx): array => [
            'id' => $tx->id,
            'amount' => round((float) $tx->amount, 2),
            'paymentMethod' => $tx->payment_method,
            'kind' => $tx->kind,
            'notes' => $tx->notes,
            'collectedBy' => $tx->collectedBy?->name,
            'collectedAtLabel' => $tx->collected_at?->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y, h:i A'),
        ];

        $items = collect();

        Appointment::query()
            ->where('patient_id', $patient->id)
            ->where(function ($query): void {
                $query
                    ->where(function ($tracked): void {
                        $tracked
                            ->whereNotNull('paid_amount')
                            ->where('payment_status', '!=', 'paid');
                    })
                    ->orWhere(function ($legacy): void {
                        $legacy
                            ->whereNull('paid_amount')
                            ->whereRaw("LOWER(COALESCE(payment_type, '')) IN ('balance', 'unpaid')");
                    });
            })
            ->orderByDesc('appointment_date')
            ->orderByDesc('id')
            ->get()
            ->each(function (Appointment $apt) use (&$items, $transactionsByKey, $formatTx): void {
                $due = $apt->balanceDue();
                if ($due <= 0.0) {
                    return;
                }

                $txs = $transactionsByKey->get(PaymentTransaction::SOURCE_APPOINTMENT.':'.$apt->id, collect())
                    ->map($formatTx)
                    ->values()
                    ->all();

                $items->push([
                    'key' => "appointment-{$apt->id}",
                    'source' => PaymentTransaction::SOURCE_APPOINTMENT,
                    'sourceLabel' => 'Appointment',
                    'recordId' => $apt->id,
                    'title' => 'Token #'.($apt->appointment_number ?: str_pad((string) $apt->appointment_order, 2, '0', STR_PAD_LEFT)),
                    'subtitle' => Appointment::sessionLabelForSlot($apt->slot).' · '.($apt->appointment_type ?: 'Visit'),
                    'date' => $apt->appointment_date?->toDateString(),
                    'dateLabel' => $apt->appointment_date?->format('d M Y') ?? '—',
                    'totalAmount' => round((float) ($apt->amount ?? 0), 2),
                    'paidAmount' => $apt->collectedAmount(),
                    'balanceDue' => $due,
                    'paymentStatus' => $apt->effectivePaymentStatus(),
                    'paymentType' => $apt->payment_type ?: 'Balance',
                    'transactions' => $txs,
                ]);
            });

        MedicineBooking::query()
            ->where('patient_id', $patient->id)
            ->whereIn('status', MedicineBooking::STOCK_DEDUCTED_STATUSES)
            ->where('payment_status', '!=', MedicineBooking::PAYMENT_STATUS_PAID)
            ->orderByDesc('fulfilled_at')
            ->orderByDesc('id')
            ->get()
            ->each(function (MedicineBooking $booking) use (&$items, $transactionsByKey, $formatTx): void {
                $due = $booking->balanceDue();
                if ($due <= 0.0) {
                    return;
                }

                $txs = $transactionsByKey->get(PaymentTransaction::SOURCE_MEDICINE_BOOKING.':'.$booking->id, collect())
                    ->map($formatTx)
                    ->values()
                    ->all();

                $date = $booking->fulfilled_at ?? $booking->created_at;

                $items->push([
                    'key' => "medicine_booking-{$booking->id}",
                    'source' => PaymentTransaction::SOURCE_MEDICINE_BOOKING,
                    'sourceLabel' => 'Medicine Booking',
                    'recordId' => $booking->id,
                    'title' => "Request #MB-{$booking->id}",
                    'subtitle' => $booking->fulfillmentTypeLabel().' · '.$booking->statusLabel(),
                    'date' => $date?->timezone(BookingSetting::CLINIC_TIMEZONE)->toDateString(),
                    'dateLabel' => $date?->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y') ?? '—',
                    'totalAmount' => round((float) ($booking->amount ?? 0), 2),
                    'paidAmount' => $booking->collectedAmount(),
                    'balanceDue' => $due,
                    'paymentStatus' => $booking->payment_status ?: 'unpaid',
                    'paymentType' => $booking->payment_type ?: 'Balance',
                    'transactions' => $txs,
                ]);
            });

        CourierParcel::query()
            ->where('patient_id', $patient->id)
            ->where('payment_status', '!=', 'paid')
            ->whereNotExists(function ($sub): void {
                $sub->selectRaw('1')
                    ->from('medicine_bookings')
                    ->whereColumn('medicine_bookings.courier_parcel_id', 'courier_parcels.id');
            })
            ->orderByDesc('parcel_date')
            ->orderByDesc('id')
            ->get()
            ->each(function (CourierParcel $parcel) use (&$items, $transactionsByKey, $formatTx): void {
                $due = $parcel->balanceDue();
                if ($due <= 0.0) {
                    return;
                }

                $txs = $transactionsByKey->get(PaymentTransaction::SOURCE_COURIER_PARCEL.':'.$parcel->id, collect())
                    ->map($formatTx)
                    ->values()
                    ->all();

                $items->push([
                    'key' => "courier_parcel-{$parcel->id}",
                    'source' => PaymentTransaction::SOURCE_COURIER_PARCEL,
                    'sourceLabel' => 'Courier Parcel',
                    'recordId' => $parcel->id,
                    'title' => "Parcel #{$parcel->id}",
                    'subtitle' => Str::headline((string) ($parcel->parcel_status ?: 'parcel')),
                    'date' => $parcel->parcel_date?->toDateString(),
                    'dateLabel' => $parcel->parcel_date?->format('d M Y') ?? '—',
                    'totalAmount' => round((float) ($parcel->amount ?? 0), 2),
                    'paidAmount' => $parcel->collectedAmount(),
                    'balanceDue' => $due,
                    'paymentStatus' => $parcel->payment_status ?: 'unpaid',
                    'paymentType' => $parcel->payment_type ?: 'Balance',
                    'transactions' => $txs,
                ]);
            });

        $sortedItems = $items
            ->sortByDesc(fn (array $item): string => ($item['date'] ?? '').'-'.str_pad((string) $item['recordId'], 10, '0', STR_PAD_LEFT))
            ->values();

        $totalDue = round((float) $sortedItems->sum('balanceDue'), 2);

        $recentTransactions = $transactionsByKey
            ->flatten(1)
            ->take(10)
            ->map($formatTx)
            ->values()
            ->all();

        return [
            'patient' => [
                'id' => $patient->id,
                'name' => $patient->name,
                'phone' => $patient->effectivePhone(),
            ],
            'totalDue' => $totalDue,
            'dueCount' => $sortedItems->count(),
            'items' => $sortedItems->all(),
            'recentTransactions' => $recentTransactions,
        ];
    }
}
