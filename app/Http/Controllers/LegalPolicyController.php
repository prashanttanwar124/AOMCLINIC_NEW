<?php

namespace App\Http\Controllers;

use App\Models\BookingSetting;
use App\Models\ClinicSetting;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class LegalPolicyController extends Controller
{
    /**
     * Show the public Terms & Conditions page.
     */
    public function terms(): Response
    {
        return Inertia::render('LegalDocument', [
            ...$this->buildPayload(),
            'activeDocument' => 'terms',
        ]);
    }

    /**
     * Show the public Privacy Policy page.
     */
    public function privacy(): Response
    {
        return Inertia::render('LegalDocument', [
            ...$this->buildPayload(),
            'activeDocument' => 'privacy',
        ]);
    }

    /**
     * Return current clinic Terms & Conditions and Privacy Policy as JSON for modal viewers.
     */
    public function show(): JsonResponse
    {
        return response()->json($this->buildPayload());
    }

    /**
     * Build the shared clinic legal document payload.
     *
     * @return array<string, mixed>
     */
    private function buildPayload(): array
    {
        $settings = ClinicSetting::current();
        $updatedAt = $settings->legal_updated_at ?? $settings->updated_at;

        return [
            'clinic' => [
                'name' => $settings->resolvedClinicName(),
                'tagline' => $settings->resolvedTagline(),
                'doctorName' => $settings->doctor_name,
                'phone' => $settings->phone,
                'email' => $settings->email,
                'address' => $settings->address,
                'logoUrl' => $settings->logoUrl(),
            ],
            'termsAndConditions' => $settings->resolvedTermsAndConditions(),
            'privacyPolicy' => $settings->resolvedPrivacyPolicy(),
            'updatedAtLabel' => $updatedAt
                ? $updatedAt->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y')
                : BookingSetting::clinicToday()->format('d M Y'),
        ];
    }
}
