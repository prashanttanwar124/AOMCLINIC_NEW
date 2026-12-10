<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookingSetting;
use App\Models\ClinicSetting;
use App\Services\SmsGatewayService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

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
            'phone' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'logo' => ['nullable', 'file', 'mimes:jpeg,png,jpg,gif,svg', 'max:2048'], // 2MB max
            'terms_and_conditions' => ['nullable', 'string', 'max:50000'],
            'privacy_policy' => ['nullable', 'string', 'max:50000'],
        ]);

        $settings = ClinicSetting::current();
        if (! $settings->exists) {
            $settings = new ClinicSetting;
        }

        if ($request->hasFile('logo')) {
            $logoFile = $request->file('logo');
            $this->ensureSafeLogoUpload($logoFile);

            if ($settings->logo_path) {
                Storage::disk('public')->delete($settings->logo_path);
            }
            $settings->logo_path = $logoFile->store('clinic', 'public');
        }

        $payload = Arr::except($validated, ['logo']);

        if (array_key_exists('terms_and_conditions', $payload)) {
            $payload['terms_and_conditions'] = filled($payload['terms_and_conditions'])
                ? trim((string) $payload['terms_and_conditions'])
                : null;
        }

        if (array_key_exists('privacy_policy', $payload)) {
            $payload['privacy_policy'] = filled($payload['privacy_policy'])
                ? trim((string) $payload['privacy_policy'])
                : null;
        }

        $settings->fill($payload);

        if ($settings->isDirty(['terms_and_conditions', 'privacy_policy'])) {
            $settings->legal_updated_at = now();
        }

        $settings->save();

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => 'Clinic settings updated successfully.',
        ]);
    }

    /**
     * Reject SVG uploads containing scripts, active objects, event handlers, or external entities.
     *
     * @throws ValidationException
     */
    private function ensureSafeLogoUpload(UploadedFile $file): void
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $mimeType = strtolower((string) $file->getMimeType());

        if ($extension !== 'svg' && ! str_contains($mimeType, 'svg')) {
            return;
        }

        $realPath = $file->getRealPath();
        $contents = $realPath !== false ? (string) file_get_contents($realPath) : '';

        $dangerousPatterns = [
            '/<!ENTITY\b/i',
            '/<!DOCTYPE\b[^>]*\b(?:SYSTEM|PUBLIC)\b/i',
            '/<\s*(?:script|foreignObject|iframe|object|embed|applet|meta|link)\b/i',
            '/\bon[a-z]+\s*=/i',
            '/(?:href|src|xlink:href|values|from|to)\s*=\s*["\']?\s*(?:javascript|vbscript|data\s*:\s*text\/html)\s*:/i',
        ];

        foreach ($dangerousPatterns as $pattern) {
            if (preg_match($pattern, $contents) === 1) {
                throw ValidationException::withMessages([
                    'logo' => 'The uploaded SVG file contains unsafe script or active content.',
                ]);
            }
        }
    }
}
