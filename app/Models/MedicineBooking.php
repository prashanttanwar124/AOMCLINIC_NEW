<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\MedicineBookingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'patient_id',
    'booked_by_patient_id',
    'booked_by_user_id',
    'fulfilled_by_user_id',
    'courier_parcel_id',
    'fulfillment_type',
    'improvement_percentage',
    'status',
    'delivery_address',
    'requested_days',
    'complaints',
    'chief_complaint',
    'medicines',
    'days_prescription',
    'follow_up_date',
    'follow_up_message_sent',
    'follow_up_reminder_blocked',
    'medication_instructions',
    'staff_notes',
    'amount',
    'paid_amount',
    'payment_type',
    'payment_status',
    'payment_settled_at',
    'stock_deducted',
    'fulfilled_at',
])]
class MedicineBooking extends Model
{
    /** @use HasFactory<MedicineBookingFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_READY = 'ready';

    public const STATUS_DISPATCHED = 'dispatched';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<int, string> */
    public const ACTIVE_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_READY,
        self::STATUS_DISPATCHED,
    ];

    /**
     * Statuses in which counter staff has dispensed medicines and inventory stock is deducted.
     *
     * @var array<int, string>
     */
    public const STOCK_DEDUCTED_STATUSES = [
        self::STATUS_DISPATCHED,
        self::STATUS_COMPLETED,
    ];

    public const FULFILLMENT_PICKUP = 'pickup';

    public const FULFILLMENT_COURIER = 'courier';

    public const PAYMENT_STATUS_UNPAID = 'unpaid';

    public const PAYMENT_STATUS_PARTIAL = 'partial';

    public const PAYMENT_STATUS_PAID = 'paid';

    /**
     * Default attribute values mirroring database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'follow_up_message_sent' => false,
        'follow_up_reminder_blocked' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'improvement_percentage' => 'integer',
            'follow_up_date' => 'date',
            'follow_up_message_sent' => 'boolean',
            'follow_up_reminder_blocked' => 'boolean',
            'requested_days' => 'integer',
            'days_prescription' => 'integer',
            'medicines' => 'array',
            'amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'payment_settled_at' => 'datetime',
            'stock_deducted' => 'boolean',
            'fulfilled_at' => 'datetime',
        ];
    }

    /**
     * Patient for whom the medicine is booked.
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * Patient account holder who placed the booking online.
     */
    public function bookedByPatient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'booked_by_patient_id');
    }

    /**
     * Staff user who placed the booking from the admin desk.
     */
    public function bookedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booked_by_user_id');
    }

    /**
     * Staff user who dispensed/fulfilled the medicine booking.
     */
    public function fulfilledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fulfilled_by_user_id');
    }

    /**
     * Optional linked courier parcel record.
     */
    public function courierParcel(): BelongsTo
    {
        return $this->belongsTo(CourierParcel::class);
    }

    /**
     * Payment transactions recorded for this medicine booking.
     */
    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class, 'payable_id')
            ->where('payable_type', PaymentTransaction::SOURCE_MEDICINE_BOOKING)
            ->orderByDesc('collected_at')
            ->orderByDesc('id');
    }

    /**
     * Determine whether this booking charge was waived ("Not Applicable").
     */
    public function isPaymentWaived(): bool
    {
        return Str::lower(trim((string) ($this->payment_type ?? ''))) === 'not applicable';
    }

    /**
     * Resolve the total collected amount for this medicine booking.
     *
     * Bookings not yet submitted/dispensed by Medicine Tracking (`pending` / `ready`)
     * or cancelled bookings are never counted as collected revenue.
     */
    public function collectedAmount(): float
    {
        if (! in_array($this->status, self::STOCK_DEDUCTED_STATUSES, true) || $this->isPaymentWaived()) {
            return 0.0;
        }

        if ($this->paid_amount !== null) {
            return round(max(0.0, (float) $this->paid_amount), 2);
        }

        if ($this->payment_status === self::PAYMENT_STATUS_PAID) {
            return round(max(0.0, (float) ($this->amount ?? 0)), 2);
        }

        return 0.0;
    }

    /**
     * Resolve the outstanding balance due (applies once medicines are dispensed/completed).
     */
    public function balanceDue(): float
    {
        if (! in_array($this->status, self::STOCK_DEDUCTED_STATUSES, true) || $this->isPaymentWaived()) {
            return 0.0;
        }

        $total = round(max(0.0, (float) ($this->amount ?? 0)), 2);
        if ($total <= 0.0) {
            return 0.0;
        }

        if ($this->payment_status === self::PAYMENT_STATUS_PAID) {
            return 0.0;
        }

        $paid = $this->paid_amount !== null ? max(0.0, (float) $this->paid_amount) : 0.0;

        return round(max(0.0, $total - $paid), 2);
    }

    /**
     * Determine whether this medicine booking currently has an outstanding balance due.
     */
    public function hasPendingBalance(): bool
    {
        return $this->balanceDue() > 0.0;
    }

    /**
     * Exclude waived ("Not Applicable") medicine bookings.
     *
     * @param  Builder<MedicineBooking>  $query
     * @return Builder<MedicineBooking>
     */
    public function scopeNotWaived(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->whereNull('payment_type')
                ->orWhereNotIn('payment_type', ['Not Applicable', 'not applicable', 'NOT APPLICABLE']);
        });
    }

    /**
     * Restrict to dispensed/completed medicine bookings with a pending balance due.
     *
     * @param  Builder<MedicineBooking>  $query
     * @return Builder<MedicineBooking>
     */
    public function scopeWithPendingBalance(Builder $query): Builder
    {
        return $query
            ->whereIn('status', self::STOCK_DEDUCTED_STATUSES)
            ->notWaived()
            ->where('payment_status', '!=', self::PAYMENT_STATUS_PAID)
            ->whereNotNull('amount')
            ->where('amount', '>', 0);
    }

    /**
     * Filter medicine bookings with a follow-up date within an inclusive range using the `follow_up_date` index on MySQL.
     *
     * @param  Builder<MedicineBooking>  $query
     * @return Builder<MedicineBooking>
     */
    public function scopeFollowUpBetween(Builder $query, CarbonInterface|string $from, CarbonInterface|string $to): Builder
    {
        $fromString = $from instanceof CarbonInterface ? $from->toDateString() : $from;
        $toString = $to instanceof CarbonInterface ? $to->toDateString() : $to;

        if ($query->getConnection()->getDriverName() === 'sqlite') {
            return $query
                ->whereDate('follow_up_date', '>=', $fromString)
                ->whereDate('follow_up_date', '<=', $toString);
        }

        return $query
            ->where('follow_up_date', '>=', $fromString)
            ->where('follow_up_date', '<=', $toString);
    }

    /**
     * Filter dispensed/completed medicine bookings whose collection timestamp
     * (`fulfilled_at`, falling back to `created_at`) falls within the inclusive clinic IST date range.
     *
     * @param  Builder<MedicineBooking>  $query
     * @return Builder<MedicineBooking>
     */
    public function scopeCollectedBetween(Builder $query, CarbonInterface $from, CarbonInterface $to): Builder
    {
        $appTimezone = (string) config('app.timezone', BookingSetting::CLINIC_TIMEZONE);
        $fromBoundary = $from->copy()->timezone(BookingSetting::CLINIC_TIMEZONE)->startOfDay()->setTimezone($appTimezone);
        $toBoundary = $to->copy()->timezone(BookingSetting::CLINIC_TIMEZONE)->endOfDay()->setTimezone($appTimezone);

        return $query
            ->whereIn('status', self::STOCK_DEDUCTED_STATUSES)
            ->where(function (Builder $q) use ($fromBoundary, $toBoundary): void {
                $q->whereBetween('fulfilled_at', [$fromBoundary, $toBoundary])
                    ->orWhere(function (Builder $fallback) use ($fromBoundary, $toBoundary): void {
                        $fallback
                            ->whereNull('fulfilled_at')
                            ->whereBetween('created_at', [$fromBoundary, $toBoundary]);
                    });
            });
    }

    /**
     * Compute status counts, pending balance, and collected revenue in ONE single SQL aggregate pass
     * (replaces up to 11 separate cloned queries on All Medicine Bookings).
     *
     * @param  Builder<MedicineBooking>  $query
     * @return array{
     *     total: int,
     *     pending: int,
     *     in_tracking: int,
     *     dispatched: int,
     *     completed: int,
     *     cancelled: int,
     *     pending_balance_count: int,
     *     pending_balance_amount: float,
     *     revenue: ?float
     * }
     */
    public static function summaryStatsForQuery(Builder $query, bool $includeRevenue = true): array
    {
        $notWaivedSql = "(payment_type IS NULL OR LOWER(payment_type) != 'not applicable')";
        $dispensedSql = "status IN ('dispatched', 'completed')";
        $pendingBalanceSql = "({$dispensedSql} AND {$notWaivedSql} AND COALESCE(payment_status, '') != 'paid' AND amount IS NOT NULL AND amount > 0)";

        $revenueSelect = $includeRevenue
            ? ", COALESCE(SUM(CASE
                    WHEN {$dispensedSql} AND {$notWaivedSql} AND paid_amount IS NOT NULL AND paid_amount > 0 THEN paid_amount
                    WHEN {$dispensedSql} AND {$notWaivedSql} AND paid_amount IS NULL AND payment_status = 'paid' AND amount > 0 THEN amount
                    ELSE 0
                END), 0) AS revenue_total"
            : '';

        $row = (clone $query)
            ->toBase()
            ->selectRaw("
                COUNT(*) AS total_count,
                COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_count,
                COALESCE(SUM(CASE WHEN status = 'ready' THEN 1 ELSE 0 END), 0) AS in_tracking_count,
                COALESCE(SUM(CASE WHEN status = 'dispatched' THEN 1 ELSE 0 END), 0) AS dispatched_count,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END), 0) AS completed_count,
                COALESCE(SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END), 0) AS cancelled_count,
                COALESCE(SUM(CASE WHEN {$pendingBalanceSql} THEN 1 ELSE 0 END), 0) AS pending_balance_count,
                COALESCE(SUM(CASE WHEN {$pendingBalanceSql} THEN amount - COALESCE(paid_amount, 0) ELSE 0 END), 0) AS pending_balance_amount
                {$revenueSelect}
            ")
            ->first();

        return [
            'total' => (int) ($row->total_count ?? 0),
            'pending' => (int) ($row->pending_count ?? 0),
            'in_tracking' => (int) ($row->in_tracking_count ?? 0),
            'dispatched' => (int) ($row->dispatched_count ?? 0),
            'completed' => (int) ($row->completed_count ?? 0),
            'cancelled' => (int) ($row->cancelled_count ?? 0),
            'pending_balance_count' => (int) ($row->pending_balance_count ?? 0),
            'pending_balance_amount' => round(max(0.0, (float) ($row->pending_balance_amount ?? 0)), 2),
            'revenue' => $includeRevenue ? round(max(0.0, (float) ($row->revenue_total ?? 0)), 2) : null,
        ];
    }

    /**
     * Sum collected revenue across an Eloquent MedicineBooking query in a single SQL pass without hydrating models.
     *
     * Only bookings submitted/dispensed in Medicine Tracking (`dispatched` or `completed`) count.
     *
     * @param  Builder<MedicineBooking>  $query
     */
    public static function collectedRevenueForQuery(Builder $query): float
    {
        $notWaivedSql = "(payment_type IS NULL OR LOWER(payment_type) != 'not applicable')";
        $dispensedSql = "status IN ('dispatched', 'completed')";

        $row = (clone $query)
            ->toBase()
            ->selectRaw("
                COALESCE(SUM(CASE
                    WHEN {$dispensedSql} AND {$notWaivedSql} AND paid_amount IS NOT NULL AND paid_amount > 0 THEN paid_amount
                    WHEN {$dispensedSql} AND {$notWaivedSql} AND paid_amount IS NULL AND payment_status = 'paid' AND amount > 0 THEN amount
                    ELSE 0
                END), 0) AS revenue_total
            ")
            ->first();

        return round(max(0.0, (float) ($row->revenue_total ?? 0)), 2);
    }

    /**
     * Compute total pending balance amount & bill count across an Eloquent MedicineBooking query in a single SQL pass.
     *
     * @param  Builder<MedicineBooking>  $query
     * @return array{amount: float, count: int}
     */
    public static function pendingBalanceSummaryForQuery(Builder $query): array
    {
        $row = (clone $query)
            ->withPendingBalance()
            ->toBase()
            ->selectRaw('COUNT(*) AS aggregate_count, COALESCE(SUM(amount), 0) AS billed_total, COALESCE(SUM(COALESCE(paid_amount, 0)), 0) AS paid_total')
            ->first();

        $count = (int) ($row->aggregate_count ?? 0);

        if ($count === 0) {
            return ['amount' => 0.0, 'count' => 0];
        }

        return [
            'amount' => round(max(0.0, (float) ($row->billed_total ?? 0) - (float) ($row->paid_total ?? 0)), 2),
            'count' => $count,
        ];
    }

    /**
     * Find an active medicine booking for the given patient.
     */
    public static function activeForPatient(int $patientId, bool $lockForUpdate = false): ?self
    {
        $query = static::query()
            ->where('patient_id', $patientId)
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->orderByDesc('id');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    /**
     * Build a zero-PII HMAC token to scope public Reverb reload notifications to a patient family.
     */
    public static function familyChannelToken(int $ownerId): string
    {
        return hash_hmac('sha256', "medicine-booking-family:{$ownerId}", (string) config('app.key'));
    }

    /**
     * Determine whether this booking is still active.
     */
    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    /**
     * Determine whether the patient can cancel this booking from the portal.
     */
    public function canPatientCancel(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Human-readable status label for clinic admin & staff workspaces.
     */
    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Pending Review',
            self::STATUS_READY => 'In Medicine Tracking',
            self::STATUS_DISPATCHED => 'Dispatched',
            self::STATUS_COMPLETED => 'Completed',
            self::STATUS_CANCELLED => 'Cancelled',
            default => Str::headline((string) $this->status),
        };
    }

    /**
     * Patient-friendly status label for the Care Space tracker.
     */
    public function patientStatusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Pending Doctor Review',
            self::STATUS_READY => $this->fulfillment_type === self::FULFILLMENT_COURIER
                ? 'Prescribed · Packing for Courier'
                : 'Prescribed · Ready at Counter',
            self::STATUS_DISPATCHED => 'Dispatched via Courier',
            self::STATUS_COMPLETED => $this->fulfillment_type === self::FULFILLMENT_COURIER
                ? 'Delivered'
                : 'Completed',
            self::STATUS_CANCELLED => 'Cancelled',
            default => Str::headline((string) $this->status),
        };
    }

    /**
     * Human-readable label for fulfillment type.
     */
    public function fulfillmentTypeLabel(): string
    {
        return match ($this->fulfillment_type) {
            self::FULFILLMENT_COURIER => 'Courier Delivery',
            default => 'Clinic Pickup',
        };
    }

    /**
     * Normalize stored medicines into a consistent structured array.
     *
     * @return array<int, array{id: string, label: string, name: string, category: string, size: string, quantity: int}>
     */
    public function parsedMedicines(): array
    {
        $raw = is_array($this->medicines) ? $this->medicines : [];
        $parsed = [];

        foreach ($raw as $item) {
            if (is_array($item)) {
                $label = trim((string) ($item['label'] ?? ''));
                $name = trim((string) ($item['name'] ?? ''));
                $category = trim((string) ($item['category'] ?? ''));
                $size = trim((string) ($item['size'] ?? ''));

                if ($name === '' && $label !== '') {
                    $parts = array_map('trim', explode('|', $label));
                    $name = $parts[0] ?? '';
                    $category = $category !== '' ? $category : ($parts[1] ?? '');
                    $size = $size !== '' ? $size : ($parts[2] ?? '');
                }

                if ($label === '') {
                    $label = collect([Str::upper($name), $category, $size])
                        ->filter(fn (string $part): bool => $part !== '')
                        ->implode(' | ');
                }

                $id = trim((string) ($item['id'] ?? $label));
                $quantity = max(1, (int) ($item['quantity'] ?? 1));

                if ($label === '' && $name === '') {
                    continue;
                }

                $parsed[] = [
                    'id' => $id !== '' ? $id : $label,
                    'label' => $label,
                    'name' => $name,
                    'category' => $category,
                    'size' => $size,
                    'quantity' => $quantity,
                ];
            } elseif (is_string($item) && trim($item) !== '') {
                $trimmed = trim($item);
                $parts = array_map('trim', explode('|', $trimmed));

                $parsed[] = [
                    'id' => $trimmed,
                    'label' => $trimmed,
                    'name' => $parts[0] ?? $trimmed,
                    'category' => $parts[1] ?? '',
                    'size' => $parts[2] ?? '',
                    'quantity' => 1,
                ];
            }
        }

        return $parsed;
    }

    /**
     * Build a compact active booking summary for the patient booking screen.
     *
     * @return array<string, mixed>|null
     */
    public static function activeSummary(?self $booking): ?array
    {
        if (! $booking) {
            return null;
        }

        return [
            'id' => $booking->id,
            'status' => $booking->status,
            'statusLabel' => $booking->patientStatusLabel(),
            'fulfillmentType' => $booking->fulfillment_type,
            'fulfillmentLabel' => $booking->fulfillmentTypeLabel(),
            'improvementPercentage' => $booking->improvement_percentage,
            'requestedDays' => $booking->requested_days,
        ];
    }
}
