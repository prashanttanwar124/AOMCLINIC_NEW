<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResetAdminOtpPasswordRequest;
use App\Http\Requests\Auth\SendOtpPasswordResetRequest;
use App\Http\Requests\Auth\VerifyOtpPasswordResetRequest;
use App\Models\PasswordResetOtp;
use App\Models\User;
use App\Services\OtpPasswordResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminOtpPasswordResetController extends Controller
{
    public const SESSION_KEY = 'admin_password_reset';

    public function __construct(
        private readonly OtpPasswordResetService $otpService,
    ) {}

    /**
     * Build sanitized view props from the current admin OTP reset session.
     *
     * @return array{
     *     step: 'request'|'verify'|'reset',
     *     maskedMobile: string|null,
     *     resendAvailableAt: int|null,
     *     status: string|null,
     * }
     */
    public static function viewProps(Request $request): array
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

        return [
            'step' => $step,
            'maskedMobile' => is_string($state['masked_mobile'] ?? null) ? $state['masked_mobile'] : null,
            'resendAvailableAt' => isset($state['resend_available_at']) ? (int) $state['resend_available_at'] : null,
            'status' => is_string($request->session()->get('status')) ? $request->session()->get('status') : null,
        ];
    }

    /**
     * Issue and send an SMS OTP to a staff user's registered mobile number.
     */
    public function sendOtp(SendOtpPasswordResetRequest $request): RedirectResponse
    {
        $isResend = $request->boolean('resend');
        $existingState = $request->session()->get(self::SESSION_KEY);

        if ($isResend && is_array($existingState) && filled($existingState['mobile'] ?? null) && filled($existingState['user_id'] ?? null)) {
            $userId = (int) $existingState['user_id'];
            $mobile = (string) $existingState['mobile'];
        } else {
            $identifier = (string) ($request->validated('identifier') ?? '');
            $resolved = $this->otpService->resolveAdminAccount($identifier);

            if ($resolved['error'] !== null || $resolved['user'] === null || $resolved['mobile'] === null) {
                return redirect()->route('password.request')
                    ->withErrors(['identifier' => $resolved['error'] ?? 'Unable to locate your staff account.'])
                    ->withInput();
            }

            $userId = (int) $resolved['user']->id;
            $mobile = $resolved['mobile'];
        }

        $targetHash = $this->otpService->buildTargetHash(PasswordResetOtp::SCOPE_ADMIN, [$userId]);

        $result = $this->otpService->issueOtp(
            scope: PasswordResetOtp::SCOPE_ADMIN,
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

            return redirect()->route('password.request')
                ->withErrors([$errorBagKey => $result['error'] ?? 'Unable to send OTP right now.'])
                ->withInput();
        }

        $request->session()->put(self::SESSION_KEY, [
            'step' => 'verify',
            'otp_id' => $result['otp_id'],
            'target_hash' => $targetHash,
            'user_id' => $userId,
            'mobile' => $mobile,
            'masked_mobile' => $result['masked_mobile'],
            'resend_available_at' => $result['resend_available_at'],
            'expires_at' => now()->addMinutes(PasswordResetOtp::TTL_MINUTES)->getTimestamp(),
        ]);

        return redirect()->route('password.request')
            ->with('status', "A 6-digit OTP has been sent to {$result['masked_mobile']}.");
    }

    /**
     * Verify the 6-digit OTP entered by the staff member.
     */
    public function verifyOtp(VerifyOtpPasswordResetRequest $request): RedirectResponse
    {
        $state = $request->session()->get(self::SESSION_KEY);

        if (
            ! is_array($state)
            || ($state['step'] ?? null) !== 'verify'
            || ! filled($state['mobile'] ?? null)
            || ! filled($state['user_id'] ?? null)
            || ! isset($state['otp_id'], $state['target_hash'])
            || ! is_string($state['target_hash'])
        ) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('password.request')
                ->withErrors(['identifier' => 'Your verification session has expired. Please request a new OTP.']);
        }

        $expectedTargetHash = $this->otpService->buildTargetHash(PasswordResetOtp::SCOPE_ADMIN, [(int) $state['user_id']]);

        if (! hash_equals($expectedTargetHash, $state['target_hash'])) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('password.request')
                ->withErrors(['identifier' => 'Your verification session has expired. Please request a new OTP.']);
        }

        $verification = $this->otpService->verifyOtp(
            scope: PasswordResetOtp::SCOPE_ADMIN,
            mobile: (string) $state['mobile'],
            submittedOtp: (string) $request->validated('otp'),
            otpId: (int) $state['otp_id'],
            targetHash: $expectedTargetHash,
        );

        if (! $verification['success'] || $verification['otp'] === null) {
            return redirect()->route('password.request')
                ->withErrors(['otp' => $verification['error'] ?? 'Invalid OTP.']);
        }

        $request->session()->put(self::SESSION_KEY, [
            'step' => 'reset',
            'otp_id' => $verification['otp']->id,
            'target_hash' => $expectedTargetHash,
            'user_id' => (int) $state['user_id'],
            'mobile' => (string) $state['mobile'],
            'masked_mobile' => (string) ($state['masked_mobile'] ?? $this->otpService->maskMobile((string) $state['mobile'])),
            'expires_at' => $verification['otp']->expires_at?->getTimestamp() ?? now()->addMinutes(PasswordResetOtp::TTL_MINUTES)->getTimestamp(),
        ]);

        return redirect()->route('password.request')
            ->with('status', 'OTP verified. Please choose a new password.');
    }

    /**
     * Update the staff user's password after OTP verification.
     */
    public function resetPassword(ResetAdminOtpPasswordRequest $request): RedirectResponse
    {
        $state = $request->session()->get(self::SESSION_KEY);

        if (
            ! is_array($state)
            || ($state['step'] ?? null) !== 'reset'
            || ! isset($state['otp_id'], $state['user_id'], $state['mobile'], $state['target_hash'])
            || ! is_string($state['target_hash'])
        ) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('password.request')
                ->withErrors(['identifier' => 'Your verification session has expired. Please request a new OTP.']);
        }

        $expectedTargetHash = $this->otpService->buildTargetHash(PasswordResetOtp::SCOPE_ADMIN, [(int) $state['user_id']]);

        if (! hash_equals($expectedTargetHash, $state['target_hash'])) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('password.request')
                ->withErrors(['identifier' => 'Your verification session has expired. Please request a new OTP.']);
        }

        $consumed = $this->otpService->consumeVerifiedOtp(
            otpId: (int) $state['otp_id'],
            scope: PasswordResetOtp::SCOPE_ADMIN,
            mobile: (string) $state['mobile'],
            targetHash: $expectedTargetHash,
        );

        if (! $consumed) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('password.request')
                ->withErrors(['identifier' => 'Your OTP session has expired or was already used. Please request a new OTP.']);
        }

        $user = User::query()->find((int) $state['user_id']);

        if ($user === null) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('password.request')
                ->withErrors(['identifier' => 'Staff account could not be found.']);
        }

        $user->forceFill([
            'password' => (string) $request->validated('password'),
            'remember_token' => Str::random(60),
            'password_changed_at' => now(),
        ])->save();

        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();
        }

        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('login')
            ->with('status', 'Your password has been reset. Please sign in with your new password.');
    }

    /**
     * Clear the current admin OTP reset session to start over.
     */
    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('password.request');
    }
}
