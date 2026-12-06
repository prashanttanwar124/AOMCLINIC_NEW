<?php

namespace App\Services;

use App\Models\PasswordResetOtp;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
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

        /** @var Collection<int, Patient> $matchingPatients */
        $matchingPatients = Patient::query()
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->get(['id', 'parent_id', 'phone', 'country_calling_code', 'password'])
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
     * Issue and send a 6-digit SMS OTP for the given scope and mobile number.
     *
     * @return array{
     *     success: bool,
     *     error: string|null,
     *     cooldown_seconds: int,
     *     resend_available_at: int|null,
     *     masked_mobile: string,
     * }
     */
    public function issueOtp(string $scope, string $mobile, ?string $ipAddress = null): array
    {
        $maskedMobile = $this->maskMobile($mobile);

        $recentOtp = PasswordResetOtp::query()
            ->where('scope', $scope)
            ->where('mobile', $mobile)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if ($recentOtp !== null && $recentOtp->created_at !== null) {
            $cooldownUntil = $recentOtp->created_at->copy()->addSeconds(PasswordResetOtp::RESEND_COOLDOWN_SECONDS);

            if ($cooldownUntil->isFuture()) {
                $remaining = max(1, (int) ceil(now()->diffInSeconds($cooldownUntil, false)));

                return [
                    'success' => false,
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
            'otp_hash' => Hash::make($otp),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(PasswordResetOtp::TTL_MINUTES),
            'ip_address' => $ipAddress,
        ]);

        $smsResult = $this->smsGateway->sendPasswordResetOtp($mobile, $otp);

        if (! $smsResult['success']) {
            $record->update(['consumed_at' => now()]);

            Log::warning('Password reset OTP SMS failed.', [
                'scope' => $scope,
                'mobile' => $maskedMobile,
                'error' => $smsResult['error'],
            ]);

            return [
                'success' => false,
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
            'error' => null,
            'cooldown_seconds' => PasswordResetOtp::RESEND_COOLDOWN_SECONDS,
            'resend_available_at' => CarbonImmutable::now()
                ->addSeconds(PasswordResetOtp::RESEND_COOLDOWN_SECONDS)
                ->getTimestamp(),
            'masked_mobile' => $maskedMobile,
        ];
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
    public function verifyOtp(string $scope, string $mobile, string $submittedOtp): array
    {
        $record = PasswordResetOtp::query()
            ->where('scope', $scope)
            ->where('mobile', $mobile)
            ->whereNull('consumed_at')
            ->latest('id')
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
    }

    /**
     * Atomically consume a verified OTP record so it can only be used once.
     */
    public function consumeVerifiedOtp(int $otpId, string $scope, string $mobile): bool
    {
        $updated = PasswordResetOtp::query()
            ->whereKey($otpId)
            ->where('scope', $scope)
            ->where('mobile', $mobile)
            ->whereNotNull('verified_at')
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->update([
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
