<?php

namespace App\Http\Controllers\Patient\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\Auth\StorePatientLoginRequest;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Builder;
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
        $prefillPhone = trim((string) $request->query('phone', ''));
        $sanitizedPrefill = $prefillPhone !== ''
            ? substr(preg_replace('/[^0-9+\-\s()]/', '', $prefillPhone) ?? '', 0, 30)
            : '';

        return Inertia::render('patient/auth/Login', [
            'status' => $request->session()->get('status'),
            'prefillIdentifier' => $sanitizedPrefill !== '' ? $sanitizedPrefill : null,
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
            $patient = $this->findPatientByPhone($identifier, $password);
            $authenticated = $patient !== null;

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
     * Find an unambiguous patient matching the submitted phone number and password.
     */
    private function findPatientByPhone(string $input, string $password): ?Patient
    {
        $submittedDigits = preg_replace('/\D+/', '', $input) ?? '';
        $normalizedLookup = Patient::normalizePhoneForLookup($input);

        if ($normalizedLookup === null && strlen($submittedDigits) < 7) {
            return null;
        }

        $lookupValues = array_values(array_unique(array_filter([
            $normalizedLookup,
            strlen($submittedDigits) >= 7 ? $submittedDigits : null,
            strlen($submittedDigits) === 11 && str_starts_with($submittedDigits, '0') ? substr($submittedDigits, 1) : null,
            strlen($submittedDigits) > 10 ? substr($submittedDigits, -10) : null,
        ])));

        $legacySuffix = substr($normalizedLookup ?? $submittedDigits, -10);
        $legacyShortSuffix = strlen($legacySuffix) >= 4 ? substr($legacySuffix, -4) : $legacySuffix;

        $candidates = Patient::query()
            ->whereNotNull('password')
            ->where('password', '!=', '')
            ->where(function (Builder $query) use ($lookupValues, $legacySuffix, $legacyShortSuffix): void {
                if ($lookupValues !== []) {
                    $query->whereIn('normalized_phone', $lookupValues);
                }

                $query->orWhere(function (Builder $legacyQuery) use ($legacySuffix, $legacyShortSuffix): void {
                    $legacyQuery->whereNull('normalized_phone')
                        ->whereNotNull('phone')
                        ->where('phone', '!=', '')
                        ->where(function (Builder $phoneQuery) use ($legacySuffix, $legacyShortSuffix): void {
                            $phoneQuery->where('phone', 'like', '%'.addcslashes($legacySuffix, '%_\\'))
                                ->orWhere('phone', 'like', '%'.addcslashes($legacyShortSuffix, '%_\\').'%');
                        });
                });
            })
            ->get()
            ->filter(fn (Patient $candidate): bool => $this->matchesCandidatePhone($candidate, $input, $submittedDigits))
            ->values();

        if ($candidates->isEmpty()) {
            return null;
        }

        $passwordMatches = $candidates
            ->filter(fn (Patient $candidate): bool => filled($candidate->getAuthPassword()) && Hash::check($password, $candidate->getAuthPassword()))
            ->values();

        if ($passwordMatches->isEmpty()) {
            return null;
        }

        if ($passwordMatches->count() === 1) {
            return $passwordMatches->first();
        }

        $primaryMatches = $passwordMatches
            ->filter(fn (Patient $candidate): bool => $candidate->parent_id === null)
            ->values();

        if ($primaryMatches->count() === 1) {
            return $primaryMatches->first();
        }

        return null;
    }

    /**
     * Check whether a candidate patient's stored phone matches the submitted phone input.
     */
    private function matchesCandidatePhone(Patient $candidate, string $input, string $submittedDigits): bool
    {
        $candidateNormalized = $candidate->normalized_phone
            ?? Patient::normalizePhoneForLookup($candidate->phone, $candidate->country_calling_code);
        $inputNormalized = Patient::normalizePhoneForLookup($input, $candidate->country_calling_code);

        if ($candidateNormalized !== null && $inputNormalized !== null && $candidateNormalized === $inputNormalized) {
            return true;
        }

        $normalizeDigits = static fn (?string $value): string => preg_replace('/\D+/', '', (string) $value) ?? '';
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
        $submittedWithoutLeadingZero = (strlen($submittedDigits) === 11 && str_starts_with($submittedDigits, '0'))
            ? substr($submittedDigits, 1)
            : $submittedDigits;

        return $submittedDigits === $digits
            || $submittedDigits === $localDigits
            || $submittedDigits === $fullDigits
            || $submittedWithoutLeadingZero === $digits
            || $submittedWithoutLeadingZero === $localDigits;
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
