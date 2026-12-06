<?php

namespace App\Models;

use Database\Factories\AppointmentVitalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'appointment_id',
    'temperature',
    'weight',
    'blood_pressure',
    'pulse_rate',
    'spo2',
    'medical_history',
    'medical_history_other',
    'notes',
])]
class AppointmentVital extends Model
{
    /** @use HasFactory<AppointmentVitalFactory> */
    use HasFactory;

    /**
     * Standardized quick-select medical history conditions recorded with vitals.
     *
     * @var list<string>
     */
    public const MEDICAL_HISTORY_OPTIONS = [
        'Hypertension',
        'Diabetes mellitus',
        'Rheumatism/Arthritis',
        'IBS',
        'Gastric/Acidity',
        'Cholesterol',
        'Kidney disease',
        'Liver disease',
        'Prostate',
        'Gout',
        'Paralysis',
        'Thyroid',
        'Piles/Fissure/Fistula',
        'Skin allergy',
        'Lungs disease',
        'PCOD/Hormonal disorder',
        'Others',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'medical_history' => 'array',
        ];
    }

    /**
     * Get the appointment that owns the vitals.
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }
}
