<?php

namespace App\Models;

use Database\Factories\AppointmentRubricChartFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'appointment_id',
    'uploaded_by',
    'file_path',
    'original_name',
    'mime_type',
    'file_size',
    'caption',
])]
class AppointmentRubricChart extends Model
{
    /** @use HasFactory<AppointmentRubricChartFactory> */
    use HasFactory;

    /**
     * Disk used to store private clinical rubric chart images.
     */
    public const STORAGE_DISK = 'local';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
        ];
    }

    /**
     * Get the appointment that owns this rubric chart.
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /**
     * Get the staff member who uploaded this rubric chart.
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * Format the file size into a compact human-readable label.
     */
    public function formattedFileSize(): string
    {
        $bytes = max(0, (int) $this->file_size);

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1).' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0).' KB';
        }

        return $bytes.' B';
    }
}
