<?php

namespace App\Services;

use App\Models\PasswordResetOtp;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OtpPasswordResetService
{
    public function __construct(
        private readonly SmsGatewayService $smsGateway,
    ) {}

    /**
     * Resolve an admin/staff user by email or mobile number.
     *
     * @return array{
     *     user: User|null,
     *     mobile: string|null,
     *     error: string|null,
     * }
     */
    public function resolveAdminAccount(string $identifier): array
    {
        $trimmed = trim($identifier);

        if ($trimmed === '') {
            return [
                'user' => null,
                'mobile' => null,
                'error' => 'Please enter your registered mobile number or email address.',
            ];
        }

        if (filter_var($trimmed, FILTER_VALIDATE_EMAIL)) {
            $email = Str::lower($trimmed);
            $user = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();

            if (! $user) {
                return [
                    'user' => null,
                    'mobile' => null,
                    'error' => 'No staff account was found with that email address.',
                ];
            }

            $mobile = $this->smsGateway->normalizeMobile($user->phone);

            if ($mobile === null) {
                return [
                    'user' => $user,
                    'mobile' => null,
                    'error' => 'No mobile number is linked to this staff account. Please ask an administrator to add your phone number or reset your password.',
                ];
            }

            return [
                'user' => $user,
                'mobile' => $mobile,
                'error' => null,
            ];
        }

        $submittedMobile = $this->smsGateway->normalizeMobile($trimmed);

        if ($submittedMobile === null) {
            return [
                'user' => null,
                'mobile' => null,
                'error' => 'Please enter a valid 10-digit mobile number or email address.',
            ];
        }

        $user = User::query()
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->cursor()
            ->first(fn (User $candidate): bool => $this->smsGateway->normalizeMobile($candidate->phone) === $submittedMobile);

        if (! $user) {
            return [
                'user' => null,
                'mobile' => null,
                'error' => 'No staff account was found with that mobile number.',
            ];
        }

        return [
            'user' => $user,
            'mobile' => $submittedMobile,
            'error' => null,
        ];
    }

    /**
     * Resolve patient account(s) by mobile number or email address.
     *
     * @return array{
     *     patient_ids: array<int, int>,
     *     mobile: string|null,
     *     error: string|null,
     * }
     */
    public function resolvePatientAccounts(string $identifier): array
    {
        $trimmed = trim($identifier);

        if ($trimmed === '') {
            return [
                'patient_ids' => [],
                'mobile' => null,
                'error' => 'Please enter your registered mobile number or email address.',
            ];
        }

        if (filter_var($trimmed, FILTER_VALIDATE_EMAIL)) {
            $email = Str::lower($trimmed);
            $patient = Patient::query()
                ->with('parent:id,phone,country_calling_code')
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();

            if (! $patient) {
                return [
                    'patient_ids' => [],
                    'mobile' => null,
                    'error' => 'No patient account was found with that email address.',
                ];
            }

            $rawPhone = filled($patient->phone) ? $patient->phone : $patient->parent?->phone;
            $mobile = $this->smsGateway->normalizeMobile($rawPhone);

            if ($mobile === null) {
                return [
                    'patient_ids' => [],
                    'mobile' => null,
                    'error' => 'No mobile number is linked to this patient account. Please contact the clinic desk for help.',
                ];
            }

            return [
                'patient_ids' => [$patient->id],
                'mobile' => $mobile,
                'error' => null,
            ];
        }

        $submittedMobile = $this->smsGateway->normalizeMobile($trimmed);

        if ($submittedMobile === null) {
            return [
                'patient_ids' => [],
                'mobile' => null,
                'error' => 'Please enter a valid 10-digit mobile number or email address.',
            ];
        }

        $lookupValues = array_values(array_unique(array_filter([
            $submittedMobile,
            Patient::normalizePhoneForLookup($submittedMobile),
            Patient::normalizePhoneForLookup($trimmed),
        ])));
        $legacySuffix = substr($submittedMobile, -10);
        $legacyShortSuffix = strlen($legacySuffix) >= 4 ? substr($legacySuffix, -4) : $legacySuffix;

        /** @var Collection<int, Patient> $matchingPatients */
        $matchingPatients = Patient::query()
            ->where(function (Builder $query) use ($lookupValues, $legacySuffix, $legacyShortSuffix): void {
                $query->whereIn('normalized_phone', $lookupValues)
                    ->orWhere(function (Builder $legacyQuery) use ($legacySuffix, $legacyShortSuffix): void {
                        $legacyQuery->whereNull('normalized_phone')
                            ->whereNotNull('phone')
                            ->where('phone', '!=', '')
                            ->where(function (Builder $phoneQuery) use ($legacySuffix, $legacyShortSuffix): void {
                                $phoneQuery->where('phone', 'like', '%'.addcslashes($legacySuffix, '%_\\'))
                                    ->orWhere('phone', 'like', '%'.addcslashes($legacyShortSuffix, '%_\\').'%');
                            });
                    });
            })
            ->get(['id', 'parent_id', 'phone', 'normalized_phone', 'country_calling_code', 'password'])
            ->filter(fn (Patient $candidate): bool => $this->matchesPatientPhone($candidate, $submittedMobile))
            ->values();

        if ($matchingPatients->isEmpty()) {
            return [
                'patient_ids' => [],
                'mobile' => null,
                'error' => 'No patient account was found with that mobile number.',
            ];
        }

        $withPasswords = $matchingPatients->filter(
            fn (Patient $candidate): bool => filled($candidate->getAuthPassword()),
        );

        if ($withPasswords->isNotEmpty()) {
            return [
                'patient_ids' => $withPasswords->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
                'mobile' => $submittedMobile,
                'error' => null,
            ];
        }

        $primaryAccounts = $matchingPatients->filter(
            fn (Patient $candidate): bool => $candidate->parent_id === null,
        );

        $targets = $primaryAccounts->isNotEmpty() ? $primaryAccounts : $matchingPatients;

        return [
            'patient_ids' => $targets->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
            'mobile' => $submittedMobile,
            'error' => null,
        ];
    }

    /**
     * Build a deterministic SHA-256 hash binding an OTP to its reset scope and target IDs.
     *
     * @param  array<int, int|string>  $ids
     */
    public function buildTargetHash(string $scope, array $ids): string
    {
        $sortedIntIds = array_values(array_unique(array_map(
            static fn (int|string $id): int => (int) $id,
            $ids,
        )));
        sort($sortedIntIds, SORT_NUMERIC);

        return hash('sha256', $scope.':'.implode(',', $sortedIntIds));
    }

    /**
     * Issue and send a 6-digit SMS OTP for the given scope and mobile number.
     *
     * @return array{
     *     success: bool,
     *     otp_id: int|null,
     *     error: string|null,
     *     cooldown_seconds: int,
     *     resend_available_at: int|null,
     *     masked_mobile: string,
     * }
     */
    public function issueOtp(
        string $scope,
        string $mobile,
        ?string $ipAddress = null,
        ?string $targetHash = null,
    ): array {
        $maskedMobile = $this->maskMobile($mobile);

        try {
            return Cache::lock("otp-issue:{$scope}:{$mobile}", 10)->block(
                5,
                function () use ($scope, $mobile, $ipAddress, $targetHash, $maskedMobile): array {
                    $recentOtp = PasswordResetOtp::query()
                        ->where('scope', $scope)
                        ->where('mobile', $mobile)
                        ->whereNull('failed_at')
                        ->latest('id')
                        ->first();

                    if ($recentOtp !== null && $recentOtp->created_at !== null) {
                        $cooldownUntil = $recentOtp->created_at->copy()->addSeconds(PasswordResetOtp::RESEND_COOLDOWN_SECONDS);

                        if ($cooldownUntil->isFuture()) {
                            $remaining = max(1, (int) ceil(now()->diffInSeconds($cooldownUntil, false)));

                            return [
                                'success' => false,
                                'otp_id' => null,
                                'error' => "Please wait {$remaining} seconds before requesting another OTP.",
                                'cooldown_seconds' => $remaining,
                                'resend_available_at' => $cooldownUntil->getTimestamp(),
                                'masked_mobile' => $maskedMobile,
                            ];
                        }
                    }

                    PasswordResetOtp::query()
                        ->where('scope', $scope)
                        ->where('mobile', $mobile)
                        ->whereNull('consumed_at')
                        ->update(['consumed_at' => now()]);

                    $otp = (string) random_int(100000, 999999);

                    $record = PasswordResetOtp::query()->create([
                        'scope' => $scope,
                        'mobile' => $mobile,
                        'target_hash' => $targetHash,
                        'otp_hash' => Hash::make($otp),
                        'attempts' => 0,
                        'expires_at' => now()->addMinutes(PasswordResetOtp::TTL_MINUTES),
                        'ip_address' => $ipAddress,
                    ]);

                    $smsResult = $this->smsGateway->sendPasswordResetOtp($mobile, $otp);

                    if (! $smsResult['success']) {
                        $now = now();
                        $record->update([
                            'consumed_at' => $now,
                            'failed_at' => $now,
                        ]);

                        Log::warning('Password reset OTP SMS failed.', [
                            'scope' => $scope,
                            'mobile' => $maskedMobile,
                            'error' => $smsResult['error'],
                        ]);

                        return [
                            'success' => false,
                            'otp_id' => null,
                            'error' => $smsResult['error'] ?: 'Unable to send OTP right now. Please try again shortly.',
                            'cooldown_seconds' => 0,
                            'resend_available_at' => null,
                            'masked_mobile' => $maskedMobile,
                        ];
                    }

                    Log::info('Password reset OTP SMS sent.', [
                        'scope' => $scope,
                        'mobile' => $maskedMobile,
                        'transaction_id' => $smsResult['transaction_id'],
                    ]);

                    return [
                        'success' => true,
                        'otp_id' => $record->id,
                        'error' => null,
                        'cooldown_seconds' => PasswordResetOtp::RESEND_COOLDOWN_SECONDS,
                        'resend_available_at' => CarbonImmutable::now()
                            ->addSeconds(PasswordResetOtp::RESEND_COOLDOWN_SECONDS)
                            ->getTimestamp(),
                        'masked_mobile' => $maskedMobile,
                    ];
                },
            );
        } catch (LockTimeoutException) {
            return [
                'success' => false,
                'otp_id' => null,
                'error' => 'Another OTP request is already in progress. Please wait a moment and try again.',
                'cooldown_seconds' => 0,
                'resend_available_at' => null,
                'masked_mobile' => $maskedMobile,
            ];
        }
    }

    /**
     * Verify a 6-digit OTP for the given scope and mobile number.
     *
     * @return array{
     *     success: bool,
     *     otp: PasswordResetOtp|null,
     *     error: string|null,
     * }
     */
    public function verifyOtp(
        string $scope,
        string $mobile,
        string $submittedOtp,
        ?int $otpId = null,
        ?string $targetHash = null,
    ): array {
        return DB::transaction(function () use ($scope, $mobile, $submittedOtp, $otpId, $targetHash): array {
            $query = PasswordResetOtp::query()
                ->where('scope', $scope)
                ->where('mobile', $mobile)
                ->whereNull('consumed_at');

            if ($otpId !== null) {
                $query->whereKey($otpId);
            }

            if ($targetHash !== null) {
                $query->where('target_hash', $targetHash);
            }

            $record = $query
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($record === null) {
                return [
                    'success' => false,
                    'otp' => null,
                    'error' => 'No active OTP was found. Please request a new OTP.',
                ];
            }

            if ($record->isExpired()) {
                $record->update(['consumed_at' => now()]);

                return [
                    'success' => false,
                    'otp' => null,
                    'error' => 'This OTP has expired. Please request a new OTP.',
                ];
            }

            if ($record->isLockedOut()) {
                $record->update(['consumed_at' => now()]);

                return [
                    'success' => false,
                    'otp' => null,
                    'error' => 'Too many incorrect attempts. Please request a new OTP.',
                ];
            }

            $cleanOtp = preg_replace('/\D+/', '', trim($submittedOtp)) ?? '';

            if (! Hash::check($cleanOtp, $record->otp_hash)) {
                $record->increment('attempts');
                $record->refresh();

                if ($record->isLockedOut()) {
                    $record->update(['consumed_at' => now()]);

                    return [
                        'success' => false,
                        'otp' => null,
                        'error' => 'Too many incorrect attempts. Please request a new OTP.',
                    ];
                }

                $remaining = PasswordResetOtp::MAX_ATTEMPTS - $record->attempts;

                return [
                    'success' => false,
                    'otp' => null,
                    'error' => "Invalid OTP. You have {$remaining} ".Str::plural('attempt', $remaining).' remaining.',
                ];
            }

            $record->update([
                'verified_at' => now(),
            ]);

            return [
                'success' => true,
                'otp' => $record->fresh(),
                'error' => null,
            ];
        });
    }

    /**
     * Atomically consume a verified OTP record so it can only be used once.
     */
    public function consumeVerifiedOtp(
        int $otpId,
        string $scope,
        string $mobile,
        ?string $targetHash = null,
    ): bool {
        $query = PasswordResetOtp::query()
            ->whereKey($otpId)
            ->where('scope', $scope)
            ->where('mobile', $mobile)
            ->whereNotNull('verified_at')
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now());

        if ($targetHash !== null) {
            $query->where('target_hash', $targetHash);
        }

        $updated = $query->update([
            'consumed_at' => now(),
        ]);

        return $updated === 1;
    }

    /**
     * Mask a normalized mobile number for UI display (e.g. ******3210).
     */
    public function maskMobile(string $mobile): string
    {
        $length = strlen($mobile);

        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        return str_repeat('*', $length - 4).substr($mobile, -4);
    }

    /**
     * Normalize a raw phone string using the shared SMS gateway normalizer.
     */
    public function normalizeMobile(?string $phone): ?string
    {
        return $this->smsGateway->normalizeMobile($phone);
    }

    /**
     * Check whether a patient record matches the given normalized mobile number.
     */
    private function matchesPatientPhone(Patient $candidate, string $submittedMobile): bool
    {
        $directNormalized = $this->smsGateway->normalizeMobile($candidate->phone);

        if ($directNormalized === $submittedMobile) {
            return true;
        }

        $raw = trim((string) $candidate->phone);
        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if ($digits === '') {
            return false;
        }

        $calling = preg_replace('/\D+/', '', (string) ($candidate->country_calling_code ?: '91')) ?: '91';
        $fullDigits = str_starts_with($raw, '+') ? $digits : $calling.$digits;

        return $this->smsGateway->normalizeMobile($fullDigits) === $submittedMobile;
    }
}
