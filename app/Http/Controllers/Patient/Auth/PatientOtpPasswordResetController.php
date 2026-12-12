<?php

namespace App\Http\Controllers\Patient\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SendOtpPasswordResetRequest;
use App\Http\Requests\Auth\VerifyOtpPasswordResetRequest;
use App\Http\Requests\Patient\Auth\ResetPatientOtpPasswordRequest;
use App\Models\PasswordResetOtp;
use App\Models\Patient;
use App\Services\OtpPasswordResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PatientOtpPasswordResetController extends Controller
{
    public const SESSION_KEY = 'patient_password_reset';

    public function __construct(
        private readonly OtpPasswordResetService $otpService,
    ) {}

    /**
     * Display the patient SMS OTP forgot-password screen.
     */
    public function create(Request $request): Response
    {
        $state = $request->session()->get(self::SESSION_KEY);

        if (is_array($state)) {
            $expiresAt = (int) ($state['expires_at'] ?? 0);

            if ($expiresAt > 0 && $expiresAt <= now()->getTimestamp()) {
                $request->session()->forget(self::SESSION_KEY);
                $state = null;
            }
        } else {
            $state = null;
        }

        $step = match ($state['step'] ?? null) {
            'verify' => 'verify',
            'reset' => 'reset',
            default => 'request',
        };

        return Inertia::render('patient/auth/ForgotPassword', [
            'step' => $step,
            'maskedMobile' => is_string($state['masked_mobile'] ?? null) ? $state['masked_mobile'] : null,
            'resendAvailableAt' => isset($state['resend_available_at']) ? (int) $state['resend_available_at'] : null,
            'status' => is_string($request->session()->get('status')) ? $request->session()->get('status') : null,
        ]);
    }

    /**
     * Issue and send an SMS OTP to a patient's registered mobile number.
     */
    public function sendOtp(SendOtpPasswordResetRequest $request): RedirectResponse
    {
        $isResend = $request->boolean('resend');
        $existingState = $request->session()->get(self::SESSION_KEY);

        if (
            $isResend
            && is_array($existingState)
            && filled($existingState['mobile'] ?? null)
            && is_array($existingState['patient_ids'] ?? null)
            && $existingState['patient_ids'] !== []
        ) {
            $patientIds = array_map(fn ($id): int => (int) $id, $existingState['patient_ids']);
            $mobile = (string) $existingState['mobile'];
        } else {
            $identifier = (string) ($request->validated('identifier') ?? '');
            $resolved = $this->otpService->resolvePatientAccounts($identifier);

            if ($resolved['error'] !== null || $resolved['patient_ids'] === [] || $resolved['mobile'] === null) {
                return redirect()->route('patient.password.request')
                    ->withErrors(['identifier' => $resolved['error'] ?? 'Unable to locate your patient account.'])
                    ->withInput();
            }

            $patientIds = $resolved['patient_ids'];
            $mobile = $resolved['mobile'];
        }

        $targetHash = $this->otpService->buildTargetHash(PasswordResetOtp::SCOPE_PATIENT, $patientIds);

        $result = $this->otpService->issueOtp(
            scope: PasswordResetOtp::SCOPE_PATIENT,
            mobile: $mobile,
            ipAddress: $request->ip(),
            targetHash: $targetHash,
        );

        if (! $result['success']) {
            $errorBagKey = $isResend ? 'otp' : 'identifier';

            if ($result['resend_available_at'] !== null && is_array($existingState)) {
                $existingState['resend_available_at'] = $result['resend_available_at'];
                $request->session()->put(self::SESSION_KEY, $existingState);
            }

            return redirect()->route('patient.password.request')
                ->withErrors([$errorBagKey => $result['error'] ?? 'Unable to send OTP right now.'])
                ->withInput();
        }

        $request->session()->put(self::SESSION_KEY, [
            'step' => 'verify',
            'otp_id' => $result['otp_id'],
            'target_hash' => $targetHash,
            'patient_ids' => $patientIds,
            'mobile' => $mobile,
            'masked_mobile' => $result['masked_mobile'],
            'resend_available_at' => $result['resend_available_at'],
            'expires_at' => now()->addMinutes(PasswordResetOtp::TTL_MINUTES)->getTimestamp(),
        ]);

        return redirect()->route('patient.password.request')
            ->with('status', "A 6-digit OTP has been sent to {$result['masked_mobile']}.");
    }

    /**
     * Verify the 6-digit OTP entered by the patient.
     */
    public function verifyOtp(VerifyOtpPasswordResetRequest $request): RedirectResponse
    {
        $state = $request->session()->get(self::SESSION_KEY);

        if (
            ! is_array($state)
            || ($state['step'] ?? null) !== 'verify'
            || ! filled($state['mobile'] ?? null)
            || ! is_array($state['patient_ids'] ?? null)
            || $state['patient_ids'] === []
            || ! isset($state['otp_id'], $state['target_hash'])
            || ! is_string($state['target_hash'])
        ) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('patient.password.request')
                ->withErrors(['identifier' => 'Your verification session has expired. Please request a new OTP.']);
        }

        $patientIds = array_map(fn ($id): int => (int) $id, $state['patient_ids']);
        $expectedTargetHash = $this->otpService->buildTargetHash(PasswordResetOtp::SCOPE_PATIENT, $patientIds);

        if (! hash_equals($expectedTargetHash, $state['target_hash'])) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('patient.password.request')
                ->withErrors(['identifier' => 'Your verification session has expired. Please request a new OTP.']);
        }

        $verification = $this->otpService->verifyOtp(
            scope: PasswordResetOtp::SCOPE_PATIENT,
            mobile: (string) $state['mobile'],
            submittedOtp: (string) $request->validated('otp'),
            otpId: (int) $state['otp_id'],
            targetHash: $expectedTargetHash,
        );

        if (! $verification['success'] || $verification['otp'] === null) {
            return redirect()->route('patient.password.request')
                ->withErrors(['otp' => $verification['error'] ?? 'Invalid OTP.']);
        }

        $request->session()->put(self::SESSION_KEY, [
            'step' => 'reset',
            'otp_id' => $verification['otp']->id,
            'target_hash' => $expectedTargetHash,
            'patient_ids' => $patientIds,
            'mobile' => (string) $state['mobile'],
            'masked_mobile' => (string) ($state['masked_mobile'] ?? $this->otpService->maskMobile((string) $state['mobile'])),
            'expires_at' => $verification['otp']->expires_at?->getTimestamp() ?? now()->addMinutes(PasswordResetOtp::TTL_MINUTES)->getTimestamp(),
        ]);

        return redirect()->route('patient.password.request')
            ->with('status', 'OTP verified. Please enter your new password.');
    }

    /**
     * Update the patient's password(s) after OTP verification.
     */
    public function resetPassword(ResetPatientOtpPasswordRequest $request): RedirectResponse
    {
        $state = $request->session()->get(self::SESSION_KEY);

        if (
            ! is_array($state)
            || ($state['step'] ?? null) !== 'reset'
            || ! isset($state['otp_id'], $state['mobile'], $state['target_hash'])
            || ! is_string($state['target_hash'])
            || ! is_array($state['patient_ids'] ?? null)
            || $state['patient_ids'] === []
        ) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('patient.password.request')
                ->withErrors(['identifier' => 'Your verification session has expired. Please request a new OTP.']);
        }

        $patientIds = array_map(fn ($id): int => (int) $id, $state['patient_ids']);
        $expectedTargetHash = $this->otpService->buildTargetHash(PasswordResetOtp::SCOPE_PATIENT, $patientIds);

        if (! hash_equals($expectedTargetHash, $state['target_hash'])) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('patient.password.request')
                ->withErrors(['identifier' => 'Your verification session has expired. Please request a new OTP.']);
        }

        $consumed = $this->otpService->consumeVerifiedOtp(
            otpId: (int) $state['otp_id'],
            scope: PasswordResetOtp::SCOPE_PATIENT,
            mobile: (string) $state['mobile'],
            targetHash: $expectedTargetHash,
        );

        if (! $consumed) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('patient.password.request')
                ->withErrors(['identifier' => 'Your OTP session has expired or was already used. Please request a new OTP.']);
        }

        $patients = Patient::query()->whereIn('id', $patientIds)->get();

        if ($patients->isEmpty()) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('patient.password.request')
                ->withErrors(['identifier' => 'Patient account could not be found.']);
        }

        $newPassword = (string) $request->validated('password');
        $changedAt = now();

        foreach ($patients as $patient) {
            $patient->forceFill([
                'password' => $newPassword,
                'remember_token' => Str::random(60),
                'password_changed_at' => $changedAt,
            ])->save();
        }

        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('patient.login')
            ->with('status', 'Your password has been reset. Please sign in with your new password.');
    }

    /**
     * Clear the current patient OTP reset session to start over.
     */
    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('patient.password.request');
    }
}
