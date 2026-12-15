<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'patient_id',
    'payable_type',
    'payable_id',
    'amount',
    'payment_method',
    'kind',
    'notes',
    'collected_by_user_id',
    'collected_at',
])]
class PaymentTransaction extends Model
{
    public const SOURCE_APPOINTMENT = 'appointment';

    public const SOURCE_MEDICINE_BOOKING = 'medicine_booking';

    public const SOURCE_COURIER_PARCEL = 'courier_parcel';

    public const KIND_INITIAL = 'initial';

    public const KIND_SETTLEMENT = 'settlement';

    /** @var list<string> */
    public const SETTLEMENT_METHODS = [
        'Cash',
        'UPI',
        'Net Banking',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'collected_at' => 'datetime',
        ];
    }

    /**
     * Patient associated with this payment transaction.
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * Staff user who collected this payment.
     */
    public function collectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by_user_id');
    }
}
