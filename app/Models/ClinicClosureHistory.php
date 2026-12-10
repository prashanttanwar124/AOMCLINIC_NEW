<?php

namespace App\Models;

use Database\Factories\ClinicClosureHistoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'closure_date',
    'slots',
    'closure_type',
    'status',
    'reason',
    'created_by',
    'updated_by',
    'cancelled_at',
])]
class ClinicClosureHistory extends Model
{
    /** @use HasFactory<ClinicClosureHistoryFactory> */
    use HasFactory;

    public const TYPE_SCHEDULED_DATE = 'scheduled_date';

    public const TYPE_BOOKING_PAUSED = 'booking_paused';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'closure_date' => 'date',
            'slots' => 'array',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * Get the staff user who recorded this closure.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the staff user who last updated this closure record.
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
