<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\ClinicSetting;
use App\Models\CourierParcel;
use App\Models\MedicineBooking;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class EarningsReportService
{
    /**
     * Build the printable earnings report payload for All Appointments.
     *
     * @return array<string, mixed>
     */
    public function appointmentsReport(Request $request): array
    {
        $range = $this->resolveDateRange($request);
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');
        $session = $request->query('session');
        $appointmentType = $request->query('appointment_type');
        $paymentType = $request->query('payment_type');
        $medicineStatus = $request->query('medicine_status');

        $query = Appointment::query()
            ->select([
                'id',
                'patient_id',
                'appointment_date',
                'appointment_order',
                'appointment_number',
                'slot',
                'appointment_type',
                'status',
                'on_hold',
                'amount',
                'paid_amount',
                'payment_type',
                'payment_status',
                'medicine_status',
                'days_prescription',
            ])
            ->with([
                'patient:id,parent_id,name,phone,country_calling_code',
                'patient.parent:id,phone,country_calling_code',
            ])
            ->dateFrom($range['dateFrom'])
            ->dateTo($range['dateTo']);

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->whereHas('patient', function ($pq) use ($search): void {
                    $pq->search($search);
                })
                    ->orWhere('appointment_number', 'like', "%{$search}%")
                    ->orWhere('diagnosis', 'like', "%{$search}%")
                    ->orWhere('chief_complaint', 'like', "%{$search}%")
                    ->orWhere('purpose_of_appointment', 'like', "%{$search}%");
            });
        }

        $normalizedSession = null;
        if (filled($session)) {
            $slot = in_array(strtoupper((string) $session), [Appointment::SLOT_MORNING, Appointment::SLOT_EVENING], true)
                ? strtoupper((string) $session)
                : Appointment::slotForSession((string) $session);
            $query->where('slot', $slot);
            $normalizedSession = Appointment::sessionLabelForSlot($slot);
        }

        if (filled($appointmentType)) {
            $query->where('appointment_type', $appointmentType);
        }

        if (filled($paymentType)) {
            if ($paymentType === 'unpaid') {
                $query->where(function ($q): void {
                    $q->whereNull('amount')
                        ->orWhere('amount', '<=', 0)
                        ->orWhere(function ($tracked): void {
                            $tracked
                                ->whereNotNull('paid_amount')
                                ->where('payment_status', '!=', 'paid');
                        })
                        ->orWhere(function ($legacy): void {
                            $legacy
                                ->whereNull('paid_amount')
                                ->whereRaw("LOWER(COALESCE(payment_type, '')) IN ('balance', 'unpaid')");
                        });
                });
            } elseif (Str::lower((string) $paymentType) === 'balance') {
                $query->where(function ($q): void {
                    $q->where(function ($tracked): void {
                        $tracked
                            ->whereNotNull('paid_amount')
                            ->where('payment_status', '!=', 'paid')
                            ->whereRaw("LOWER(COALESCE(payment_type, '')) != ?", ['not applicable']);
                    })->orWhere(function ($legacy): void {
                        $legacy
                            ->whereNull('paid_amount')
                            ->whereRaw("LOWER(COALESCE(payment_type, '')) IN ('balance', 'unpaid')");
                    });
                });
            } else {
                $query->where('payment_type', $paymentType);
            }
        }

        if (filled($medicineStatus)) {
            if ($medicineStatus === 'dispatched') {
                $query->where('medicine_status', true);
            } elseif ($medicineStatus === 'pending') {
                $query->where('medicine_status', false);
            }
        }

        if (filled($status)) {
            match ($status) {
                'complete' => $query->completed(),
                'on_hold' => $query->where('on_hold', true)->notCompleted(),
                'pending' => $query->where('on_hold', false)->notCompleted(),
                default => null,
            };
        }

        $appointments = $query
            ->orderBy('appointment_date')
            ->orderByRaw("CASE slot WHEN 'M' THEN 0 WHEN 'E' THEN 1 ELSE 2 END")
            ->orderBy('appointment_order')
            ->orderBy('id')
            ->get();

        $sessionBuckets = [
            'Morning' => $this->emptyBreakdownBucket('Morning', 'Morning Session'),
            'Evening' => $this->emptyBreakdownBucket('Evening', 'Evening Session'),
        ];

        $paymentBuckets = $this->initialPaymentBuckets();
        $uniquePatientIds = [];
        $rows = [];

        $totalBilled = 0.0;
        $totalEarned = 0.0;
        $totalBalanceDue = 0.0;
        $pendingBalanceCount = 0;
        $waivedCount = 0;
        $completedCount = 0;
        $pendingCount = 0;
        $onHoldCount = 0;

        foreach ($appointments as $appointment) {
            $patient = $appointment->patient;
            $sessionLabel = Appointment::sessionLabelForSlot($appointment->slot);
            $queueStatus = match (true) {
                Str::lower((string) $appointment->status) === 'complete' => 'complete',
                $appointment->on_hold => 'on_hold',
                default => 'pending',
            };

            if ($queueStatus === 'complete') {
                $completedCount++;
            } elseif ($queueStatus === 'on_hold') {
                $onHoldCount++;
            } else {
                $pendingCount++;
            }

            if ($appointment->patient_id !== null) {
                $uniquePatientIds[(int) $appointment->patient_id] = true;
            }

            $isWaived = $appointment->isPaymentWaived();
            if ($isWaived) {
                $waivedCount++;
                $billedAmount = 0.0;
                $earnedAmount = 0.0;
                $balanceDue = 0.0;
                $paymentStatus = 'waived';
                $paymentMethod = 'Not Applicable';
            } else {
                $billedAmount = round(max(0.0, (float) ($appointment->amount ?? 0)), 2);
                $earnedAmount = $appointment->collectedAmount();
                $balanceDue = $appointment->balanceDue();
                $paymentStatus = $appointment->effectivePaymentStatus();
                $paymentMethod = filled($appointment->payment_type)
                    ? (string) $appointment->payment_type
                    : ($earnedAmount > 0.0 ? 'Cash' : ($balanceDue > 0.0 ? 'Balance' : 'Unbilled'));
            }

            $totalBilled += $billedAmount;
            $totalEarned += $earnedAmount;
            $totalBalanceDue += $balanceDue;

            if ($balanceDue > 0.0) {
                $pendingBalanceCount++;
            }

            $this->accumulatePaymentBucket($paymentBuckets, $paymentMethod, $earnedAmount);

            $bucketKey = isset($sessionBuckets[$sessionLabel]) ? $sessionLabel : 'Morning';
            $sessionBuckets[$bucketKey]['recordsCount']++;
            if ($appointment->patient_id !== null) {
                $sessionBuckets[$bucketKey]['patientIds'][(int) $appointment->patient_id] = true;
            }
            if ($queueStatus === 'complete') {
                $sessionBuckets[$bucketKey]['completedCount']++;
            }
            $sessionBuckets[$bucketKey]['totalBilled'] += $billedAmount;
            $sessionBuckets[$bucketKey]['totalEarned'] += $earnedAmount;
            $sessionBuckets[$bucketKey]['totalBalanceDue'] += $balanceDue;

            $tokenNumber = filled($appointment->appointment_number)
                ? '#'.ltrim((string) $appointment->appointment_number, '#')
                : '#'.str_pad((string) max(1, (int) $appointment->appointment_order), 2, '0', STR_PAD_LEFT);

            $statusLabel = match ($queueStatus) {
                'complete' => 'Completed',
                'on_hold' => 'On Hold',
                default => 'Waiting',
            };

            $metaParts = [];
            if ($appointment->days_prescription) {
                $metaParts[] = "{$appointment->days_prescription}d Rx";
            }
            if ($appointment->medicine_status) {
                $metaParts[] = 'Med Dispatched';
            }

            $rows[] = [
                'id' => $appointment->id,
                'dateIso' => $appointment->appointment_date?->toDateString() ?? '',
                'dateLabel' => $appointment->appointment_date?->format('d M Y') ?? '—',
                'reference' => $tokenNumber,
                'groupLabel' => $sessionLabel,
                'groupKey' => Str::lower($sessionLabel),
                'patientId' => $patient?->id,
                'patientName' => $patient?->name ?? 'Walk-in Patient',
                'patientPhone' => $patient?->effectivePhone(),
                'typeLabel' => filled($appointment->appointment_type) ? (string) $appointment->appointment_type : 'Follow Up',
                'statusLabel' => $statusLabel,
                'statusKey' => $queueStatus,
                'paymentMethod' => $paymentMethod,
                'paymentStatus' => $paymentStatus,
                'billedAmount' => $billedAmount,
                'earnedAmount' => $earnedAmount,
                'balanceDue' => $balanceDue,
                'metaNote' => $metaParts !== [] ? implode(' · ', $metaParts) : null,
            ];
        }

        $visibleSessions = $normalizedSession !== null
            ? [$sessionBuckets[$normalizedSession]]
            : array_values($sessionBuckets);

        $activeFilters = array_values(array_filter([
            $normalizedSession !== null ? ['label' => 'Session', 'value' => "{$normalizedSession} Session"] : null,
            filled($status) ? ['label' => 'Status', 'value' => Str::headline((string) $status)] : null,
            filled($appointmentType) ? ['label' => 'Visit Type', 'value' => (string) $appointmentType] : null,
            filled($paymentType) ? ['label' => 'Payment', 'value' => Str::headline((string) $paymentType)] : null,
            filled($medicineStatus) ? ['label' => 'Medicine', 'value' => Str::headline((string) $medicineStatus)] : null,
            $search !== '' ? ['label' => 'Search', 'value' => $search] : null,
        ]));

        return [
            'reportType' => 'appointments',
            'title' => 'Appointments Earnings Report',
            'badge' => 'APPOINTMENTS EARNINGS REPORT',
            'subtitle' => 'Patient visit collections with Morning & Evening session breakdown',
            'recordSingular' => 'Appointment',
            'recordPlural' => 'Appointments',
            'referenceColumnLabel' => 'Token / Session',
            'detailColumnLabel' => 'Visit Type & Status',
            'completedLabel' => 'Completed',
            'pendingLabel' => 'Waiting',
            'secondaryLabel' => 'On Hold',
            'dateRange' => $range,
            'generatedAtLabel' => $this->generatedAtLabel(),
            'clinic' => $this->clinicPayload(),
            'summary' => [
                'totalRecords' => count($rows),
                'uniquePatients' => count($uniquePatientIds),
                'completedCount' => $completedCount,
                'pendingCount' => $pendingCount,
                'secondaryCount' => $onHoldCount,
                'totalBilled' => round($totalBilled, 2),
                'totalEarned' => round($totalEarned, 2),
                'totalBalanceDue' => round($totalBalanceDue, 2),
                'pendingBalanceCount' => $pendingBalanceCount,
                'waivedCount' => $waivedCount,
            ],
            'breakdownTitle' => 'Session-Wise Earnings Breakdown',
            'breakdownColumnLabel' => 'Session',
            'breakdownCompletedLabel' => 'Completed',
            'breakdowns' => $this->finalizeBreakdowns($visibleSessions),
            'paymentBreakdown' => $this->finalizePaymentBuckets($paymentBuckets),
            'rows' => $rows,
            'activeFilters' => $activeFilters,
            'filters' => [
                'date_from' => $range['dateFrom'],
                'date_to' => $range['dateTo'],
                'session' => $normalizedSession,
                'status' => filled($status) ? (string) $status : null,
                'appointment_type' => filled($appointmentType) ? (string) $appointmentType : null,
                'payment_type' => filled($paymentType) ? (string) $paymentType : null,
                'medicine_status' => filled($medicineStatus) ? (string) $medicineStatus : null,
                'search' => $search !== '' ? $search : null,
            ],
        ];
    }

    /**
     * Build the printable earnings report payload for Courier Parcels.
     *
     * @return array<string, mixed>
     */
    public function courierParcelsReport(Request $request): array
    {
        $range = $this->resolveDateRange($request);
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');
        $paymentStatus = $request->query('payment_status');

        $query = CourierParcel::query()
            ->select([
                'id',
                'patient_id',
                'parcel_status',
                'parcel_date',
                'delivered_date',
                'amount',
                'paid_amount',
                'payment_type',
                'payment_status',
                'medicines',
                'days_prescription',
                'notes',
            ])
            ->with([
                'patient:id,parent_id,name,phone,country_calling_code',
                'patient.parent:id,phone,country_calling_code',
            ]);

        if ($query->getConnection()->getDriverName() === 'sqlite') {
            $query->whereDate('parcel_date', '>=', $range['dateFrom'])
                ->whereDate('parcel_date', '<=', $range['dateTo']);
        } else {
            $query->where('parcel_date', '>=', $range['dateFrom'])
                ->where('parcel_date', '<=', $range['dateTo']);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->whereHas('patient', function ($qp) use ($search): void {
                    $qp->search($search);
                })
                    ->orWhere('complaints', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        if (filled($status)) {
            $query->where('parcel_status', $status);
        }

        if (filled($paymentStatus)) {
            if ($paymentStatus === 'unpaid') {
                $query->where('payment_status', '!=', 'paid');
            } else {
                $query->where('payment_status', $paymentStatus);
            }
        }

        $parcels = $query
            ->orderBy('parcel_date')
            ->orderBy('id')
            ->get();

        $statusLabels = [
            'order_received' => 'Order Received',
            'packed' => 'Packed',
            'dispatched' => 'Dispatched',
            'in_transit' => 'In Transit',
            'delivered' => 'Delivered',
            'returned' => 'Returned',
        ];

        $statusBuckets = [];
        foreach ($statusLabels as $key => $label) {
            $statusBuckets[$key] = $this->emptyBreakdownBucket($key, $label);
        }

        $paymentBuckets = $this->initialPaymentBuckets();
        $uniquePatientIds = [];
        $rows = [];

        $totalBilled = 0.0;
        $totalEarned = 0.0;
        $totalBalanceDue = 0.0;
        $pendingBalanceCount = 0;
        $waivedCount = 0;
        $deliveredCount = 0;
        $inProgressCount = 0;
        $returnedCount = 0;

        foreach ($parcels as $parcel) {
            $patient = $parcel->patient;
            $parcelStatusKey = (string) ($parcel->parcel_status ?: 'order_received');
            $parcelStatusLabel = $statusLabels[$parcelStatusKey] ?? Str::headline($parcelStatusKey);

            if ($parcelStatusKey === 'delivered') {
                $deliveredCount++;
            } elseif ($parcelStatusKey === 'returned') {
                $returnedCount++;
            } else {
                $inProgressCount++;
            }

            if ($parcel->patient_id !== null) {
                $uniquePatientIds[(int) $parcel->patient_id] = true;
            }

            $isWaived = $parcel->isPaymentWaived();
            if ($isWaived) {
                $waivedCount++;
                $billedAmount = 0.0;
                $earnedAmount = 0.0;
                $balanceDue = 0.0;
                $rowPaymentStatus = 'waived';
                $paymentMethod = 'Not Applicable';
            } else {
                $billedAmount = round(max(0.0, (float) ($parcel->amount ?? 0)), 2);
                $earnedAmount = $parcel->collectedAmount();
                $balanceDue = $parcel->balanceDue();

                if ($billedAmount <= 0.0) {
                    $rowPaymentStatus = 'unpaid';
                } elseif ($balanceDue <= 0.0) {
                    $rowPaymentStatus = 'paid';
                } else {
                    $rowPaymentStatus = $earnedAmount > 0.0 ? 'partial' : 'unpaid';
                }

                $paymentMethod = filled($parcel->payment_type)
                    ? (string) $parcel->payment_type
                    : ($earnedAmount > 0.0 ? 'Cash' : ($balanceDue > 0.0 ? 'Balance' : 'Unbilled'));
            }

            $totalBilled += $billedAmount;
            $totalEarned += $earnedAmount;
            $totalBalanceDue += $balanceDue;

            if ($balanceDue > 0.0) {
                $pendingBalanceCount++;
            }

            $this->accumulatePaymentBucket($paymentBuckets, $paymentMethod, $earnedAmount);

            if (! isset($statusBuckets[$parcelStatusKey])) {
                $statusBuckets[$parcelStatusKey] = $this->emptyBreakdownBucket($parcelStatusKey, $parcelStatusLabel);
            }

            $statusBuckets[$parcelStatusKey]['recordsCount']++;
            if ($parcel->patient_id !== null) {
                $statusBuckets[$parcelStatusKey]['patientIds'][(int) $parcel->patient_id] = true;
            }
            if ($rowPaymentStatus === 'paid' || $rowPaymentStatus === 'waived') {
                $statusBuckets[$parcelStatusKey]['completedCount']++;
            }
            $statusBuckets[$parcelStatusKey]['totalBilled'] += $billedAmount;
            $statusBuckets[$parcelStatusKey]['totalEarned'] += $earnedAmount;
            $statusBuckets[$parcelStatusKey]['totalBalanceDue'] += $balanceDue;

            $medicineCount = is_array($parcel->medicines) ? count($parcel->medicines) : 0;
            $typeParts = [];
            if ($parcel->days_prescription) {
                $typeParts[] = "{$parcel->days_prescription}d Rx";
            }
            if ($medicineCount > 0) {
                $typeParts[] = $medicineCount.' '.Str::plural('Med', $medicineCount);
            }

            $metaParts = [];
            if ($parcel->delivered_date !== null) {
                $metaParts[] = 'Delivered '.$parcel->delivered_date->format('d M Y');
            }
            if (filled($parcel->notes)) {
                $metaParts[] = Str::limit(trim((string) $parcel->notes), 48);
            }

            $rows[] = [
                'id' => $parcel->id,
                'dateIso' => $parcel->parcel_date?->toDateString() ?? '',
                'dateLabel' => $parcel->parcel_date?->format('d M Y') ?? '—',
                'reference' => "#CP-{$parcel->id}",
                'groupLabel' => $parcelStatusLabel,
                'groupKey' => $parcelStatusKey,
                'patientId' => $patient?->id,
                'patientName' => $patient?->name ?? 'N/A',
                'patientPhone' => $patient?->effectivePhone(),
                'typeLabel' => $typeParts !== [] ? implode(' · ', $typeParts) : 'Courier Parcel',
                'statusLabel' => $parcelStatusLabel,
                'statusKey' => $parcelStatusKey === 'delivered' ? 'complete' : ($parcelStatusKey === 'returned' ? 'on_hold' : 'pending'),
                'paymentMethod' => $paymentMethod,
                'paymentStatus' => $rowPaymentStatus,
                'billedAmount' => $billedAmount,
                'earnedAmount' => $earnedAmount,
                'balanceDue' => $balanceDue,
                'metaNote' => $metaParts !== [] ? implode(' · ', $metaParts) : null,
            ];
        }

        $nonEmptyStatuses = array_values(array_filter(
            $statusBuckets,
            static fn (array $bucket): bool => $bucket['recordsCount'] > 0,
        ));

        if ($nonEmptyStatuses === []) {
            $nonEmptyStatuses = [
                $statusBuckets['delivered'],
                $statusBuckets['dispatched'],
            ];
        }

        $activeFilters = array_values(array_filter([
            filled($status) ? ['label' => 'Parcel Status', 'value' => $statusLabels[(string) $status] ?? Str::headline((string) $status)] : null,
            filled($paymentStatus) ? ['label' => 'Payment Status', 'value' => Str::headline((string) $paymentStatus)] : null,
            $search !== '' ? ['label' => 'Search', 'value' => $search] : null,
        ]));

        return [
            'reportType' => 'courier_parcels',
            'title' => 'Courier Parcels Earnings Report',
            'badge' => 'COURIER PARCELS EARNINGS REPORT',
            'subtitle' => 'Patient courier dispatch collections and pending balance summary',
            'recordSingular' => 'Parcel',
            'recordPlural' => 'Parcels',
            'referenceColumnLabel' => 'Parcel # / Status',
            'detailColumnLabel' => 'Prescription & Delivery',
            'completedLabel' => 'Delivered',
            'pendingLabel' => 'In Progress',
            'secondaryLabel' => 'Returned',
            'dateRange' => $range,
            'generatedAtLabel' => $this->generatedAtLabel(),
            'clinic' => $this->clinicPayload(),
            'summary' => [
                'totalRecords' => count($rows),
                'uniquePatients' => count($uniquePatientIds),
                'completedCount' => $deliveredCount,
                'pendingCount' => $inProgressCount,
                'secondaryCount' => $returnedCount,
                'totalBilled' => round($totalBilled, 2),
                'totalEarned' => round($totalEarned, 2),
                'totalBalanceDue' => round($totalBalanceDue, 2),
                'pendingBalanceCount' => $pendingBalanceCount,
                'waivedCount' => $waivedCount,
            ],
            'breakdownTitle' => 'Parcel Status Earnings Breakdown',
            'breakdownColumnLabel' => 'Parcel Status',
            'breakdownCompletedLabel' => 'Paid',
            'breakdowns' => $this->finalizeBreakdowns($nonEmptyStatuses),
            'paymentBreakdown' => $this->finalizePaymentBuckets($paymentBuckets),
            'rows' => $rows,
            'activeFilters' => $activeFilters,
            'filters' => [
                'date_from' => $range['dateFrom'],
                'date_to' => $range['dateTo'],
                'status' => filled($status) ? (string) $status : null,
                'payment_status' => filled($paymentStatus) ? (string) $paymentStatus : null,
                'search' => $search !== '' ? $search : null,
            ],
        ];
    }

    /**
     * Build the printable earnings report payload for All Medicine Bookings.
     *
     * @return array<string, mixed>
     */
    public function medicineBookingsReport(Request $request): array
    {
        $range = $this->resolveDateRange($request);
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');
        $fulfillment = $request->query('fulfillment');
        $paymentType = $request->query('payment_type');

        $appTimezone = (string) config('app.timezone', BookingSetting::CLINIC_TIMEZONE);
        $fromBoundary = Carbon::createFromFormat('Y-m-d', $range['dateFrom'], BookingSetting::CLINIC_TIMEZONE)
            ->startOfDay()
            ->setTimezone($appTimezone);
        $toBoundary = Carbon::createFromFormat('Y-m-d', $range['dateTo'], BookingSetting::CLINIC_TIMEZONE)
            ->endOfDay()
            ->setTimezone($appTimezone);

        $query = MedicineBooking::query()
            ->select([
                'id',
                'patient_id',
                'fulfillment_type',
                'status',
                'requested_days',
                'days_prescription',
                'amount',
                'paid_amount',
                'payment_type',
                'payment_status',
                'improvement_percentage',
                'created_at',
            ])
            ->with([
                'patient:id,parent_id,name,phone,country_calling_code',
                'patient.parent:id,phone,country_calling_code',
            ])
            ->where('created_at', '>=', $fromBoundary)
            ->where('created_at', '<=', $toBoundary);

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->whereHas('patient', fn ($pq) => $pq->search($search))
                    ->orWhere('chief_complaint', 'like', "%{$search}%")
                    ->orWhere('complaints', 'like', "%{$search}%")
                    ->orWhere('delivery_address', 'like', "%{$search}%")
                    ->orWhere('medication_instructions', 'like', "%{$search}%")
                    ->orWhere('staff_notes', 'like', "%{$search}%");

                $cleanId = ltrim(Str::upper($search), '#MB-');
                if ($cleanId !== '' && ctype_digit($cleanId)) {
                    $q->orWhere('id', (int) $cleanId);
                }
            });
        }

        if (in_array($fulfillment, [MedicineBooking::FULFILLMENT_PICKUP, MedicineBooking::FULFILLMENT_COURIER], true)) {
            $query->where('fulfillment_type', $fulfillment);
        } else {
            $fulfillment = null;
        }

        if (filled($paymentType)) {
            if ($paymentType === 'unpaid') {
                $query->where(function ($q): void {
                    $q->whereIn('payment_status', [
                        MedicineBooking::PAYMENT_STATUS_UNPAID,
                        MedicineBooking::PAYMENT_STATUS_PARTIAL,
                    ])
                        ->orWhereNull('amount')
                        ->orWhere('amount', '<=', 0);
                });
            } elseif (Str::lower((string) $paymentType) === 'balance') {
                $query->whereIn('status', MedicineBooking::STOCK_DEDUCTED_STATUSES)
                    ->where('payment_status', '!=', MedicineBooking::PAYMENT_STATUS_PAID)
                    ->whereRaw("LOWER(COALESCE(payment_type, '')) != ?", ['not applicable']);
            } else {
                $query->where('payment_type', $paymentType);
            }
        }

        if (filled($status)) {
            if ($status === 'in_tracking') {
                $query->where('status', MedicineBooking::STATUS_READY);
            } elseif (in_array($status, [
                MedicineBooking::STATUS_PENDING,
                MedicineBooking::STATUS_READY,
                MedicineBooking::STATUS_DISPATCHED,
                MedicineBooking::STATUS_COMPLETED,
                MedicineBooking::STATUS_CANCELLED,
            ], true)) {
                $query->where('status', $status);
            }
        }

        $bookings = $query
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $modeBuckets = [
            MedicineBooking::FULFILLMENT_PICKUP => $this->emptyBreakdownBucket(MedicineBooking::FULFILLMENT_PICKUP, 'Clinic Pickup'),
            MedicineBooking::FULFILLMENT_COURIER => $this->emptyBreakdownBucket(MedicineBooking::FULFILLMENT_COURIER, 'Courier Delivery'),
        ];

        $paymentBuckets = $this->initialPaymentBuckets();
        $uniquePatientIds = [];
        $rows = [];

        $totalBilled = 0.0;
        $totalEarned = 0.0;
        $totalBalanceDue = 0.0;
        $pendingBalanceCount = 0;
        $waivedCount = 0;
        $completedCount = 0;
        $pendingCount = 0;
        $cancelledCount = 0;

        foreach ($bookings as $booking) {
            $patient = $booking->patient;
            $isCancelled = $booking->status === MedicineBooking::STATUS_CANCELLED;
            $isFulfilled = in_array($booking->status, [
                MedicineBooking::STATUS_DISPATCHED,
                MedicineBooking::STATUS_COMPLETED,
            ], true);

            if ($isCancelled) {
                $cancelledCount++;
            } elseif ($isFulfilled) {
                $completedCount++;
            } else {
                $pendingCount++;
            }

            if ($booking->patient_id !== null) {
                $uniquePatientIds[(int) $booking->patient_id] = true;
            }

            $isWaived = ! $isCancelled && $booking->isPaymentWaived();
            if ($isCancelled) {
                $billedAmount = 0.0;
                $earnedAmount = 0.0;
                $balanceDue = 0.0;
                $rowPaymentStatus = 'cancelled';
                $paymentMethod = 'Cancelled';
            } elseif ($isWaived) {
                $waivedCount++;
                $billedAmount = 0.0;
                $earnedAmount = 0.0;
                $balanceDue = 0.0;
                $rowPaymentStatus = 'waived';
                $paymentMethod = 'Not Applicable';
            } else {
                $billedAmount = round(max(0.0, (float) ($booking->amount ?? 0)), 2);
                $earnedAmount = $booking->collectedAmount();
                $balanceDue = $booking->balanceDue();

                if ($billedAmount <= 0.0) {
                    $rowPaymentStatus = 'unpaid';
                } elseif ($earnedAmount >= $billedAmount || ($balanceDue <= 0.0 && $earnedAmount > 0.0)) {
                    $rowPaymentStatus = 'paid';
                } elseif ($earnedAmount > 0.0) {
                    $rowPaymentStatus = 'partial';
                } else {
                    $rowPaymentStatus = 'unpaid';
                }

                $paymentMethod = filled($booking->payment_type)
                    ? (string) $booking->payment_type
                    : ($earnedAmount > 0.0 ? 'Cash' : ($balanceDue > 0.0 ? 'Balance' : 'Unbilled'));
            }

            $totalBilled += $billedAmount;
            $totalEarned += $earnedAmount;
            $totalBalanceDue += $balanceDue;

            if ($balanceDue > 0.0) {
                $pendingBalanceCount++;
            }

            $this->accumulatePaymentBucket($paymentBuckets, $paymentMethod, $earnedAmount);

            $modeKey = $booking->fulfillment_type === MedicineBooking::FULFILLMENT_COURIER
                ? MedicineBooking::FULFILLMENT_COURIER
                : MedicineBooking::FULFILLMENT_PICKUP;

            $modeBuckets[$modeKey]['recordsCount']++;
            if ($booking->patient_id !== null) {
                $modeBuckets[$modeKey]['patientIds'][(int) $booking->patient_id] = true;
            }
            if ($isFulfilled) {
                $modeBuckets[$modeKey]['completedCount']++;
            }
            $modeBuckets[$modeKey]['totalBilled'] += $billedAmount;
            $modeBuckets[$modeKey]['totalEarned'] += $earnedAmount;
            $modeBuckets[$modeKey]['totalBalanceDue'] += $balanceDue;

            $createdInClinicTz = $booking->created_at?->copy()->timezone(BookingSetting::CLINIC_TIMEZONE);
            $days = $booking->days_prescription ?? $booking->requested_days;

            $metaParts = [];
            if ($days) {
                $metaParts[] = "{$days}d Rx";
            }
            if ($booking->improvement_percentage !== null) {
                $metaParts[] = "{$booking->improvement_percentage}% Better";
            }

            $rows[] = [
                'id' => $booking->id,
                'dateIso' => $createdInClinicTz?->toDateString() ?? '',
                'dateLabel' => $createdInClinicTz?->format('d M Y') ?? '—',
                'reference' => "#MB-{$booking->id}",
                'groupLabel' => $booking->fulfillmentTypeLabel(),
                'groupKey' => $modeKey,
                'patientId' => $patient?->id,
                'patientName' => $patient?->name ?? 'Unknown Patient',
                'patientPhone' => $patient?->effectivePhone(),
                'typeLabel' => $booking->fulfillmentTypeLabel(),
                'statusLabel' => $booking->statusLabel(),
                'statusKey' => $isFulfilled ? 'complete' : ($isCancelled ? 'on_hold' : 'pending'),
                'paymentMethod' => $paymentMethod,
                'paymentStatus' => $rowPaymentStatus,
                'billedAmount' => $billedAmount,
                'earnedAmount' => $earnedAmount,
                'balanceDue' => $balanceDue,
                'metaNote' => $metaParts !== [] ? implode(' · ', $metaParts) : null,
            ];
        }

        $visibleModes = $fulfillment !== null
            ? [$modeBuckets[$fulfillment]]
            : array_values($modeBuckets);

        $activeFilters = array_values(array_filter([
            $fulfillment !== null ? ['label' => 'Fulfillment', 'value' => $fulfillment === MedicineBooking::FULFILLMENT_COURIER ? 'Courier Delivery' : 'Clinic Pickup'] : null,
            filled($status) ? ['label' => 'Status', 'value' => Str::headline((string) $status)] : null,
            filled($paymentType) ? ['label' => 'Payment', 'value' => Str::headline((string) $paymentType)] : null,
            $search !== '' ? ['label' => 'Search', 'value' => $search] : null,
        ]));

        return [
            'reportType' => 'medicine_bookings',
            'title' => 'Medicine Bookings Earnings Report',
            'badge' => 'MEDICINE BOOKINGS EARNINGS REPORT',
            'subtitle' => 'Medicine order collections across Clinic Pickup & Courier Delivery',
            'recordSingular' => 'Booking',
            'recordPlural' => 'Bookings',
            'referenceColumnLabel' => 'Order # / Mode',
            'detailColumnLabel' => 'Fulfillment & Status',
            'completedLabel' => 'Dispatched / Done',
            'pendingLabel' => 'Pending / Tracking',
            'secondaryLabel' => 'Cancelled',
            'dateRange' => $range,
            'generatedAtLabel' => $this->generatedAtLabel(),
            'clinic' => $this->clinicPayload(),
            'summary' => [
                'totalRecords' => count($rows),
                'uniquePatients' => count($uniquePatientIds),
                'completedCount' => $completedCount,
                'pendingCount' => $pendingCount,
                'secondaryCount' => $cancelledCount,
                'totalBilled' => round($totalBilled, 2),
                'totalEarned' => round($totalEarned, 2),
                'totalBalanceDue' => round($totalBalanceDue, 2),
                'pendingBalanceCount' => $pendingBalanceCount,
                'waivedCount' => $waivedCount,
            ],
            'breakdownTitle' => 'Fulfillment Mode Earnings Breakdown',
            'breakdownColumnLabel' => 'Fulfillment Mode',
            'breakdownCompletedLabel' => 'Fulfilled',
            'breakdowns' => $this->finalizeBreakdowns($visibleModes),
            'paymentBreakdown' => $this->finalizePaymentBuckets($paymentBuckets),
            'rows' => $rows,
            'activeFilters' => $activeFilters,
            'filters' => [
                'date_from' => $range['dateFrom'],
                'date_to' => $range['dateTo'],
                'fulfillment' => $fulfillment,
                'status' => filled($status) ? (string) $status : null,
                'payment_type' => filled($paymentType) ? (string) $paymentType : null,
                'search' => $search !== '' ? $search : null,
            ],
        ];
    }

    /**
     * Resolve and normalize the inclusive From–To clinic date range.
     *
     * @return array{dateFrom: string, dateTo: string, label: string}
     */
    private function resolveDateRange(Request $request): array
    {
        $today = BookingSetting::clinicToday();
        $rawFrom = $request->query('date_from') ?? $request->query('from_date');
        $rawTo = $request->query('date_to') ?? $request->query('to_date');
        $preset = $request->query('date_preset');

        $from = $this->parseClinicDate($rawFrom);
        $to = $this->parseClinicDate($rawTo);

        if ($from === null && $to === null && filled($preset)) {
            [$presetFrom, $presetTo] = match ($preset) {
                'today' => [$today->copy(), $today->copy()],
                'yesterday' => [$today->copy()->subDay(), $today->copy()->subDay()],
                'this_week' => [$today->copy()->startOfWeek(), $today->copy()->endOfWeek()],
                'last_7_days' => [$today->copy()->subDays(6), $today->copy()],
                'this_month' => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()],
                'last_30_days' => [$today->copy()->subDays(29), $today->copy()],
                default => [null, null],
            };
            $from = $presetFrom;
            $to = $presetTo;
        }

        if ($from === null && $to === null) {
            $from = $today->copy();
            $to = $today->copy();
        } elseif ($from === null && $to !== null) {
            $from = $to->copy();
        } elseif ($from !== null && $to === null) {
            $to = $from->copy();
        }

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $dateFrom = $from->toDateString();
        $dateTo = $to->toDateString();
        $label = $dateFrom === $dateTo
            ? $from->format('d M Y')
            : $from->format('d M Y').' – '.$to->format('d M Y');

        return [
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'label' => $label,
        ];
    }

    /**
     * Safely parse a Y-m-d date filter string in clinic IST timezone.
     */
    private function parseClinicDate(mixed $value): ?Carbon
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $trimmed, BookingSetting::CLINIC_TIMEZONE)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Build standard clinic letterhead payload matching Receipt views.
     *
     * @return array<string, string|null>
     */
    private function clinicPayload(): array
    {
        $clinic = ClinicSetting::current();

        return [
            'clinic_name' => $clinic->clinic_name,
            'doctor_name' => $clinic->doctor_name,
            'doctor_qualifications' => $clinic->doctor_qualifications,
            'doctor_title' => $clinic->doctor_title,
            'doctor_registration_no' => $clinic->doctor_registration_no,
            'clinic_registration_no' => $clinic->clinic_registration_no,
            'address' => $clinic->address,
            'phone' => $clinic->phone,
            'email' => $clinic->email,
            'logo_url' => $clinic->logoUrl(),
        ];
    }

    private function generatedAtLabel(): string
    {
        return now(BookingSetting::CLINIC_TIMEZONE)->format('d M Y, h:i A').' IST';
    }

    /**
     * @return array{key: string, label: string, recordsCount: int, patientIds: array<int, bool>, completedCount: int, totalBilled: float, totalEarned: float, totalBalanceDue: float}
     */
    private function emptyBreakdownBucket(string $key, string $label): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'recordsCount' => 0,
            'patientIds' => [],
            'completedCount' => 0,
            'totalBilled' => 0.0,
            'totalEarned' => 0.0,
            'totalBalanceDue' => 0.0,
        ];
    }

    /**
     * @param  list<array{key: string, label: string, recordsCount: int, patientIds: array<int, bool>, completedCount: int, totalBilled: float, totalEarned: float, totalBalanceDue: float}>  $buckets
     * @return list<array{key: string, label: string, recordsCount: int, uniquePatients: int, completedCount: int, totalBilled: float, totalEarned: float, totalBalanceDue: float}>
     */
    private function finalizeBreakdowns(array $buckets): array
    {
        return array_values(array_map(static fn (array $bucket): array => [
            'key' => $bucket['key'],
            'label' => $bucket['label'],
            'recordsCount' => $bucket['recordsCount'],
            'uniquePatients' => count($bucket['patientIds']),
            'completedCount' => $bucket['completedCount'],
            'totalBilled' => round($bucket['totalBilled'], 2),
            'totalEarned' => round($bucket['totalEarned'], 2),
            'totalBalanceDue' => round($bucket['totalBalanceDue'], 2),
        ], $buckets));
    }

    /**
     * @return array<string, array{key: string, label: string, count: int, amount: float}>
     */
    private function initialPaymentBuckets(): array
    {
        return [
            'cash' => ['key' => 'cash', 'label' => 'Cash', 'count' => 0, 'amount' => 0.0],
            'upi' => ['key' => 'upi', 'label' => 'UPI', 'count' => 0, 'amount' => 0.0],
            'net_banking' => ['key' => 'net_banking', 'label' => 'Net Banking', 'count' => 0, 'amount' => 0.0],
            'other' => ['key' => 'other', 'label' => 'Other / Partial', 'count' => 0, 'amount' => 0.0],
        ];
    }

    /**
     * @param  array<string, array{key: string, label: string, count: int, amount: float}>  $buckets
     */
    private function accumulatePaymentBucket(array &$buckets, string $method, float $earnedAmount): void
    {
        if ($earnedAmount <= 0.0) {
            return;
        }

        $normalized = Str::lower(trim($method));
        $bucketKey = match ($normalized) {
            'cash' => 'cash',
            'upi' => 'upi',
            'net banking', 'net_banking', 'bank transfer' => 'net_banking',
            default => 'other',
        };

        $buckets[$bucketKey]['count']++;
        $buckets[$bucketKey]['amount'] += $earnedAmount;
    }

    /**
     * @param  array<string, array{key: string, label: string, count: int, amount: float}>  $buckets
     * @return list<array{key: string, label: string, count: int, amount: float}>
     */
    private function finalizePaymentBuckets(array $buckets): array
    {
        $result = [];

        foreach ($buckets as $key => $bucket) {
            if ($key === 'other' && $bucket['count'] === 0) {
                continue;
            }

            $result[] = [
                'key' => $bucket['key'],
                'label' => $bucket['label'],
                'count' => $bucket['count'],
                'amount' => round($bucket['amount'], 2),
            ];
        }

        return $result;
    }
}
