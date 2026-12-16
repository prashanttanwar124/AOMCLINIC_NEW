<?php

use App\Models\ClinicSetting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

test('guests and patients can view public terms and conditions, privacy policy, and json modal endpoint with tailored defaults', function () {
    ClinicSetting::query()->create([
        'clinic_name' => 'AOM Homeopathic Clinic',
        'doctor_name' => 'Dr. Appasaheb S. Waghmare',
        'phone' => '+91 98765 43210',
        'email' => 'care@aomclinic.com',
        'address' => 'Virar West, Maharashtra',
    ]);

    $this->get(route('legal.terms'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('LegalDocument')
            ->where('activeDocument', 'terms')
            ->where('clinic.name', 'AOM Homeopathic Clinic')
            ->where('termsAndConditions', fn (string $text): bool => str_contains($text, 'AOM Homeopathic Clinic')
                && str_contains($text, 'Medicine Bookings')
                && str_contains($text, 'Live Token Queue')
            )
        );

    $this->get(route('legal.privacy'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('LegalDocument')
            ->where('activeDocument', 'privacy')
            ->where('privacyPolicy', fn (string $text): bool => str_contains($text, 'AOM Homeopathic Clinic')
                && str_contains($text, 'Health & Clinical Information')
                && str_contains($text, '+91 98765 43210')
            )
        );

    $this->getJson(route('legal.show'))
        ->assertOk()
        ->assertJsonPath('clinic.name', 'AOM Homeopathic Clinic')
        ->assertJsonStructure([
            'clinic' => ['name', 'tagline', 'doctorName', 'phone', 'email', 'address', 'logoUrl'],
            'termsAndConditions',
            'privacyPolicy',
            'updatedAtLabel',
        ]);
});

test('authorized admin can edit terms and conditions and privacy policy from clinic settings', function () {
    $admin = User::factory()->create();
    $admin->givePermissionTo(Permission::findOrCreate('access admin panel', 'web'));
    $admin->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    ClinicSetting::query()->create([
        'clinic_name' => 'AOM Clinic',
    ]);

    $customTerms = "## 1. Clinic Rules\n- Please arrive 10 minutes before your token turn.";
    $customPrivacy = "## 1. Patient Privacy\n- All medical records remain strictly confidential.";

    $this->actingAs($admin)
        ->post(route('admin.clinic-settings.update'), [
            'clinic_name' => 'AOM Clinic',
            'terms_and_conditions' => $customTerms,
            'privacy_policy' => $customPrivacy,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $settings = ClinicSetting::current();
    expect($settings->terms_and_conditions)->toBe($customTerms)
        ->and($settings->privacy_policy)->toBe($customPrivacy)
        ->and($settings->legal_updated_at)->not->toBeNull();

    $this->get(route('legal.terms'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('LegalDocument')
            ->where('termsAndConditions', $customTerms)
        );

    $this->get(route('legal.privacy'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('LegalDocument')
            ->where('privacyPolicy', $customPrivacy)
        );

    $this->getJson(route('legal.show'))
        ->assertOk()
        ->assertJsonPath('termsAndConditions', $customTerms)
        ->assertJsonPath('privacyPolicy', $customPrivacy);

    $this->actingAs($admin)
        ->get(route('admin.clinic-settings'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/ClinicSettings')
            ->where('settings.terms_and_conditions', $customTerms)
            ->where('settings.privacy_policy', $customPrivacy)
            ->where('settings.legal_updated_at_label', fn (?string $val): bool => filled($val))
        );
});

test('clearing custom legal policies falls back cleanly to project defaults', function () {
    $admin = User::factory()->create();
    $admin->givePermissionTo(Permission::findOrCreate('access admin panel', 'web'));
    $admin->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    ClinicSetting::query()->create([
        'clinic_name' => 'AOM Clinic',
        'terms_and_conditions' => 'Old custom terms',
        'privacy_policy' => 'Old custom privacy',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.clinic-settings.update'), [
            'clinic_name' => 'AOM Clinic',
            'terms_and_conditions' => '',
            'privacy_policy' => '',
        ])
        ->assertRedirect();

    $settings = ClinicSetting::current();
    expect($settings->terms_and_conditions)->toBeNull()
        ->and($settings->privacy_policy)->toBeNull()
        ->and($settings->resolvedTermsAndConditions())->toContain('AOM Clinic')
        ->and($settings->resolvedPrivacyPolicy())->toContain('Health & Clinical Information');
});

test('home landing page and patient login page load cleanly for patients', function () {
    ClinicSetting::query()->create([
        'clinic_name' => 'AOM Homeopathic Clinic',
        'tagline' => 'Healing Consciously',
        'doctor_name' => 'Dr. Appasaheb S. Waghmare',
        'phone' => '+91 98765 43210',
    ]);

    $this->get(route('home'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Welcome')
            ->where('clinic.name', 'AOM Homeopathic Clinic')
            ->where('clinic.doctorName', 'Dr. Appasaheb S. Waghmare')
            ->has('schedule.bookingEnabled')
            ->has('schedule.morningOpening')
            ->has('schedule.eveningOpening')
        );

    $this->get(route('patient.login'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/auth/Login')
        );
});

test('updating clinic details dynamically updates Contact Us and clinic name in terms and privacy even when stale default snapshots were previously saved', function () {
    $admin = User::factory()->create();
    $admin->givePermissionTo(Permission::findOrCreate('access admin panel', 'web'));
    $admin->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    // Simulate old production state where default templates were previously saved with test values "sa" / "sasa"
    $legacySettings = ClinicSetting::query()->create([
        'clinic_name' => 'sa',
        'doctor_name' => 'Dr. Old Name',
        'phone' => 'sasa',
        'email' => 'old@example.com',
        'address' => 'Old Address',
    ]);

    $staleTermsSnapshot = $legacySettings->defaultTermsAndConditions();
    $stalePrivacySnapshot = $legacySettings->defaultPrivacyPolicy();

    $legacySettings->update([
        'terms_and_conditions' => $staleTermsSnapshot,
        'privacy_policy' => $stalePrivacySnapshot,
    ]);

    // Admin updates clinic details while browser submits the old pre-filled textareas
    $this->actingAs($admin)
        ->post(route('admin.clinic-settings.update'), [
            'clinic_name' => 'AOM Homeopathic Clinic',
            'doctor_name' => 'Dr. Appasaheb S. Waghmare',
            'doctor_qualifications' => 'M.D. (HOM)',
            'phone' => '+91 98765 43210',
            'email' => 'care@aomclinic.in',
            'address' => 'A-104, Ganesh Residency, Vasai Road (W)',
            'terms_and_conditions' => $staleTermsSnapshot,
            'privacy_policy' => $stalePrivacySnapshot,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $fresh = ClinicSetting::current();
    expect($fresh->terms_and_conditions)->toBeNull()
        ->and($fresh->privacy_policy)->toBeNull();

    $this->get(route('legal.terms'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('termsAndConditions', fn (string $text): bool => str_contains($text, 'Clinic: AOM Homeopathic Clinic')
                && str_contains($text, 'Consulting Doctor: Dr. Appasaheb S. Waghmare, M.D. (HOM)')
                && str_contains($text, 'Phone: +91 98765 43210')
                && str_contains($text, 'Email: care@aomclinic.in')
                && str_contains($text, 'Address: A-104, Ganesh Residency, Vasai Road (W)')
                && ! str_contains($text, 'Phone: sasa')
                && ! str_contains($text, 'Clinic: sa')
            )
        );

    $this->get(route('legal.privacy'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('privacyPolicy', fn (string $text): bool => str_contains($text, 'Clinic: AOM Homeopathic Clinic')
                && str_contains($text, 'Phone: +91 98765 43210')
                && ! str_contains($text, 'Phone: sasa')
                && ! str_contains($text, 'Clinic: sa')
            )
        );
});

test('custom legal policies keep custom clauses intact while dynamically updating their Contact Us section', function () {
    $settings = ClinicSetting::query()->create([
        'clinic_name' => 'AOM Homeopathic Clinic',
        'doctor_name' => 'Dr. Appasaheb S. Waghmare',
        'doctor_qualifications' => 'M.D. (HOM)',
        'phone' => '+91 99887 76655',
        'email' => 'hello@aomclinic.in',
        'address' => 'Vasai Road West, Palghar',
        'terms_and_conditions' => "## 1. Custom Clinic Policy\n- Arrive 15 minutes early.\n\n## 2. Contact Us\nIf you have questions about these Terms & Conditions, please contact sa:\n- Clinic: sa\n- Phone: sasa\n- Email: old@gmail.com",
        'privacy_policy' => "## 1. Custom Privacy Clause\n- Strict confidentiality.\n\n## 2. Contact Us\nFor privacy questions, please contact sa:\n- Clinic: sa\n- Phone: sasa",
    ]);

    expect($settings->resolvedTermsAndConditions())
        ->toContain('## 1. Custom Clinic Policy')
        ->toContain('- Arrive 15 minutes early.')
        ->toContain('## 2. Contact Us')
        ->toContain('- Clinic: AOM Homeopathic Clinic')
        ->toContain('- Consulting Doctor: Dr. Appasaheb S. Waghmare, M.D. (HOM)')
        ->toContain('- Phone: +91 99887 76655')
        ->toContain('- Email: hello@aomclinic.in')
        ->toContain('- Address: Vasai Road West, Palghar')
        ->not->toContain('Phone: sasa')
        ->not->toContain('Clinic: sa');

    expect($settings->resolvedPrivacyPolicy())
        ->toContain('## 1. Custom Privacy Clause')
        ->toContain('- Clinic: AOM Homeopathic Clinic')
        ->toContain('- Phone: +91 99887 76655')
        ->not->toContain('Phone: sasa');
});
