<?php

namespace App\Http\Controllers\Patient\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\Auth\StorePatientLoginRequest;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedPatientSessionController extends Controller
{
    /**
     * Show the patient login screen.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('patient/auth/Login', [
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Authenticate the patient.
     *
     * @throws ValidationException
     */
    public function store(StorePatientLoginRequest $request): RedirectResponse
    {
        $identifier = trim((string) $request->validated('email'));
        $password = (string) $request->validated('password');
        $remember = (bool) $request->boolean('remember');

        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $authenticated = Auth::guard('patient')->attemptWhen(
                ['email' => $identifier, 'password' => $password],
                fn ($patient): bool => filled($patient->getAuthPassword()),
                $remember,
            );
        } else {
            $patient = $this->findPatientByPhone($identifier);
            $authenticated = $patient !== null
                && filled($patient->getAuthPassword())
                && Hash::check($password, $patient->getAuthPassword());

            if ($authenticated) {
                Auth::guard('patient')->login($patient, $remember);
            }
        }

        if (! $authenticated) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('patient.dashboard', absolute: false));
    }

    /**
     * Find a patient by matching normalized phone digits (with or without country code).
     */
    private function findPatientByPhone(string $input): ?Patient
    {
        $normalizeDigits = static fn (?string $value): string => preg_replace('/\D+/', '', (string) $value) ?? '';
        $submittedDigits = $normalizeDigits($input);

        if (strlen($submittedDigits) < 7) {
            return null;
        }

        return Patient::query()
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->whereNotNull('password')
            ->cursor()
            ->first(function (Patient $candidate) use ($normalizeDigits, $submittedDigits): bool {
                $raw = trim((string) $candidate->phone);
                $digits = $normalizeDigits($raw);

                if ($digits === '') {
                    return false;
                }

                $calling = $normalizeDigits($candidate->country_calling_code ?: '91') ?: '91';
                $fullDigits = str_starts_with($raw, '+') ? $digits : $calling.$digits;
                $localDigits = (str_starts_with($fullDigits, $calling) && strlen($fullDigits) > strlen($calling))
                    ? substr($fullDigits, strlen($calling))
                    : $digits;

                return $submittedDigits === $digits
                    || $submittedDigits === $localDigits
                    || $submittedDigits === $fullDigits;
            });
    }

    /**
     * Destroy the patient session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('patient')->logout();

        if (! Auth::guard('web')->check()) {
            $request->session()->invalidate();
        }

        $request->session()->regenerateToken();

        return redirect()->route('patient.login');
    }
}
