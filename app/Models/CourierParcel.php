<?php

namespace App\Models;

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
    'parcel_status',
    'parcel_date',
    'amount',
    'paid_amount',
    'payment_type',
    'payment_status',
    'payment_settled_at',
    'medicines',
    'address',
    'complaints',
    'days_prescription',
    'notes',
    'delivered_date',
    'instructions_given',
    'instruction_note',
])]
class CourierParcel extends Model
{
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parcel_date' => 'date',
            'delivered_date' => 'date',
            'instructions_given' => 'boolean',
            'medicines' => 'array',
            'amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'payment_settled_at' => 'datetime',
            'days_prescription' => 'integer',
        ];
    }

    /**
     * Get the patient associated with this parcel.
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * Optional medicine booking linked to this courier parcel.
     */
    public function medicineBooking(): HasOne
    {
        return $this->hasOne(MedicineBooking::class, 'courier_parcel_id');
    }

    /**
     * Payment transactions recorded for this courier parcel.
     */
    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class, 'payable_id')
            ->where('payable_type', PaymentTransaction::SOURCE_COURIER_PARCEL)
            ->orderByDesc('collected_at')
            ->orderByDesc('id');
    }

    /**
     * Determine whether this parcel charge was waived ("Not Applicable").
     */
    public function isPaymentWaived(): bool
    {
        return Str::lower(trim((string) ($this->payment_type ?? ''))) === 'not applicable';
    }

    /**
     * Resolve the total collected amount for this courier parcel.
     */
    public function collectedAmount(): float
    {
        if ($this->isPaymentWaived()) {
            return 0.0;
        }

        if ($this->paid_amount !== null) {
            return round(max(0.0, (float) $this->paid_amount), 2);
        }

        if ($this->payment_status === 'paid') {
            return round(max(0.0, (float) ($this->amount ?? 0)), 2);
        }

        return 0.0;
    }

    /**
     * Resolve the outstanding balance due for this courier parcel.
     */
    public function balanceDue(): float
    {
        if ($this->isPaymentWaived() || $this->payment_status === 'paid') {
            return 0.0;
        }

        $total = round(max(0.0, (float) ($this->amount ?? 0)), 2);
        if ($total <= 0.0) {
            return 0.0;
        }

        $paid = $this->paid_amount !== null ? max(0.0, (float) $this->paid_amount) : 0.0;

        return round(max(0.0, $total - $paid), 2);
    }

    /**
     * Determine whether this courier parcel has an outstanding balance due.
     */
    public function hasPendingBalance(): bool
    {
        return $this->balanceDue() > 0.0;
    }

    /**
     * Exclude waived ("Not Applicable") courier parcels.
     *
     * @param  Builder<CourierParcel>  $query
     * @return Builder<CourierParcel>
     */
    public function scopeNotWaived(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->whereNull('payment_type')
                ->orWhereNotIn('payment_type', ['Not Applicable', 'not applicable', 'NOT APPLICABLE']);
        });
    }

    /**
     * Restrict to standalone courier parcels not linked to a MedicineBooking.
     *
     * @param  Builder<CourierParcel>  $query
     * @return Builder<CourierParcel>
     */
    public function scopeStandalone(Builder $query): Builder
    {
        return $query->doesntHave('medicineBooking');
    }

    /**
     * Restrict to courier parcels with an unpaid or partially paid balance due.
     *
     * @param  Builder<CourierParcel>  $query
     * @return Builder<CourierParcel>
     */
    public function scopeWithPendingBalance(Builder $query): Builder
    {
        return $query
            ->notWaived()
            ->where('payment_status', '!=', 'paid')
            ->whereNotNull('amount')
            ->where('amount', '>', 0);
    }

    /**
     * Sum collected revenue across an Eloquent CourierParcel query without hydrating models.
     *
     * @param  Builder<CourierParcel>  $query
     */
    public static function collectedRevenueForQuery(Builder $query): float
    {
        $notWaived = (clone $query)->notWaived();

        $tracked = (float) (clone $notWaived)
            ->whereNotNull('paid_amount')
            ->where('paid_amount', '>', 0)
            ->sum('paid_amount');

        $legacyPaid = (float) (clone $notWaived)
            ->whereNull('paid_amount')
            ->where('payment_status', 'paid')
            ->where('amount', '>', 0)
            ->sum('amount');

        return round($tracked + $legacyPaid, 2);
    }

    /**
     * Compute total pending balance amount & parcel count across an Eloquent CourierParcel query.
     *
     * @param  Builder<CourierParcel>  $query
     * @return array{amount: float, count: int}
     */
    public static function pendingBalanceSummaryForQuery(Builder $query): array
    {
        $pending = (clone $query)->withPendingBalance();
        $count = (clone $pending)->count();

        if ($count === 0) {
            return ['amount' => 0.0, 'count' => 0];
        }

        $billed = (float) (clone $pending)->sum('amount');
        $paid = (float) (clone $pending)->sum('paid_amount');

        return [
            'amount' => round(max(0.0, $billed - $paid), 2),
            'count' => $count,
        ];
    }
}
