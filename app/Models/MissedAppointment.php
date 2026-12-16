<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\MissedAppointmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable([
    'patient_id',
    'patient_name',
    'patient_phone',
    'original_appointment_id',
    'appointment_date',
    'slot',
    'appointment_number',
    'appointment_order',
    'appointment_type',
    'last_status',
    'source',
    'deleted_by_user_id',
    'purpose_of_appointment',
    'booked_at',
    'archived_at',
])]
class MissedAppointment extends Model
{
    /** @use HasFactory<MissedAppointmentFactory> */
    use HasFactory;

    public const SOURCE_NIGHTLY_CLEANUP = 'nightly_cleanup';

    public const SOURCE_STAFF_DELETED = 'staff_deleted';

    public const STATUS_PENDING = 'pending';

    public const STATUS_ON_HOLD = 'on_hold';

    public const STATUS_COMPLETE = 'complete';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'last_status' => self::STATUS_PENDING,
        'source' => self::SOURCE_NIGHTLY_CLEANUP,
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
            'appointment_order' => 'integer',
            'booked_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * Archive an appointment into the missed_appointments log right before deletion.
     */
    public static function archiveFromAppointment(
        Appointment $appointment,
        string $source,
        ?User $deletedBy = null,
    ): self {
        $appointment->loadMissing('patient.parent');
        $patient = $appointment->patient;

        $normalizedStatus = Str::lower(trim((string) ($appointment->status ?? '')));
        $lastStatus = match (true) {
            $normalizedStatus === 'complete' => self::STATUS_COMPLETE,
            (bool) $appointment->on_hold || $normalizedStatus === 'hold' => self::STATUS_ON_HOLD,
            default => self::STATUS_PENDING,
        };

        return static::query()->create([
            'patient_id' => $appointment->patient_id,
            'patient_name' => $patient?->name ?? 'Walk-in Patient',
            'patient_phone' => $patient?->effectivePhone(),
            'original_appointment_id' => $appointment->id,
            'appointment_date' => $appointment->appointment_date?->toDateString(),
            'slot' => $appointment->slot,
            'appointment_number' => $appointment->appointment_number,
            'appointment_order' => $appointment->appointment_order !== null ? (int) $appointment->appointment_order : null,
            'appointment_type' => $appointment->appointment_type,
            'last_status' => $lastStatus,
            'source' => $source,
            'deleted_by_user_id' => $deletedBy?->id,
            'purpose_of_appointment' => $appointment->purpose_of_appointment,
            'booked_at' => $appointment->created_at,
            'archived_at' => now(),
        ]);
    }

    /**
     * Patient associated with this archived appointment.
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * Staff member who manually deleted the appointment, when applicable.
     */
    public function deletedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by_user_id');
    }

    /**
     * Filter records from a starting appointment date (inclusive).
     *
     * @param  Builder<MissedAppointment>  $query
     * @return Builder<MissedAppointment>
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
     * Filter records up to an ending appointment date (inclusive).
     *
     * @param  Builder<MissedAppointment>  $query
     * @return Builder<MissedAppointment>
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
     * Human-readable label for the archive source.
     */
    public function sourceLabel(): string
    {
        return match ($this->source) {
            self::SOURCE_STAFF_DELETED => 'Deleted by Staff',
            default => '11:55 PM Cleanup',
        };
    }

    /**
     * Human-readable label for the status before deletion.
     */
    public function lastStatusLabel(): string
    {
        return match ($this->last_status) {
            self::STATUS_ON_HOLD => 'On Hold',
            self::STATUS_COMPLETE => 'Completed',
            default => 'Pending',
        };
    }
}
