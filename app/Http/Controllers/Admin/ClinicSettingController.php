<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookingSetting;
use App\Models\ClinicSetting;
use App\Rules\ValidPhoneNumber;
use App\Services\SmsGatewayService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ClinicSettingController extends Controller
{
    /**
     * Display the clinic settings page.
     */
    public function index(SmsGatewayService $smsGateway): Response
    {
        $settings = ClinicSetting::current();

        return Inertia::render('admin/ClinicSettings', [
            'settings' => [
                'clinic_name' => $settings->clinic_name,
                'tagline' => $settings->resolvedTagline(),
                'doctor_name' => $settings->doctor_name,
                'doctor_qualifications' => $settings->doctor_qualifications,
                'doctor_title' => $settings->doctor_title,
                'doctor_registration_no' => $settings->doctor_registration_no,
                'clinic_registration_no' => $settings->clinic_registration_no,
                'address' => $settings->address,
                'phone' => $settings->phone,
                'email' => $settings->email,
                'logo_url' => $settings->logoUrl(),
                'terms_and_conditions' => $settings->resolvedTermsAndConditions(),
                'privacy_policy' => $settings->resolvedPrivacyPolicy(),
                'default_terms_and_conditions' => $settings->defaultTermsAndConditions(),
                'default_privacy_policy' => $settings->defaultPrivacyPolicy(),
                'legal_updated_at_label' => $settings->legal_updated_at
                    ? $settings->legal_updated_at->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y, g:i A')
                    : null,
            ],
            'smsBalance' => Inertia::defer(fn (): array => $smsGateway->fetchBalance()),
        ]);
    }

    /**
     * Update the clinic settings.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'clinic_name' => ['nullable', 'string', 'max:255'],
            'tagline' => ['nullable', 'string', 'max:255'],
            'doctor_name' => ['nullable', 'string', 'max:255'],
            'doctor_qualifications' => ['nullable', 'string', 'max:255'],
            'doctor_title' => ['nullable', 'string', 'max:255'],
            'doctor_registration_no' => ['nullable', 'string', 'max:255'],
            'clinic_registration_no' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string'],
            'phone' => ['nullable', 'string', 'max:30', new ValidPhoneNumber],
            'email' => ['nullable', 'email', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:2048'],
            'terms_and_conditions' => ['nullable', 'string', 'max:50000'],
            'privacy_policy' => ['nullable', 'string', 'max:50000'],
        ]);

        $settings = ClinicSetting::current();
        if (! $settings->exists) {
            $settings = new ClinicSetting;
        }

        $previousLogoPath = $settings->logo_path;
        $newLogoPath = null;

        if ($request->hasFile('logo')) {
            $storedPath = $request->file('logo')?->store('clinic', 'public');

            if (! is_string($storedPath) || $storedPath === '') {
                throw ValidationException::withMessages([
                    'logo' => 'Unable to store the uploaded clinic logo. Please try again.',
                ]);
            }

            $newLogoPath = $storedPath;
            $settings->logo_path = $newLogoPath;
        }

        $payload = Arr::except($validated, ['logo']);
        $nonLegalPayload = Arr::except($payload, ['terms_and_conditions', 'privacy_policy']);
        $settings->fill($nonLegalPayload);

        if (array_key_exists('terms_and_conditions', $payload)) {
            $submittedTerms = filled($payload['terms_and_conditions'])
                ? trim((string) $payload['terms_and_conditions'])
                : null;

            $settings->terms_and_conditions = ($submittedTerms === null || $settings->isDefaultTemplateSnapshot($submittedTerms, 'terms'))
                ? null
                : $submittedTerms;
        }

        if (array_key_exists('privacy_policy', $payload)) {
            $submittedPrivacy = filled($payload['privacy_policy'])
                ? trim((string) $payload['privacy_policy'])
                : null;

            $settings->privacy_policy = ($submittedPrivacy === null || $settings->isDefaultTemplateSnapshot($submittedPrivacy, 'privacy'))
                ? null
                : $submittedPrivacy;
        }

        if ($settings->isDirty(['terms_and_conditions', 'privacy_policy'])) {
            $settings->legal_updated_at = now();
        }

        try {
            $settings->save();
        } catch (Throwable $exception) {
            if ($newLogoPath !== null) {
                Storage::disk('public')->delete($newLogoPath);
            }

            throw $exception;
        }

        if ($newLogoPath !== null && filled($previousLogoPath) && $previousLogoPath !== $newLogoPath) {
            Storage::disk('public')->delete($previousLogoPath);
        }

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => 'Clinic settings updated successfully.',
        ]);
    }
}
