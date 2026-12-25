<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

#[Fillable([
    'patient_id',
    'appointment_date',
    'appointment_number',
    'appointment_order',
    'slot',
    'appointment_type',
    'payment_type',
    'payment_status',
    'payment_settled_at',
    'amount',
    'paid_amount',
    'purpose_of_appointment',
    'chief_complaint',
    'present_complaint',
    'associated_complaint',
    'diagnosis',
    'treatment',
    'medication_instructions',
    'staff_notes',
    'medicines',
    'medicine_status',
    'past_history',
    'family_history_father_side',
    'family_history_mother_side',
    'history_of_vaccination',
    'addiction',
    'diet',
    'occupation',
    'number_of_children',
    'medicine_taking',
    'appetite',
    'thirst',
    'sleep',
    'urine',
    'stool',
    'pysical_examination',
    'as_a_person',
    'nature_of_person',
    'anxiety',
    'fear',
    'nature',
    'dreams',
    'desire',
    'craving',
    'menses_regular',
    'menses_duration',
    'menses_flow_complaints',
    'menses_medicine_taking_menses',
    'follow_up_day',
    'follow_up',
    'follow_up_message_sent',
    'follow_up_reminder_blocked',
    'days_prescription',
    'status',
    'on_hold',
    'hold_order',
])]
class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use HasFactory;

    /**
     * Slot code stored for a Morning session.
     */
    public const SLOT_MORNING = 'M';

    /**
     * Slot code stored for an Evening session.
     */
    public const SLOT_EVENING = 'E';

    /**
     * Number of sequential tokens grouped together in the patient booking UI.
     */
    public const TOKEN_GROUP_SIZE = 5;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'payment_type' => 'Cash',
        'payment_status' => 'unpaid',
        'medicine_status' => false,
        'follow_up' => 0,
        'follow_up_message_sent' => false,
        'follow_up_reminder_blocked' => false,
        'days_prescription' => 0,
        'status' => 'pending',
        'on_hold' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'appointment_date' => 'date',
            'follow_up_day' => 'date',
            'paid_amount' => 'decimal:2',
            'payment_settled_at' => 'datetime',
            'follow_up_message_sent' => 'boolean',
            'follow_up_reminder_blocked' => 'boolean',
            'medicine_status' => 'boolean',
            'medicines' => 'array',
            'on_hold' => 'boolean',
        ];
    }

    /**
     * Map a session name (morning/evening) to its stored slot code.
     */
    public static function slotForSession(string $session): string
    {
        return Str::lower($session) === 'evening'
            ? self::SLOT_EVENING
            : self::SLOT_MORNING;
    }

    /**
     * Map a stored slot code back to a human session label.
     */
    public static function sessionLabelForSlot(?string $slot): string
    {
        return $slot === self::SLOT_EVENING ? 'Evening' : 'Morning';
    }

    /**
     * Get the inclusive [start, end] token bounds for the patient token group containing the given token.
     *
     * @return array{start: int, end: int}
     */
    public static function tokenGroupBounds(int $token, int $capacity): array
    {
        $start = intdiv(max($token, 1) - 1, self::TOKEN_GROUP_SIZE) * self::TOKEN_GROUP_SIZE + 1;
        $end = min($start + self::TOKEN_GROUP_SIZE - 1, max($capacity, 0));

        return [
            'start' => $start,
            'end' => $end,
        ];
    }

    /**
     * Resolve the requested token if available, or fall back to the next open token in the same group.
     *
     * @param  array<int, int>  $bookedTokens
     */
    public static function resolveAvailableTokenInGroup(int $requestedToken, int $capacity, array $bookedTokens): ?int
    {
        if ($capacity < 1 || $requestedToken < 1 || $requestedToken > $capacity) {
            return null;
        }

        $bookedLookup = array_flip($bookedTokens);

        if (! isset($bookedLookup[$requestedToken])) {
            return $requestedToken;
        }

        ['start' => $groupStart, 'end' => $groupEnd] = self::tokenGroupBounds($requestedToken, $capacity);

        for ($candidate = $requestedToken + 1; $candidate <= $groupEnd; $candidate++) {
            if (! isset($bookedLookup[$candidate])) {
                return $candidate;
            }
        }

        for ($candidate = $groupStart; $candidate < $requestedToken; $candidate++) {
            if (! isset($bookedLookup[$candidate])) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Find an active (uncompleted) upcoming appointment for the given patient in IST.
     */
    public static function activeUpcomingForPatient(
        int $patientId,
        ?int $excludeAppointmentId = null,
        bool $lockForUpdate = false,
    ): ?self {
        $query = self::query()
            ->where('patient_id', $patientId)
            ->dateFrom(BookingSetting::clinicToday())
            ->notCompleted()
            ->orderBy('appointment_date')
            ->orderBy('appointment_order');

        if ($excludeAppointmentId !== null) {
            $query->where('id', '!=', $excludeAppointmentId);
        }

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    /**
     * Format an active upcoming appointment summary for admin and patient booking UIs.
     *
     * @return array{id: int, date: string|null, date_value: string|null, session: string, token: string|null, status: string}|null
     */
    public static function activeUpcomingSummary(?self $appointment): ?array
    {
        if ($appointment === null) {
            return null;
        }

        return [
            'id' => $appointment->id,
            'date' => $appointment->appointment_date?->format('D, d M Y'),
            'date_value' => $appointment->appointment_date?->toDateString(),
            'session' => self::sessionLabelForSlot($appointment->slot),
            'token' => $appointment->appointment_number,
            'status' => (string) ($appointment->status ?: 'pending'),
        ];
    }

    /**
     * Build a consistent conflict message when a patient already has an active appointment.
     */
    public function activeBookingConflictMessage(string $actionHint = 'edit or cancel it'): string
    {
        $existingDate = $this->appointment_date?->format('d M Y') ?? 'an upcoming date';
        $existingSession = self::sessionLabelForSlot($this->slot);

        return "This patient already has an active appointment on {$existingDate} ({$existingSession}, Token #{$this->appointment_number}). Please {$actionHint} before booking a new one.";
    }

    /**
     * Determine whether this appointment is the patient's first-ever visit.
     *
     * Uses the eager-loaded `patient.appointments` relation when available to avoid N+1 queries.
     */
    public function isFirstTimeVisit(): bool
    {
        $patient = $this->patient;

        if ($patient === null) {
            return false;
        }

        $appointments = $patient->relationLoaded('appointments')
            ? $patient->appointments
            : $patient->appointments()->get(['id', 'patient_id', 'appointment_date', 'status']);

        $hasPriorVisit = $appointments->contains(
            fn (self $apt): bool => $apt->id !== $this->id
                && (
                    ($apt->appointment_date !== null && $this->appointment_date !== null && $apt->appointment_date->lt($this->appointment_date))
                    || $apt->id < $this->id
                    || Str::lower((string) $apt->status) === 'complete'
                )
        );

        return ! $hasPriorVisit;
    }

    /**
     * Resolve the display appointment type so returning patients are never labeled "New".
     */
    public function displayAppointmentType(): string
    {
        $stored = trim((string) ($this->appointment_type ?? ''));

        if ($stored === '' || Str::lower($stored) === 'new') {
            return $this->isFirstTimeVisit() ? 'New' : 'Follow Up';
        }

        return $stored;
    }

    /**
     * Get patient who owns appointment.
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * Get the vitals record associated with the appointment.
     */
    public function vital(): HasOne
    {
        return $this->hasOne(AppointmentVital::class);
    }

    /**
     * Get the rubric chart images attached to the appointment.
     */
    public function rubricCharts(): HasMany
    {
        return $this->hasMany(AppointmentRubricChart::class)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * Payment transactions recorded for this appointment.
     */
    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class, 'payable_id')
            ->where('payable_type', PaymentTransaction::SOURCE_APPOINTMENT)
            ->orderByDesc('collected_at')
            ->orderByDesc('id');
    }

    /**
     * Determine whether this appointment fee was waived ("Not Applicable").
     */
    public function isPaymentWaived(): bool
    {
        return Str::lower(trim((string) ($this->payment_type ?? ''))) === 'not applicable';
    }

    /**
     * Resolve the total collected amount (handling both tracked and legacy/factory rows).
     */
    public function collectedAmount(): float
    {
        if ($this->isPaymentWaived()) {
            return 0.0;
        }

        if ($this->paid_amount !== null) {
            return round(max(0.0, (float) $this->paid_amount), 2);
        }

        if (! $this->medicine_status) {
            return 0.0;
        }

        $method = Str::lower(trim((string) ($this->payment_type ?? '')));
        if (in_array($method, ['balance', 'unpaid'], true)) {
            return 0.0;
        }

        return round(max(0.0, (float) ($this->amount ?? 0)), 2);
    }

    /**
     * Resolve the outstanding balance due for this appointment.
     */
    public function balanceDue(): float
    {
        $total = round(max(0.0, (float) ($this->amount ?? 0)), 2);

        if ($total <= 0.0 || $this->isPaymentWaived()) {
            return 0.0;
        }

        if ($this->paid_amount !== null) {
            if ($this->payment_status === 'paid') {
                return 0.0;
            }

            return round(max(0.0, $total - max(0.0, (float) $this->paid_amount)), 2);
        }

        $method = Str::lower(trim((string) ($this->payment_type ?? '')));

        return in_array($method, ['balance', 'unpaid'], true) ? $total : 0.0;
    }

    /**
     * Resolve effective payment status (`paid`, `partial`, or `unpaid`).
     */
    public function effectivePaymentStatus(): string
    {
        if ($this->isPaymentWaived()) {
            return 'paid';
        }

        $total = round(max(0.0, (float) ($this->amount ?? 0)), 2);
        if ($total <= 0.0) {
            return 'unpaid';
        }

        $collected = $this->collectedAmount();
        $due = $this->balanceDue();

        if ($collected <= 0.0 && ! $this->medicine_status) {
            return 'unpaid';
        }

        if ($due <= 0.0) {
            return 'paid';
        }

        return $collected > 0.0 ? 'partial' : 'unpaid';
    }

    /**
     * Determine whether this appointment currently has an outstanding balance due.
     */
    public function hasPendingBalance(): bool
    {
        return $this->balanceDue() > 0.0;
    }

    /**
     * Filter appointments to an exact clinic date using the `appointment_date` index on MySQL.
     *
     * @param  Builder<Appointment>  $query
     * @return Builder<Appointment>
     */
    public function scopeOnDate(Builder $query, CarbonInterface|string $date): Builder
    {
        $dateString = $date instanceof CarbonInterface ? $date->toDateString() : $date;

        if ($query->getConnection()->getDriverName() === 'sqlite') {
            return $query->whereDate('appointment_date', $dateString);
        }

        return $query->where('appointment_date', $dateString);
    }

    /**
     * Filter appointments from a starting date (inclusive) using the `appointment_date` index on MySQL.
     *
     * @param  Builder<Appointment>  $query
     * @return Builder<Appointment>
     */
    public function scopeDateFrom(Builder $query, CarbonInterface|string $date): Builder
    {
        $dateString = $date instanceof CarbonInterface ? $date->toDateString() : $date;

        if ($query->getConnection()->getDriverName() === 'sqlite') {
            return $query->whereDate('appointment_date', '>=', $dateString);
        }

        return $query->where('appointment_date', '>=', $dateString);
    }

    /**
     * Filter appointments up to an ending date (inclusive) using the `appointment_date` index on MySQL.
     *
     * @param  Builder<Appointment>  $query
     * @return Builder<Appointment>
     */
    public function scopeDateTo(Builder $query, CarbonInterface|string $date): Builder
    {
        $dateString = $date instanceof CarbonInterface ? $date->toDateString() : $date;

        if ($query->getConnection()->getDriverName() === 'sqlite') {
            return $query->whereDate('appointment_date', '<=', $dateString);
        }

        return $query->where('appointment_date', '<=', $dateString);
    }

    /**
     * Filter appointments within an inclusive date range using the `appointment_date` index.
     *
     * @param  Builder<Appointment>  $query
     * @return Builder<Appointment>
     */
    public function scopeBetweenDates(Builder $query, CarbonInterface|string $from, CarbonInterface|string $to): Builder
    {
        return $query->dateFrom($from)->dateTo($to);
    }

    /**
     * Filter appointments with a follow-up date within an inclusive range using the `follow_up_day` index on MySQL.
     *
     * @param  Builder<Appointment>  $query
     * @return Builder<Appointment>
     */
    public function scopeFollowUpBetween(Builder $query, CarbonInterface|string $from, CarbonInterface|string $to): Builder
    {
        $fromString = $from instanceof CarbonInterface ? $from->toDateString() : $from;
        $toString = $to instanceof CarbonInterface ? $to->toDateString() : $to;

        if ($query->getConnection()->getDriverName() === 'sqlite') {
            return $query
                ->whereDate('follow_up_day', '>=', $fromString)
                ->whereDate('follow_up_day', '<=', $toString);
        }

        return $query
            ->where('follow_up_day', '>=', $fromString)
            ->where('follow_up_day', '<=', $toString);
    }

    /**
     * Filter completed appointments while preserving index usage on `status`.
     *
     * @param  Builder<Appointment>  $query
     * @return Builder<Appointment>
     */
    public function scopeCompleted(Builder $query): Builder
    {
        return $query->whereIn('status', ['complete', 'Complete', 'COMPLETE']);
    }

    /**
     * Filter non-completed appointments while preserving index usage on `status`.
     *
     * @param  Builder<Appointment>  $query
     * @return Builder<Appointment>
     */
    public function scopeNotCompleted(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->whereNull('status')
                ->orWhereNotIn('status', ['complete', 'Complete', 'COMPLETE']);
        });
    }

    /**
     * Determine whether this appointment has already been completed.
     */
    public function isCompleted(): bool
    {
        return Str::lower(trim((string) ($this->status ?? ''))) === 'complete';
    }

    /**
     * Exclude waived ("Not Applicable") appointments.
     *
     * @param  Builder<Appointment>  $query
     * @return Builder<Appointment>
     */
    public function scopeNotWaived(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->whereNull('payment_type')
                ->orWhereNotIn('payment_type', ['Not Applicable', 'not applicable', 'NOT APPLICABLE']);
        });
    }

    /**
     * Restrict to appointments with a positive billable amount.
     *
     * @param  Builder<Appointment>  $query
     * @return Builder<Appointment>
     */
    public function scopeHasPositiveAmount(Builder $query): Builder
    {
        return $query
            ->whereNotNull('amount')
            ->whereNotIn('amount', ['', '0', '0.0', '0.00'])
            ->where('amount', '>', 0);
    }

    /**
     * Restrict to legacy/untracked dispensed rows (medicine_status = true, paid_amount IS NULL)
     * that count as collected revenue.
     *
     * @param  Builder<Appointment>  $query
     * @return Builder<Appointment>
     */
    public function scopeLegacyCollected(Builder $query): Builder
    {
        return $query
            ->where('medicine_status', true)
            ->notWaived()
            ->hasPositiveAmount()
            ->whereNull('paid_amount')
            ->where(function (Builder $q): void {
                $q->whereNull('payment_type')
                    ->orWhereNotIn('payment_type', ['Balance', 'balance', 'Unpaid', 'unpaid']);
            });
    }

    /**
     * Restrict to appointments with an unpaid or partially paid balance due.
     *
     * @param  Builder<Appointment>  $query
     * @return Builder<Appointment>
     */
    public function scopeWithPendingBalance(Builder $query): Builder
    {
        return $query
            ->notWaived()
            ->hasPositiveAmount()
            ->where(function (Builder $q): void {
                $q->where(function (Builder $tracked): void {
                    $tracked
                        ->whereNotNull('paid_amount')
                        ->whereIn('payment_status', ['unpaid', 'partial']);
                })->orWhere(function (Builder $legacy): void {
                    $legacy
                        ->whereNull('paid_amount')
                        ->whereIn('payment_type', ['Balance', 'balance', 'Unpaid', 'unpaid']);
                });
            });
    }

    /**
     * Compute status counts, pending balances, and collected revenue in ONE single SQL aggregate query
     * (replaces up to 8 separate cloned full-table scans on filtered/searched listings).
     *
     * @param  Builder<Appointment>  $query
     * @return array{
     *     total: int,
     *     pending: int,
     *     on_hold: int,
     *     complete: int,
     *     pending_balance_count: int,
     *     pending_balance_amount: float,
     *     revenue: ?float
     * }
     */
    public static function summaryStatsForQuery(Builder $query, bool $includeRevenue = true): array
    {
        $notWaivedSql = "(payment_type IS NULL OR LOWER(payment_type) != 'not applicable')";
        $positiveAmountSql = "(amount IS NOT NULL AND amount NOT IN ('', '0', '0.0', '0.00') AND (amount + 0) > 0)";
        $pendingBalanceSql = "({$notWaivedSql} AND {$positiveAmountSql} AND ((paid_amount IS NOT NULL AND payment_status IN ('unpaid', 'partial')) OR (paid_amount IS NULL AND LOWER(COALESCE(payment_type, '')) IN ('balance', 'unpaid'))))";
        $notCompleteSql = "(LOWER(COALESCE(status, '')) != 'complete')";

        $revenueSelect = $includeRevenue
            ? ", COALESCE(SUM(CASE
                    WHEN {$notWaivedSql} AND paid_amount IS NOT NULL AND paid_amount > 0 THEN paid_amount
                    WHEN medicine_status = 1 AND {$notWaivedSql} AND {$positiveAmountSql} AND paid_amount IS NULL AND LOWER(COALESCE(payment_type, '')) NOT IN ('balance', 'unpaid') THEN (amount + 0)
                    ELSE 0
                END), 0) AS revenue_total"
            : '';

        $row = (clone $query)
            ->toBase()
            ->selectRaw("
                COUNT(*) AS total_count,
                COALESCE(SUM(CASE WHEN on_hold = 0 AND {$notCompleteSql} THEN 1 ELSE 0 END), 0) AS pending_count,
                COALESCE(SUM(CASE WHEN on_hold = 1 AND {$notCompleteSql} THEN 1 ELSE 0 END), 0) AS on_hold_count,
                COALESCE(SUM(CASE WHEN {$pendingBalanceSql} THEN 1 ELSE 0 END), 0) AS pending_balance_count,
                COALESCE(SUM(CASE WHEN {$pendingBalanceSql} THEN (amount + 0) - COALESCE(paid_amount, 0) ELSE 0 END), 0) AS pending_balance_amount
                {$revenueSelect}
            ")
            ->first();

        $total = (int) ($row->total_count ?? 0);
        $pending = (int) ($row->pending_count ?? 0);
        $onHold = (int) ($row->on_hold_count ?? 0);

        return [
            'total' => $total,
            'pending' => $pending,
            'on_hold' => $onHold,
            'complete' => max(0, $total - $pending - $onHold),
            'pending_balance_count' => (int) ($row->pending_balance_count ?? 0),
            'pending_balance_amount' => round(max(0.0, (float) ($row->pending_balance_amount ?? 0)), 2),
            'revenue' => $includeRevenue ? round(max(0.0, (float) ($row->revenue_total ?? 0)), 2) : null,
        ];
    }

    /**
     * Sum collected revenue across an Eloquent Appointment query in a single SQL pass without hydrating models.
     *
     * @param  Builder<Appointment>  $query
     */
    public static function collectedRevenueForQuery(Builder $query): float
    {
        $notWaivedSql = "(payment_type IS NULL OR LOWER(payment_type) != 'not applicable')";
        $positiveAmountSql = "(amount IS NOT NULL AND amount NOT IN ('', '0', '0.0', '0.00') AND (amount + 0) > 0)";

        $row = (clone $query)
            ->toBase()
            ->selectRaw("
                COALESCE(SUM(CASE
                    WHEN {$notWaivedSql} AND paid_amount IS NOT NULL AND paid_amount > 0 THEN paid_amount
                    WHEN medicine_status = 1 AND {$notWaivedSql} AND {$positiveAmountSql} AND paid_amount IS NULL AND LOWER(COALESCE(payment_type, '')) NOT IN ('balance', 'unpaid') THEN (amount + 0)
                    ELSE 0
                END), 0) AS revenue_total
            ")
            ->first();

        return round(max(0.0, (float) ($row->revenue_total ?? 0)), 2);
    }

    /**
     * Compute total pending balance amount & bill count across an Eloquent Appointment query in a single SQL pass.
     *
     * @param  Builder<Appointment>  $query
     * @return array{amount: float, count: int}
     */
    public static function pendingBalanceSummaryForQuery(Builder $query): array
    {
        $row = (clone $query)
            ->withPendingBalance()
            ->toBase()
            ->selectRaw('COUNT(*) AS aggregate_count, COALESCE(SUM(amount + 0), 0) AS billed_total, COALESCE(SUM(COALESCE(paid_amount, 0)), 0) AS paid_total')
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
     * Parse stored medicines to load medicine_id, category_id, size_id keys.
     *
     * @return array<int, array<string, mixed>>
     */
    public function parsedMedicines(): array
    {
        return collect($this->medicines ?? [])
            ->map(function (mixed $med): ?array {
                if (is_string($med)) {
                    $trimmed = trim($med);

                    return $trimmed !== ''
                        ? ['id' => $trimmed, 'label' => $trimmed]
                        : null;
                }

                if (! is_array($med)) {
                    return null;
                }

                if (isset($med['id'])) {
                    $id = array_map('trim', explode('|', (string) $med['id']));
                    if (count($id) === 3) {
                        $med['medicine_id'] = $id[0];
                        $med['category_id'] = $id[1];
                        $med['size_id'] = $id[2];
                    }
                }

                return $med;
            })
            ->filter()
            ->values()
            ->all();
    }
}
