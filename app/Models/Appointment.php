<?php

namespace App\Models;

use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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
    'amount',
    'purpose_of_appointment',
    'chief_complaint',
    'present_complaint',
    'associated_complaint',
    'diagnosis',
    'treatment',
    'medication_instructions',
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
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'payment_type' => 'Cash',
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
     * Find an active (uncompleted) upcoming appointment for the given patient in IST.
     */
    public static function activeUpcomingForPatient(
        int $patientId,
        ?int $excludeAppointmentId = null,
        bool $lockForUpdate = false,
    ): ?self {
        $query = self::query()
            ->where('patient_id', $patientId)
            ->whereDate('appointment_date', '>=', BookingSetting::clinicToday()->toDateString())
            ->whereRaw("LOWER(COALESCE(status, '')) != ?", ['complete'])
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
