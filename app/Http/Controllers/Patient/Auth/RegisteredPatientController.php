<?php

namespace App\Http\Controllers\Patient\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\Auth\StorePatientRegistrationRequest;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredPatientController extends Controller
{
    /**
     * Show the patient registration screen.
     */
    public function create(): Response
    {
        return Inertia::render('patient/auth/Register');
    }

    /**
     * Store a newly registered patient.
     */
    public function store(StorePatientRegistrationRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $callingCode = ltrim((string) ($validated['country_calling_code'] ?? '91'), '+') ?: '91';
        $rawPhone = trim((string) ($validated['phone'] ?? ''));

        if ($rawPhone !== '' && str_starts_with($rawPhone, "+{$callingCode}")) {
            $rawPhone = trim(substr($rawPhone, strlen("+{$callingCode}")));
        }

        $validated['country_calling_code'] = $callingCode;
        $validated['phone'] = $rawPhone;

        $normalizedPhone = Patient::normalizePhoneForLookup($rawPhone, $callingCode);

        $createPatient = function () use ($validated, $rawPhone, $callingCode): Patient {
            if (Patient::findDuplicateByPhone($rawPhone, $callingCode) !== null) {
                throw ValidationException::withMessages([
                    'phone' => 'This phone number is already registered. Please sign in or use Forgot Password instead.',
                ]);
            }

            return Patient::create($validated);
        };

        $patient = $normalizedPhone !== null
            ? Cache::lock("patient_phone_unique:{$normalizedPhone}", 10)->block(5, $createPatient)
            : $createPatient();

        auth('patient')->login($patient, true);

        $request->session()->regenerate();

        return redirect()->route('patient.dashboard');
    }
}
