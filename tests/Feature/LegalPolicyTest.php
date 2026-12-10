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
