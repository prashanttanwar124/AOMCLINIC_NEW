<?php

namespace App\Models;

use Database\Factories\MedicineBookingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable([
    'patient_id',
    'booked_by_patient_id',
    'booked_by_user_id',
    'fulfilled_by_user_id',
    'courier_parcel_id',
    'request_type',
    'fulfillment_type',
    'status',
    'preferred_date',
    'preferred_session',
    'delivery_address',
    'requested_days',
    'complaints',
    'medicines',
    'days_prescription',
    'follow_up_date',
    'medication_instructions',
    'staff_notes',
    'amount',
    'payment_type',
    'payment_status',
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

    /** @var array<int, string> */
    public const STOCK_DEDUCTED_STATUSES = [
        self::STATUS_READY,
        self::STATUS_DISPATCHED,
        self::STATUS_COMPLETED,
    ];

    public const REQUEST_REPEAT = 'repeat';

    public const REQUEST_NEW_COMPLAINTS = 'new_complaints';

    public const FULFILLMENT_PICKUP = 'pickup';

    public const FULFILLMENT_COURIER = 'courier';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'preferred_date' => 'date',
            'follow_up_date' => 'date',
            'requested_days' => 'integer',
            'days_prescription' => 'integer',
            'medicines' => 'array',
            'amount' => 'decimal:2',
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
     * Human-readable label for status.
     */
    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Pending Review',
            self::STATUS_READY => 'Ready for Pickup',
            self::STATUS_DISPATCHED => 'Dispatched',
            self::STATUS_COMPLETED => 'Completed',
            self::STATUS_CANCELLED => 'Cancelled',
            default => Str::headline((string) $this->status),
        };
    }

    /**
     * Human-readable label for request type.
     */
    public function requestTypeLabel(): string
    {
        return match ($this->request_type) {
            self::REQUEST_NEW_COMPLAINTS => 'New Complaints',
            default => 'Repeat Ongoing Medicine',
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
            'statusLabel' => $booking->statusLabel(),
            'fulfillmentType' => $booking->fulfillment_type,
            'fulfillmentLabel' => $booking->fulfillmentTypeLabel(),
            'requestType' => $booking->request_type,
            'requestTypeLabel' => $booking->requestTypeLabel(),
            'preferredDate' => $booking->preferred_date?->format('d M Y'),
            'preferredSession' => $booking->preferred_session ? Str::title($booking->preferred_session) : null,
            'requestedDays' => $booking->requested_days,
        ];
    }
}
