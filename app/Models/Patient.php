<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

#[Fillable([
    'name',
    'email',
    'phone',
    'normalized_phone',
    'country_code',
    'country_calling_code',
    'date_of_birth',
    'gender',
    'marital_status',
    'address',
    'city',
    'password',
    'parent_id',
    'no_show_flagged',
    'booking_blocked',
    'booking_blocked_reason',
    'no_show_flagged_at',
    'booking_blocked_at',
])]
#[Hidden(['password', 'remember_token'])]
class Patient extends Authenticatable
{
    /** @use HasFactory<PatientFactory> */
    use HasFactory, Notifiable;

    public const MARITAL_STATUS_UNMARRIED = 'unmarried';

    public const MARITAL_STATUS_MARRIED = 'married';

    public const MARITAL_STATUS_DIVORCED = 'divorced';

    public const MARITAL_STATUS_WIDOWED = 'widowed';

    public const MARITAL_STATUS_SEPARATED = 'separated';

    /** @var list<string> */
    public const MARITAL_STATUS_VALUES = [
        self::MARITAL_STATUS_UNMARRIED,
        self::MARITAL_STATUS_MARRIED,
        self::MARITAL_STATUS_DIVORCED,
        self::MARITAL_STATUS_WIDOWED,
        self::MARITAL_STATUS_SEPARATED,
    ];

    /**
     * Normalize case-variant, empty, or legacy ("single") marital status strings to canonical values.
     */
    public static function normalizeMaritalStatus(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $normalized = Str::of($value)
            ->trim()
            ->lower()
            ->replace(['-', ' '], '_')
            ->replaceMatches('/_+/', '_')
            ->toString();

        if ($normalized === '') {
            return null;
        }

        return match ($normalized) {
            'single', 'never_married' => self::MARITAL_STATUS_UNMARRIED,
            default => $normalized,
        };
    }

    /**
     * Format a stored marital status value for clinical display across admin and patient UI.
     */
    public static function formatMaritalStatus(?string $value): ?string
    {
        $normalized = self::normalizeMaritalStatus($value);

        if ($normalized === null) {
            return null;
        }

        return match ($normalized) {
            self::MARITAL_STATUS_UNMARRIED => 'Unmarried',
            self::MARITAL_STATUS_MARRIED => 'Married',
            self::MARITAL_STATUS_DIVORCED => 'Divorced',
            self::MARITAL_STATUS_WIDOWED => 'Widowed',
            self::MARITAL_STATUS_SEPARATED => 'Separated',
            default => Str::headline($normalized),
        };
    }

    protected static function booted(): void
    {
        static::saving(function (self $patient): void {
            $patient->normalized_phone = self::normalizePhoneForLookup(
                $patient->phone,
                $patient->country_calling_code,
            );
        });
    }

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'no_show_flagged' => false,
        'booking_blocked' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'password_changed_at' => 'datetime',
            'no_show_flagged' => 'boolean',
            'booking_blocked' => 'boolean',
            'no_show_flagged_at' => 'datetime',
            'booking_blocked_at' => 'datetime',
        ];
    }

    /**
     * Normalize a raw phone string into canonical lookup digits for indexed SQL queries.
     */
    public static function normalizePhoneForLookup(?string $phone, ?string $callingCode = '91'): ?string
    {
        if (! filled($phone)) {
            return null;
        }

        $raw = trim((string) $phone);
        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if ($digits === '') {
            return null;
        }

        $calling = preg_replace('/\D+/', '', (string) ($callingCode ?: '91')) ?: '91';

        if (! str_starts_with($raw, '+') && strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($raw, '+') && str_starts_with($digits, $calling) && strlen($digits) - strlen($calling) >= 7) {
            $digits = substr($digits, strlen($calling));
        }

        if (strlen($digits) < 7 || strlen($digits) > 20) {
            return null;
        }

        return $digits;
    }

    /**
     * Determine whether two phone numbers represent the same normalized number.
     */
    public static function phonesMatch(
        ?string $rawA,
        ?string $callingA,
        ?string $rawB,
        ?string $callingB,
    ): bool {
        $normA = self::normalizePhoneForLookup($rawA, $callingA);
        $normB = self::normalizePhoneForLookup($rawB, $callingB);

        if ($normA !== null && $normB !== null && $normA === $normB) {
            return true;
        }

        $digits = static fn (?string $value): string => preg_replace('/\D+/', '', (string) $value) ?? '';

        $digitsA = $digits($rawA);
        $digitsB = $digits($rawB);

        if ($digitsA === '' || $digitsB === '') {
            return false;
        }

        $codeA = $digits($callingA ?: '91') ?: '91';
        $codeB = $digits($callingB ?: '91') ?: '91';

        $fullA = str_starts_with(trim((string) $rawA), '+') ? $digitsA : $codeA.$digitsA;
        $fullB = str_starts_with(trim((string) $rawB), '+') ? $digitsB : $codeB.$digitsB;

        $localA = (str_starts_with($fullA, $codeA) && strlen($fullA) > strlen($codeA))
            ? substr($fullA, strlen($codeA))
            : $digitsA;
        $localB = (str_starts_with($fullB, $codeB) && strlen($fullB) > strlen($codeB))
            ? substr($fullB, strlen($codeB))
            : $digitsB;

        return $localA === $localB || $fullA === $fullB || $digitsA === $digitsB;
    }

    /**
     * Find an existing patient who already uses the same normalized phone number.
     */
    public static function findDuplicateByPhone(
        ?string $rawPhone,
        ?string $callingCode = '91',
        ?int $ignorePatientId = null,
    ): ?self {
        if (! filled($rawPhone)) {
            return null;
        }

        $trimmed = trim((string) $rawPhone);
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';

        if ($digits === '') {
            return null;
        }

        $calling = preg_replace('/\D+/', '', (string) ($callingCode ?: '91')) ?: '91';
        $normalized = self::normalizePhoneForLookup($trimmed, $calling);
        $withoutLeadingZero = (strlen($digits) === 11 && str_starts_with($digits, '0'))
            ? substr($digits, 1)
            : null;
        $local = (str_starts_with($digits, $calling) && strlen($digits) - strlen($calling) >= 7)
            ? substr($digits, strlen($calling))
            : $digits;
        $full = str_starts_with($trimmed, '+') ? $digits : $calling.$local;

        $lookupValues = array_values(array_unique(array_filter([
            $normalized,
            $digits,
            $withoutLeadingZero,
            $local,
            $full,
        ], static fn (?string $v): bool => $v !== null && $v !== '')));

        $candidates = static::query()
            ->select(['id', 'name', 'phone', 'normalized_phone', 'country_calling_code', 'parent_id'])
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->when($ignorePatientId !== null, fn (Builder $query) => $query->where('id', '!=', $ignorePatientId))
            ->where(function (Builder $query) use ($lookupValues): void {
                if ($lookupValues !== []) {
                    $query->whereIn('normalized_phone', $lookupValues);
                }

                $query->orWhereNull('normalized_phone');
            })
            ->get();

        return $candidates->first(
            fn (self $existing): bool => self::phonesMatch(
                $trimmed,
                $calling,
                $existing->phone,
                $existing->country_calling_code ?? '91',
            ),
        );
    }

    /**
     * Resolve the patient IDs this authenticated Care Space account is authorized to view or manage.
     *
     * Dependents (parent_id !== null) are isolated to their own profile; primary account holders
     * can view and manage themselves plus their linked dependents.
     *
     * @return list<int>
     */
    public function manageablePatientIds(): array
    {
        if ($this->parent_id !== null) {
            return [(int) $this->id];
        }

        return static::query()
            ->where('id', $this->id)
            ->orWhere('parent_id', $this->id)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Resolve the primary account holder ID for this patient's family group.
     */
    public function familyRootId(): int
    {
        return (int) ($this->parent_id ?? $this->id);
    }

    /**
     * Resolve all patient IDs belonging to this patient's household (primary holder + all dependents).
     *
     * @return list<int>
     */
    public function familyMemberIds(): array
    {
        $rootId = $this->familyRootId();

        return static::query()
            ->where('id', $rootId)
            ->orWhere('parent_id', $rootId)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Determine whether online appointment & medicine booking is blocked for this patient's entire family account.
     */
    public function isFamilyBookingBlocked(): bool
    {
        $rootId = $this->familyRootId();

        return static::query()
            ->where(function (Builder $query) use ($rootId): void {
                $query->where('id', $rootId)
                    ->orWhere('parent_id', $rootId);
            })
            ->where('booking_blocked', true)
            ->exists();
    }

    /**
     * Resolve the active booking restriction reason across this patient's family account, if any.
     */
    public function familyBookingBlockedReason(): ?string
    {
        $rootId = $this->familyRootId();

        $reason = static::query()
            ->where(function (Builder $query) use ($rootId): void {
                $query->where('id', $rootId)
                    ->orWhere('parent_id', $rootId);
            })
            ->where('booking_blocked', true)
            ->whereNotNull('booking_blocked_reason')
            ->where('booking_blocked_reason', '!=', '')
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$this->id])
            ->value('booking_blocked_reason');

        return is_string($reason) && trim($reason) !== '' ? trim($reason) : null;
    }

    /**
     * Default patient-facing message shown when online booking is restricted for a family account.
     */
    public static function defaultBookingBlockedMessage(): string
    {
        return 'Online appointment and medicine booking is currently restricted for your family account. Please contact the clinic reception for assistance.';
    }

    /**
     * Format a text value so HTML tags are stripped and the first letter of each word is capitalized.
     */
    public static function formatTitleCase(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $stripped = str_replace(['<', '>'], '', strip_tags($value));
        $cleaned = preg_replace('/[ \t]+/', ' ', trim($stripped)) ?? trim($stripped);

        if ($cleaned === '') {
            return '';
        }

        return mb_convert_case($cleaned, MB_CASE_TITLE, 'UTF-8');
    }

    /**
     * Normalize patient name in Title Case when saving to the database.
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => self::formatTitleCase($value),
        );
    }

    /**
     * Normalize patient city in Title Case when saving to the database.
     */
    protected function city(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => self::formatTitleCase($value),
        );
    }

    /**
     * Normalize patient address in Title Case when saving to the database.
     */
    protected function address(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => self::formatTitleCase($value),
        );
    }

    /**
     * Get appointments booked by patient.
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * Get missed or deleted appointments archived for this patient.
     */
    public function missedAppointments(): HasMany
    {
        return $this->hasMany(MissedAppointment::class);
    }

    /**
     * Get parent patient.
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'parent_id');
    }

    /**
     * Get child patients.
     */
    public function children(): HasMany
    {
        return $this->hasMany(Patient::class, 'parent_id');
    }

    /**
     * Get courier parcels for the patient.
     */
    public function courierParcels(): HasMany
    {
        return $this->hasMany(CourierParcel::class);
    }

    /**
     * Get medicine bookings for the patient.
     */
    public function medicineBookings(): HasMany
    {
        return $this->hasMany(MedicineBooking::class);
    }

    /**
     * Resolve the patient's effective formatted phone number, falling back to their parent.
     */
    public function effectivePhone(): ?string
    {
        $rawPhone = filled($this->phone)
            ? trim((string) $this->phone)
            : ($this->parent && filled($this->parent->phone) ? trim((string) $this->parent->phone) : null);

        if ($rawPhone === null || $rawPhone === '') {
            return null;
        }

        if (str_starts_with($rawPhone, '+')) {
            return $rawPhone;
        }

        $callingCode = filled($this->phone)
            ? ltrim((string) ($this->country_calling_code ?: '91'), '+')
            : ltrim((string) ($this->parent?->country_calling_code ?: '91'), '+');

        return "+{$callingCode} {$rawPhone}";
    }

    /**
     * Resolve the patient's effective city, falling back to their parent.
     */
    public function effectiveCity(): ?string
    {
        return filled($this->city) ? $this->city : $this->parent?->city;
    }

    /**
     * Resolve the patient's effective address, falling back to their parent.
     */
    public function effectiveAddress(): ?string
    {
        return filled($this->address) ? $this->address : $this->parent?->address;
    }

    /**
     * Scope a query to patients who currently have an unpaid or partially paid balance.
     *
     * @param  Builder<Patient>  $query
     * @return Builder<Patient>
     */
    public function scopeWithPendingBalance(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->whereHas('appointments', fn (Builder $aq): Builder => $aq->withPendingBalance())
                ->orWhereHas('medicineBookings', fn (Builder $mq): Builder => $mq->withPendingBalance())
                ->orWhereHas('courierParcels', fn (Builder $pq): Builder => $pq->standalone()->withPendingBalance());
        });
    }

    /**
     * Resolve matching patient IDs in a single LEFT JOIN pass (O(1) parent PK lookup)
     * so related tables (appointments, medicine bookings, courier parcels, certificates)
     * can filter with an indexed `WHERE patient_id IN (...)` instead of nested `WHERE EXISTS`.
     *
     * Returns `null` when more than `$maxIds` patients match so callers can safely fall back
     * to `whereHas('patient', ...)` without truncating results or hitting placeholder limits.
     *
     * @return list<int>|null
     */
    public static function matchingIdsForSearch(?string $search, int $maxIds = 500): ?array
    {
        $tokens = self::parseSearchTokens($search);

        if ($tokens === []) {
            return [];
        }

        $query = self::query()
            ->leftJoin('patients as search_parents', 'search_parents.id', '=', 'patients.parent_id')
            ->select('patients.id');

        foreach ($tokens as $token) {
            $query->where(function (Builder $q) use ($token): void {
                if (preg_match('/^#(\d+)$/', $token, $matches)) {
                    $q->where('patients.id', (int) $matches[1]);

                    return;
                }

                $escapedToken = addcslashes($token, '%_\\');
                $like = "%{$escapedToken}%";

                $q->where('patients.name', 'like', $like)
                    ->orWhere('patients.phone', 'like', $like)
                    ->orWhere('patients.email', 'like', $like)
                    ->orWhere('patients.city', 'like', $like)
                    ->orWhere('patients.address', 'like', $like)
                    ->orWhere('search_parents.name', 'like', $like)
                    ->orWhere('search_parents.phone', 'like', $like)
                    ->orWhere('search_parents.email', 'like', $like)
                    ->orWhere('search_parents.city', 'like', $like)
                    ->orWhere('search_parents.address', 'like', $like);

                $digits = preg_replace('/\D+/', '', $token) ?? '';

                if ($digits !== '') {
                    if ($digits !== $token) {
                        $digitLike = "%{$digits}%";
                        $q->orWhere('patients.phone', 'like', $digitLike)
                            ->orWhere('search_parents.phone', 'like', $digitLike);
                    }

                    $q->orWhere('patients.country_calling_code', $digits);

                    if (ctype_digit($token)) {
                        $q->orWhere('patients.id', (int) $token)
                            ->orWhere('patients.parent_id', (int) $token);
                    }

                    if (str_starts_with($token, '+') && strlen($digits) > 2) {
                        $suffix2 = '%'.substr($digits, 2).'%';
                        $suffix1 = '%'.substr($digits, 1).'%';
                        $q->orWhere('patients.phone', 'like', $suffix2)
                            ->orWhere('patients.phone', 'like', $suffix1)
                            ->orWhere('search_parents.phone', 'like', $suffix2)
                            ->orWhere('search_parents.phone', 'like', $suffix1);
                    }
                }
            });
        }

        $ids = $query
            ->limit($maxIds + 1)
            ->pluck('patients.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if (count($ids) > $maxIds) {
            return null;
        }

        return $ids;
    }

    /**
     * Apply a patient search constraint to a related model query (`appointments`, `medicine_bookings`, etc.)
     * using pre-resolved indexed `patient_id IN (...)` when bounded, falling back to `whereHas` for ultra-broad queries.
     *
     * @param  Builder<Model>  $query
     * @param  list<int>|null  $preResolvedIds
     */
    public static function applyRelationSearch(
        Builder $query,
        ?string $search,
        ?array $preResolvedIds,
        string $relation = 'patient',
        string $foreignKey = 'patient_id',
        string $boolean = 'or',
    ): void {
        if ($preResolvedIds === null) {
            if ($boolean === 'and') {
                $query->whereHas($relation, fn (Builder $pq) => $pq->search($search));
            } else {
                $query->orWhereHas($relation, fn (Builder $pq) => $pq->search($search));
            }

            return;
        }

        if ($preResolvedIds === []) {
            if ($boolean === 'and') {
                $query->whereRaw('1 = 0');
            }

            return;
        }

        if ($boolean === 'and') {
            $query->whereIn($foreignKey, $preResolvedIds);
        } else {
            $query->orWhereIn($foreignKey, $preResolvedIds);
        }
    }

    /**
     * Split a raw patient search string into at most 8 clean search tokens.
     *
     * @return list<string>
     */
    private static function parseSearchTokens(?string $search): array
    {
        $trimmed = trim((string) $search);

        if ($trimmed === '') {
            return [];
        }

        return array_values(array_slice(
            preg_split('/[\s,]+/', $trimmed, -1, PREG_SPLIT_NO_EMPTY) ?: [],
            0,
            8,
        ));
    }

    /**
     * Search patients by multi-word name, partial phone number, email, city, address, or ID
     * (including inherited parent account fields via a single parent subquery per token).
     *
     * @param  Builder<Patient>  $query
     * @return Builder<Patient>
     */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        $tokens = self::parseSearchTokens($search);

        if ($tokens === []) {
            return $query;
        }

        return $query->where(function (Builder $outer) use ($tokens): void {
            foreach ($tokens as $token) {
                $outer->where(function (Builder $q) use ($token): void {
                    if (preg_match('/^#(\d+)$/', $token, $matches)) {
                        $q->where('id', (int) $matches[1]);

                        return;
                    }

                    $escapedToken = addcslashes($token, '%_\\');
                    $like = "%{$escapedToken}%";
                    $digits = preg_replace('/\D+/', '', $token) ?? '';
                    $hasSeparateDigits = $digits !== '' && $digits !== $token;
                    $hasPlusPhone = $digits !== '' && str_starts_with($token, '+') && strlen($digits) > 2;

                    $q->where('name', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('city', 'like', $like)
                        ->orWhere('address', 'like', $like);

                    if ($digits !== '') {
                        if ($hasSeparateDigits) {
                            $q->orWhere('phone', 'like', "%{$digits}%");
                        }

                        $q->orWhere('country_calling_code', $digits);

                        if (ctype_digit($token)) {
                            $q->orWhere('id', (int) $token)
                                ->orWhere('parent_id', (int) $token);
                        }

                        if ($hasPlusPhone) {
                            $q->orWhere('phone', 'like', '%'.substr($digits, 2).'%')
                                ->orWhere('phone', 'like', '%'.substr($digits, 1).'%');
                        }
                    }

                    // Consolidate all parent-inherited checks into a single subquery per token
                    $q->orWhereHas('parent', function (Builder $pq) use ($like, $digits, $hasSeparateDigits, $hasPlusPhone): void {
                        $pq->where('name', 'like', $like)
                            ->orWhere('phone', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('city', 'like', $like)
                            ->orWhere('address', 'like', $like);

                        if ($hasSeparateDigits) {
                            $pq->orWhere('phone', 'like', "%{$digits}%");
                        }

                        if ($hasPlusPhone) {
                            $pq->orWhere('phone', 'like', '%'.substr($digits, 2).'%')
                                ->orWhere('phone', 'like', '%'.substr($digits, 1).'%');
                        }
                    });
                });
            }
        });
    }
}
