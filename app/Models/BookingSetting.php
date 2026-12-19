<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Fillable([
    'morning_slot_capacity',
    'evening_slot_capacity',
    'booking_enabled',
    'booking_open_days',
    'morning_opening_time',
    'morning_closing_time',
    'evening_opening_time',
    'evening_closing_time',
    'clinic_closures',
    'closed_days',
    'notice_enabled',
    'notice_text',
    'completed_appointment_delete_pin',
    'completed_appointment_delete_pin_date',
])]
#[Hidden([
    'completed_appointment_delete_pin',
])]
class BookingSetting extends Model
{
    public const CLINIC_TIMEZONE = 'Asia/Kolkata';

    /**
     * Get the current timestamp in the clinic's Indian Standard Time (Asia/Kolkata).
     */
    public static function clinicNow(): CarbonImmutable
    {
        return CarbonImmutable::now(self::CLINIC_TIMEZONE);
    }

    /**
     * Get today's date (start of day) in the clinic's Indian Standard Time (Asia/Kolkata).
     */
    public static function clinicToday(): CarbonImmutable
    {
        return self::clinicNow()->startOfDay();
    }

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'morning_slot_capacity' => 60,
        'evening_slot_capacity' => 20,
        'booking_enabled' => true,
        'booking_open_days' => 2,
        'notice_enabled' => false,
        'closed_days' => '[]',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'booking_enabled' => 'boolean',
            'clinic_closures' => 'array',
            'closed_days' => 'array',
            'notice_enabled' => 'boolean',
            'completed_appointment_delete_pin_date' => 'date',
        ];
    }

    /**
     * Resolve current booking settings or defaults.
     */
    public static function current(): self
    {
        return static::query()->latest('id')->first() ?? new self;
    }

    /**
     * Get slot capacity for session.
     */
    public function capacityForSession(string $session): int
    {
        return match (Str::lower($session)) {
            'morning' => (int) $this->morning_slot_capacity,
            'evening' => (int) $this->evening_slot_capacity,
            default => 0,
        };
    }

    /**
     * Determine whether clinic is closed for date/session.
     */
    public function isClosedOn(CarbonInterface $date, string $session): bool
    {
        $normalizedSession = match (Str::lower(trim($session))) {
            'm', 'morning' => 'morning',
            'e', 'evening' => 'evening',
            default => Str::lower(trim($session)),
        };

        if (is_array($this->closed_days)) {
            $closedDays = array_map('intval', $this->closed_days);
            if (in_array((int) $date->dayOfWeek, $closedDays, true)) {
                return true;
            }
        }

        $dateStr = $date->toDateString();

        foreach ($this->clinic_closures ?? [] as $closure) {
            $closureDate = substr(trim((string) Arr::get($closure, 'date', '')), 0, 10);
            if ($closureDate !== $dateStr) {
                continue;
            }

            $slots = collect(Arr::get($closure, 'slot', []))
                ->map(fn (mixed $slot): string => match (Str::lower(trim((string) $slot))) {
                    'm', 'morning' => 'morning',
                    'e', 'evening' => 'evening',
                    default => Str::lower(trim((string) $slot)),
                });

            if ($slots->contains($normalizedSession)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve the session opening timestamp for a given date and slot in IST.
     */
    public function sessionStartAt(CarbonInterface $date, string $slot): CarbonImmutable
    {
        $isEvening = in_array(Str::lower(trim($slot)), ['e', 'evening'], true);
        $openingTime = $isEvening
            ? ($this->evening_opening_time ?: '17:00:00')
            : ($this->morning_opening_time ?: '09:30:00');

        return CarbonImmutable::parse("{$date->toDateString()} {$openingTime}", self::CLINIC_TIMEZONE);
    }

    /**
     * Resolve the session closing timestamp for a given date and slot in IST.
     */
    public function sessionEndAt(CarbonInterface $date, string $slot): ?CarbonImmutable
    {
        $isEvening = in_array(Str::lower(trim($slot)), ['e', 'evening'], true);
        $closingTime = $isEvening
            ? $this->evening_closing_time
            : $this->morning_closing_time;

        if (! $closingTime) {
            return null;
        }

        return CarbonImmutable::parse("{$date->toDateString()} {$closingTime}", self::CLINIC_TIMEZONE);
    }

    /**
     * Resolve the booking cutoff timestamp for a given date and slot in IST.
     */
    public function sessionCutoffAt(CarbonInterface $date, string $slot, int $cutoffMinutes = 15): ?CarbonImmutable
    {
        $sessionEndAt = $this->sessionEndAt($date, $slot);

        return $sessionEndAt?->subMinutes($cutoffMinutes);
    }

    /**
     * Determine whether patient booking is closed for the given date and slot
     * because the session ends within the cutoff window (default 15 minutes) or has already ended.
     */
    public function isBookingCutoffPassed(CarbonInterface $date, string $slot, int $cutoffMinutes = 15, ?CarbonInterface $now = null): bool
    {
        $cutoffAt = $this->sessionCutoffAt($date, $slot, $cutoffMinutes);

        if ($cutoffAt === null) {
            return false;
        }

        $reference = $now
            ? CarbonImmutable::instance($now)->setTimezone(self::CLINIC_TIMEZONE)
            : self::clinicNow();

        return $reference->greaterThanOrEqualTo($cutoffAt);
    }

    /**
     * Determine whether all sessions on a given date are closed for patient booking
     * (due to clinic closure, zero capacity, global disable, or the 15-minute cutoff).
     */
    public function isDayClosedForBooking(CarbonInterface $date, int $cutoffMinutes = 15, ?CarbonInterface $now = null): bool
    {
        if (! $this->booking_enabled) {
            return true;
        }

        foreach (['morning', 'evening'] as $session) {
            $capacity = $this->capacityForSession($session);
            $closed = $this->isClosedOn($date, $session)
                || $this->isBookingCutoffPassed($date, $session, $cutoffMinutes, $now);

            if (! $closed && $capacity > 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Resolve how many booking days should be shown to patients.
     * When configured to 1 day and today's sessions have all closed (e.g. evening 15-minute cutoff passed),
     * automatically unlock tomorrow so patients can book for the next day.
     */
    public function effectiveBookingOpenDays(int $cutoffMinutes = 15, ?CarbonInterface $now = null): int
    {
        $configuredDays = max((int) $this->booking_open_days, 1);

        if ($configuredDays > 1 || ! $this->booking_enabled) {
            return $configuredDays;
        }

        $referenceDate = $now
            ? CarbonImmutable::instance($now)->setTimezone(self::CLINIC_TIMEZONE)->startOfDay()
            : self::clinicToday();

        return $this->isDayClosedForBooking($referenceDate, $cutoffMinutes, $now) ? 2 : 1;
    }

    /**
     * Resolve the last bookable clinic date (IST) for patients.
     */
    public function maxBookableDate(int $cutoffMinutes = 15, ?CarbonInterface $now = null): CarbonImmutable
    {
        $referenceDate = $now
            ? CarbonImmutable::instance($now)->setTimezone(self::CLINIC_TIMEZONE)->startOfDay()
            : self::clinicToday();

        return $referenceDate->addDays($this->effectiveBookingOpenDays($cutoffMinutes, $now) - 1);
    }

    /**
     * Resolve which session ('Morning' or 'Evening') should be active by default for the given time in IST.
     */
    public function activeSessionForTime(?CarbonInterface $now = null): string
    {
        $reference = $now
            ? CarbonImmutable::instance($now)->setTimezone(self::CLINIC_TIMEZONE)
            : self::clinicNow();
        $currentTime = $reference->toTimeString();

        $morningOpen = $this->morning_opening_time;
        $morningClose = $this->morning_closing_time;
        $eveningOpen = $this->evening_opening_time;
        $eveningClose = $this->evening_closing_time;

        if ($morningOpen && $morningClose && $currentTime >= $morningOpen && $currentTime <= $morningClose) {
            return 'Morning';
        }

        if ($eveningOpen && $eveningClose && $currentTime >= $eveningOpen && $currentTime <= $eveningClose) {
            return 'Evening';
        }

        if ($morningOpen && $currentTime < $morningOpen) {
            return 'Morning';
        }

        if ($morningClose && $currentTime > $morningClose && (! $eveningClose || $currentTime <= $eveningClose)) {
            return 'Evening';
        }

        if ($eveningClose && $currentTime > $eveningClose) {
            return 'Morning';
        }

        return $reference->hour < 14 ? 'Morning' : 'Evening';
    }

    /**
     * Determine whether the clinic session for the given date and slot has already started in IST.
     */
    public function hasSessionStarted(CarbonInterface $date, string $slot, ?CarbonInterface $now = null): bool
    {
        $reference = $now
            ? CarbonImmutable::instance($now)->setTimezone(self::CLINIC_TIMEZONE)
            : self::clinicNow();

        return $reference->greaterThanOrEqualTo($this->sessionStartAt($date, $slot));
    }

    /**
     * Generate a cryptographically random 4-digit numeric PIN.
     */
    public static function generateFourDigitPin(?string $avoid = null): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $pin = (string) random_int(1000, 9999);

            if ($avoid === null || $pin !== $avoid) {
                return $pin;
            }
        }

        return (string) random_int(1000, 9999);
    }

    /**
     * Ensure booking settings has an active 4-digit delete PIN generated for today (IST).
     */
    public static function ensureTodayDeletePin(): self
    {
        $today = self::clinicToday()->toDateString();

        return DB::transaction(function () use ($today): self {
            $settings = static::query()->latest('id')->lockForUpdate()->first();

            if (! $settings) {
                $settings = new self;
            }

            $currentPin = (string) ($settings->completed_appointment_delete_pin ?? '');
            $generatedDate = $settings->completed_appointment_delete_pin_date?->toDateString();

            if (preg_match('/^\d{4}$/', $currentPin) !== 1 || $generatedDate !== $today) {
                $settings->completed_appointment_delete_pin = self::generateFourDigitPin($currentPin !== '' ? $currentPin : null);
                $settings->completed_appointment_delete_pin_date = $today;
                $settings->save();
            }

            return $settings;
        });
    }

    /**
     * Rotate and persist a fresh 4-digit delete PIN for today (IST).
     */
    public static function rotateDeletePin(): self
    {
        $today = self::clinicToday()->toDateString();

        return DB::transaction(function () use ($today): self {
            $settings = static::query()->latest('id')->lockForUpdate()->first() ?? new self;
            $previousPin = is_string($settings->completed_appointment_delete_pin)
                ? $settings->completed_appointment_delete_pin
                : null;

            $settings->completed_appointment_delete_pin = self::generateFourDigitPin($previousPin);
            $settings->completed_appointment_delete_pin_date = $today;
            $settings->save();

            return $settings;
        });
    }

    /**
     * Verify a candidate 4-digit PIN against today's active completed-appointment delete PIN.
     */
    public static function verifyDeletePin(?string $candidate): bool
    {
        $normalized = trim((string) ($candidate ?? ''));

        if (preg_match('/^\d{4}$/', $normalized) !== 1) {
            return false;
        }

        $expected = (string) (self::ensureTodayDeletePin()->completed_appointment_delete_pin ?? '');

        if (preg_match('/^\d{4}$/', $expected) !== 1) {
            return false;
        }

        return hash_equals($expected, $normalized);
    }

    /**
     * Derive the 4-digit Waiting-Room QR Walk-In PIN by incrementing the daily Delete PIN by 1 (mod 10000).
     */
    public static function deriveWalkInPinFromDeletePin(?string $deletePin): string
    {
        $normalized = trim((string) ($deletePin ?? ''));

        if (preg_match('/^\d{4}$/', $normalized) !== 1) {
            $normalized = (string) (self::ensureTodayDeletePin()->completed_appointment_delete_pin ?? '0000');
        }

        return sprintf('%04d', (((int) $normalized) + 1) % 10000);
    }

    /**
     * Return today's active 4-digit Waiting-Room QR Walk-In PIN (IST).
     */
    public static function currentWalkInPin(): string
    {
        $settings = self::ensureTodayDeletePin();

        return self::deriveWalkInPinFromDeletePin($settings->completed_appointment_delete_pin);
    }

    /**
     * Verify a candidate 4-digit PIN against today's active Waiting-Room QR Walk-In PIN.
     */
    public static function verifyWalkInPin(?string $candidate): bool
    {
        $normalized = trim((string) ($candidate ?? ''));

        if (preg_match('/^\d{4}$/', $normalized) !== 1) {
            return false;
        }

        return hash_equals(self::currentWalkInPin(), $normalized);
    }

    /**
     * Compute a daily HMAC signature binding a verified walk-in browser session to the current Walk-In PIN.
     */
    public static function walkInPinSessionSignature(?self $settings = null): string
    {
        $resolved = $settings ?? self::ensureTodayDeletePin();
        $walkInPin = self::deriveWalkInPinFromDeletePin($resolved->completed_appointment_delete_pin);
        $pinDate = $resolved->completed_appointment_delete_pin_date?->toDateString()
            ?? self::clinicToday()->toDateString();

        return hash_hmac('sha256', "{$walkInPin}|{$pinDate}", (string) config('app.key'));
    }
}
