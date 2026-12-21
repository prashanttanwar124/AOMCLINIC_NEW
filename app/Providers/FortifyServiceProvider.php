<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Controllers\Auth\AdminOtpPasswordResetController;
use App\Http\Controllers\Patient\Auth\PatientOtpPasswordResetController;
use App\Services\SmsGatewayService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Actions\CanonicalizeUsername;
use Laravel\Fortify\Actions\EnsureLoginIsNotThrottled;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Contracts\RedirectsIfTwoFactorAuthenticatable;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);

        Fortify::authenticateThrough(function (Request $request): array {
            return array_filter([
                config('fortify.limiters.login') ? null : EnsureLoginIsNotThrottled::class,
                config('fortify.lowercase_usernames') ? CanonicalizeUsername::class : null,
                function (Request $loginRequest, callable $next): mixed {
                    $loginRequest->merge(['remember' => true]);

                    return $next($loginRequest);
                },
                Features::enabled(Features::twoFactorAuthentication()) ? RedirectsIfTwoFactorAuthenticatable::class : null,
                AttemptToAuthenticate::class,
                PrepareAuthenticatedSession::class,
            ]);
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render(
            'auth/ForgotPassword',
            AdminOtpPasswordResetController::viewProps($request),
        ));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('patient-login', function (Request $request): array {
            $normalizedKey = $this->normalizeRateLimitIdentifier((string) $request->input('email', ''));

            return [
                Limit::perMinute(5)->by($normalizedKey.'|'.$request->ip()),
                Limit::perMinute(20)->by('ip|'.$request->ip()),
            ];
        });

        RateLimiter::for('otp-send', function (Request $request): array {
            $scope = ($request->routeIs('patient.*') || $request->is('care/*')) ? 'patient' : 'admin';
            $rawIdentifier = (string) $request->input('identifier', '');

            if (trim($rawIdentifier) === '' && $request->hasSession()) {
                $sessionKey = $scope === 'patient'
                    ? PatientOtpPasswordResetController::SESSION_KEY
                    : AdminOtpPasswordResetController::SESSION_KEY;
                $sessionMobile = $request->session()->get("{$sessionKey}.mobile");

                if (is_string($sessionMobile) && $sessionMobile !== '') {
                    $rawIdentifier = $sessionMobile;
                }
            }

            $normalizedKey = $this->normalizeRateLimitIdentifier($rawIdentifier);
            $key = $normalizedKey !== ''
                ? $normalizedKey
                : ($request->hasSession() ? (string) $request->session()->getId() : 'anonymous');

            return [
                Limit::perMinutes(10, 5)->by("{$scope}|{$key}|{$request->ip()}"),
                Limit::perMinutes(10, 15)->by("{$scope}|ip|{$request->ip()}"),
            ];
        });

        RateLimiter::for('otp-verify', function (Request $request): array {
            $scope = ($request->routeIs('patient.*') || $request->is('care/*')) ? 'patient' : 'admin';
            $sessionId = $request->hasSession() ? (string) $request->session()->getId() : 'anonymous';

            return [
                Limit::perMinute(10)->by("{$scope}|{$request->ip()}"),
                Limit::perMinute(10)->by("{$scope}|session|{$sessionId}"),
            ];
        });
    }

    /**
     * Normalize an authentication or OTP identifier into a canonical rate-limit bucket key.
     */
    private function normalizeRateLimitIdentifier(string $raw): string
    {
        $trimmed = trim($raw);

        if ($trimmed === '') {
            return '';
        }

        if (filter_var($trimmed, FILTER_VALIDATE_EMAIL) !== false) {
            return Str::lower($trimmed);
        }

        $normalizedMobile = app(SmsGatewayService::class)->normalizeMobile($trimmed);

        if ($normalizedMobile !== null) {
            return $normalizedMobile;
        }

        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';

        if ($digits !== '') {
            if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
                $digits = substr($digits, 1);
            }

            return $digits;
        }

        return Str::transliterate(Str::lower($trimmed));
    }
}
