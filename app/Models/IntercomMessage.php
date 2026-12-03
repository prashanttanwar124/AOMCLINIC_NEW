<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\IntercomMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable([
    'sender_id',
    'sender_name',
    'sender_role',
    'target_role',
    'kind',
    'body',
    'acknowledged_at',
    'acknowledged_by_id',
    'acknowledged_by_name',
    'acknowledged_by_role',
])]
class IntercomMessage extends Model
{
    /** @use HasFactory<IntercomMessageFactory> */
    use HasFactory;

    public const TARGET_ALL = 'all';

    public const TARGET_DOCTOR = 'doctor';

    public const TARGET_RECEPTION = 'reception';

    public const TARGET_PHARMACY = 'pharmacy';

    /**
     * Allowed target roles for clinic intercom alerts.
     *
     * @var array<int, string>
     */
    public const TARGETS = [
        self::TARGET_ALL,
        self::TARGET_DOCTOR,
        self::TARGET_RECEPTION,
        self::TARGET_PHARMACY,
    ];

    public const KIND_PING = 'ping';

    public const KIND_REPLY = 'reply';

    public const KIND_QUESTION = 'question';

    public const KIND_ACKNOWLEDGEMENT = 'acknowledgement';

    public const KIND_CUSTOM = 'custom';

    /**
     * Allowed message kinds for clinic intercom entries.
     *
     * @var array<int, string>
     */
    public const KINDS = [
        self::KIND_PING,
        self::KIND_REPLY,
        self::KIND_QUESTION,
        self::KIND_ACKNOWLEDGEMENT,
        self::KIND_CUSTOM,
    ];

    /**
     * Role priority order when resolving a user's primary intercom role.
     *
     * @var array<int, string>
     */
    private const ROLE_PRIORITY = [
        'doctor',
        'reception',
        'pharmacy',
        'staff',
        'admin',
    ];

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'target_role' => self::TARGET_ALL,
        'kind' => self::KIND_CUSTOM,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'acknowledged_at' => 'datetime',
        ];
    }

    /**
     * Get the user who sent this intercom message.
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * Get the user who acknowledged this intercom message.
     */
    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by_id');
    }

    /**
     * Scope messages to a specific clinic shift date in IST (Asia/Kolkata).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForShiftDate(Builder $query, CarbonInterface $date): Builder
    {
        $appTimezone = (string) config('app.timezone', BookingSetting::CLINIC_TIMEZONE);
        $shiftStart = CarbonImmutable::instance($date)
            ->setTimezone(BookingSetting::CLINIC_TIMEZONE)
            ->startOfDay();
        $start = $shiftStart->setTimezone($appTimezone);
        $nextDayStart = $shiftStart->addDay()->setTimezone($appTimezone);

        return $query
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $nextDayStart);
    }

    /**
     * Scope messages to today's clinic shift in IST.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeTodayShift(Builder $query): Builder
    {
        return $this->scopeForShiftDate($query, BookingSetting::clinicToday());
    }

    /**
     * Scope messages created prior to today's clinic shift start in IST.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeBeforeTodayShift(Builder $query): Builder
    {
        $appTimezone = (string) config('app.timezone', BookingSetting::CLINIC_TIMEZONE);
        $todayStart = BookingSetting::clinicToday()->setTimezone($appTimezone);

        return $query->where('created_at', '<', $todayStart);
    }

    /**
     * Resolve the primary intercom role label for a given staff user.
     */
    public static function resolvePrimaryRoleForUser(User $user): string
    {
        $roles = $user->getRoleNames()
            ->map(fn (string $role): string => Str::lower(trim($role)))
            ->filter()
            ->values();

        foreach (self::ROLE_PRIORITY as $priorityRole) {
            if ($roles->contains($priorityRole)) {
                return $priorityRole;
            }
        }

        $firstRole = $roles->first();

        return is_string($firstRole) && $firstRole !== '' ? $firstRole : 'staff';
    }

    /**
     * Format the intercom message for API and Reverb broadcast payloads.
     *
     * @return array{
     *     id: int,
     *     senderId: int,
     *     senderName: string,
     *     senderRole: string,
     *     targetRole: string,
     *     kind: string,
     *     body: string,
     *     acknowledgedAt: string|null,
     *     acknowledgedById: int|null,
     *     acknowledgedByName: string|null,
     *     acknowledgedByRole: string|null,
     *     createdAt: string|null,
     *     timeLabel: string|null,
     *     dateLabel: string|null,
     *     isToday: bool,
     * }
     */
    public function toPayload(): array
    {
        $createdAtIst = $this->created_at?->copy()->timezone(BookingSetting::CLINIC_TIMEZONE);

        return [
            'id' => $this->id,
            'senderId' => $this->sender_id,
            'senderName' => $this->sender_name,
            'senderRole' => $this->sender_role,
            'targetRole' => $this->target_role,
            'kind' => $this->kind,
            'body' => $this->body,
            'acknowledgedAt' => $this->acknowledged_at?->toIso8601String(),
            'acknowledgedById' => $this->acknowledged_by_id,
            'acknowledgedByName' => $this->acknowledged_by_name,
            'acknowledgedByRole' => $this->acknowledged_by_role,
            'createdAt' => $this->created_at?->toIso8601String(),
            'timeLabel' => $createdAtIst?->format('h:i A'),
            'dateLabel' => $createdAtIst?->format('d M Y'),
            'isToday' => $createdAtIst !== null && $createdAtIst->isSameDay(BookingSetting::clinicToday()),
        ];
    }
}
