<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\CheckWalkInNameRequest;
use App\Http\Requests\Patient\CheckWalkInPhoneRequest;
use App\Http\Requests\Patient\StoreWalkInPatientRequest;
use App\Http\Requests\Patient\VerifyWalkInPinRequest;
use App\Models\BookingSetting;
use App\Models\ClinicSetting;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WalkInRegistrationController extends Controller
{
    private const SESSION_PIN_SIGNATURE = 'walk_in.pin_signature';

    private const SESSION_PIN_VERIFIED_AT = 'walk_in.pin_verified_at';

    private const SESSION_VERIFIED_PHONE = 'walk_in.verified_phone';

    private const PIN_SESSION_TTL_SECONDS = 1200;

    /**
     * Render the Walk-In QR self-registration page for clinic visitors.
     */
    public function show(Request $request): Response
    {
        $signedInPatient = Auth::guard('patient')->user();
        $clinic = ClinicSetting::current();

        return Inertia::render('patient/auth/WalkIn', [
            'isPinVerified' => $signedInPatient === null && $this->hasValidPinSession($request),
            'alreadySignedIn' => $signedInPatient instanceof Patient,
            'signedInName' => $signedInPatient instanceof Patient ? $signedInPatient->name : null,
            'clinicPhone' => $clinic->phone,
            'maritalStatusOptions' => array_map(
                static fn (string $value): array => [
                    'value' => $value,
                    'label' => Patient::formatMaritalStatus($value) ?? ucfirst($value),
                ],
                Patient::MARITAL_STATUS_VALUES,
            ),
        ]);
    }

    /**
     * Step 1: Verify the 4-digit Waiting-Room TV QR PIN and bind the session to today's PIN.
     */
    public function verifyPin(VerifyWalkInPinRequest $request): JsonResponse
    {
        $pin = (string) $request->validated('pin');

        if (! BookingSetting::verifyWalkInPin($pin)) {
            $this->clearWalkInSession($request);

            return response()->json([
                'verified' => false,
                'message' => 'Incorrect PIN. Please check the 4-digit PIN shown below the waiting-room QR code.',
                'errors' => [
                    'pin' => ['Incorrect PIN. Please check the 4-digit PIN shown below the waiting-room QR code.'],
                ],
            ], 422);
        }

        $request->session()->put(self::SESSION_PIN_SIGNATURE, BookingSetting::walkInPinSessionSignature());
        $request->session()->put(self::SESSION_PIN_VERIFIED_AT, now()->timestamp);
        $request->session()->forget(self::SESSION_VERIFIED_PHONE);

        return response()->json([
            'verified' => true,
        ]);
    }

    /**
     * Step 2: Check whether the entered phone number already belongs to a registered patient (zero PHI).
     */
    public function checkPhone(CheckWalkInPhoneRequest $request): JsonResponse
    {
        if (! $this->hasValidPinSession($request)) {
            return $this->expiredPinJsonResponse();
        }

        $callingCode = $this->normalizeCallingCode($request->validated('country_calling_code'));
        $rawPhone = $this->stripCallingCodePrefix((string) $request->validated('phone'), $callingCode);
        $normalizedPhone = Patient::normalizePhoneForLookup($rawPhone, $callingCode) ?? $rawPhone;

        $existingPatient = Patient::findDuplicateByPhone($rawPhone, $callingCode);

        if ($existingPatient !== null) {
            $request->session()->forget(self::SESSION_VERIFIED_PHONE);

            return response()->json([
                'exists' => true,
                'phoneForLogin' => $normalizedPhone,
            ]);
        }

        $request->session()->put(self::SESSION_VERIFIED_PHONE, $normalizedPhone);

        return response()->json([
            'exists' => false,
            'normalizedPhone' => $normalizedPhone,
        ]);
    }

    /**
     * Step 3: Check whether any 2-part combination of First, Middle, and Last name already matches an existing patient (zero PHI).
     */
    public function checkName(CheckWalkInNameRequest $request): JsonResponse
    {
        if (! $this->hasValidPinSession($request)) {
            return $this->expiredPinJsonResponse();
        }

        $duplicate = $this->hasPairwiseNameDuplicate(
            firstName: (string) $request->validated('first_name'),
            middleName: (string) $request->validated('middle_name'),
            lastName: (string) $request->validated('last_name'),
        );

        return response()->json([
            'duplicate' => $duplicate,
        ]);
    }

    /**
     * Step 4: Re-verify PIN session, phone uniqueness, and name uniqueness, then create and sign in the new patient.
     */
    public function register(StoreWalkInPatientRequest $request): RedirectResponse
    {
        if (! $this->hasValidPinSession($request)) {
            throw ValidationException::withMessages([
                'pin' => 'Your clinic PIN has expired or changed. Please re-enter the 4-digit PIN shown below the waiting-room QR code.',
            ]);
        }

        $validated = $request->validated();
        $firstName = (string) $validated['first_name'];
        $middleName = (string) $validated['middle_name'];
        $lastName = (string) $validated['last_name'];

        $callingCode = $this->normalizeCallingCode($validated['country_calling_code'] ?? null);
        $rawPhone = $this->stripCallingCodePrefix((string) $validated['phone'], $callingCode);
        $normalizedPhone = Patient::normalizePhoneForLookup($rawPhone, $callingCode);

        if ($this->hasPairwiseNameDuplicate($firstName, $middleName, $lastName)) {
            throw ValidationException::withMessages([
                'first_name' => 'An account with a matching name already exists. Please sign in or speak with reception.',
            ]);
        }

        $fullName = trim(preg_replace('/\s+/', ' ', "{$firstName} {$middleName} {$lastName}") ?? "{$firstName} {$middleName} {$lastName}");

        $payload = [
            'name' => $fullName,
            'email' => filled($validated['email'] ?? null) ? $validated['email'] : null,
            'phone' => $rawPhone,
            'country_code' => strtoupper((string) ($validated['country_code'] ?? 'IN')) ?: 'IN',
            'country_calling_code' => $callingCode,
            'date_of_birth' => filled($validated['date_of_birth'] ?? null) ? $validated['date_of_birth'] : null,
            'gender' => $validated['gender'],
            'marital_status' => $validated['marital_status'],
            'city' => $validated['city'],
            'address' => $validated['address'],
            'password' => $validated['password'],
        ];

        $createPatient = function () use ($rawPhone, $callingCode, $payload): Patient {
            if (Patient::findDuplicateByPhone($rawPhone, $callingCode) !== null) {
                throw ValidationException::withMessages([
                    'phone' => 'This mobile number is already registered. Please sign in to your existing account.',
                ]);
            }

            return Patient::create($payload);
        };

        $patient = $normalizedPhone !== null
            ? Cache::lock("patient_phone_unique:{$normalizedPhone}", 10)->block(5, $createPatient)
            : $createPatient();

        $this->clearWalkInSession($request);

        Auth::guard('patient')->login($patient, true);
        $request->session()->regenerate();

        return to_route('patient.appointments.create')->with('toast', [
            'type' => 'success',
            'message' => "Welcome, {$patient->name}! Your Care Space account is ready.",
        ]);
    }

    /**
     * Determine whether any 2-part pair among (first, middle), (middle, last), or (first, last)
     * matches whole words in an existing patient's name in either order (vice versa).
     */
    private function hasPairwiseNameDuplicate(string $firstName, string $middleName, string $lastName): bool
    {
        $firstTokens = $this->extractWordTokens($firstName);
        $middleTokens = $this->extractWordTokens($middleName);
        $lastTokens = $this->extractWordTokens($lastName);

        $pairs = [];
        $appendPairs = static function (array $leftTokens, array $rightTokens) use (&$pairs): void {
            foreach ($leftTokens as $a) {
                foreach ($rightTokens as $b) {
                    if ($a === $b) {
                        continue;
                    }

                    if (mb_strlen($a) < 2 && mb_strlen($b) < 2) {
                        continue;
                    }

                    $sorted = $a < $b ? [$a, $b] : [$b, $a];
                    $key = "{$sorted[0]}|{$sorted[1]}";
                    $pairs[$key] = $sorted;
                }
            }
        };

        $appendPairs($firstTokens, $middleTokens);
        $appendPairs($middleTokens, $lastTokens);
        $appendPairs($firstTokens, $lastTokens);

        if ($pairs === []) {
            return false;
        }

        $pairList = array_values($pairs);

        $candidates = Patient::query()
            ->select(['id', 'name'])
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->where(function (Builder $query) use ($pairList): void {
                foreach ($pairList as [$tokenA, $tokenB]) {
                    $likeA = '%'.addcslashes($tokenA, '%_\\').'%';
                    $likeB = '%'.addcslashes($tokenB, '%_\\').'%';

                    $query->orWhere(function (Builder $pairQuery) use ($likeA, $likeB): void {
                        $pairQuery->whereRaw("REPLACE(LOWER(name), ?, '') LIKE ?", ["'", $likeA])
                            ->whereRaw("REPLACE(LOWER(name), ?, '') LIKE ?", ["'", $likeB]);
                    });
                }
            })
            ->cursor();

        foreach ($candidates as $candidate) {
            $candidateTokens = array_flip($this->extractWordTokens((string) $candidate->name));

            foreach ($pairList as [$tokenA, $tokenB]) {
                if (isset($candidateTokens[$tokenA]) && isset($candidateTokens[$tokenB])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Extract unique lowercase alphabetic word tokens from a name string.
     *
     * @return list<string>
     */
    private function extractWordTokens(string $value): array
    {
        $withoutApostrophes = str_replace(["'", '’'], '', mb_strtolower(trim($value)));
        $parts = preg_split('/[^\p{L}]+/u', $withoutApostrophes, -1, PREG_SPLIT_NO_EMPTY);

        if (! is_array($parts)) {
            return [];
        }

        return array_values(array_unique($parts));
    }

    /**
     * Verify whether the current session holds an unexpired signature for today's active Walk-In PIN.
     */
    private function hasValidPinSession(Request $request): bool
    {
        $storedSignature = $request->session()->get(self::SESSION_PIN_SIGNATURE);
        $verifiedAt = (int) $request->session()->get(self::SESSION_PIN_VERIFIED_AT, 0);

        if (! is_string($storedSignature) || $storedSignature === '' || $verifiedAt <= 0) {
            return false;
        }

        if ((now()->timestamp - $verifiedAt) > self::PIN_SESSION_TTL_SECONDS) {
            $this->clearWalkInSession($request);

            return false;
        }

        $expectedSignature = BookingSetting::walkInPinSessionSignature();

        if (! hash_equals($expectedSignature, $storedSignature)) {
            $this->clearWalkInSession($request);

            return false;
        }

        return true;
    }

    /**
     * Remove all temporary walk-in verification data from the session.
     */
    private function clearWalkInSession(Request $request): void
    {
        $request->session()->forget([
            self::SESSION_PIN_SIGNATURE,
            self::SESSION_PIN_VERIFIED_AT,
            self::SESSION_VERIFIED_PHONE,
        ]);
    }

    /**
     * Return a standardized 403 JSON response when the walk-in PIN session is missing or rotated.
     */
    private function expiredPinJsonResponse(): JsonResponse
    {
        return response()->json([
            'pinExpired' => true,
            'message' => 'Your clinic PIN has expired or changed. Please re-enter the 4-digit PIN shown below the waiting-room QR code.',
        ], 403);
    }

    /**
     * Normalize country calling code digits, defaulting to India (+91).
     */
    private function normalizeCallingCode(mixed $value): string
    {
        $digits = preg_replace('/\D+/', '', (string) ($value ?? '')) ?? '';

        return $digits !== '' ? $digits : '91';
    }

    /**
     * Strip an explicit leading +<callingCode> prefix so stored local numbers match Admin PatientController format.
     */
    private function stripCallingCodePrefix(string $rawPhone, string $callingCode): string
    {
        $trimmed = trim($rawPhone);

        if ($trimmed !== '' && str_starts_with($trimmed, "+{$callingCode}")) {
            return trim(substr($trimmed, strlen("+{$callingCode}")));
        }

        return $trimmed;
    }
}
