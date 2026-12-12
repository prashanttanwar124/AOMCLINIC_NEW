<?php

use App\Models\Appointment;
use App\Models\ClinicSetting;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

test('unauthenticated guests are redirected to login from clinic settings and receipts', function () {
    $response = $this->get(route('admin.clinic-settings'));
    $response->assertRedirect(route('login'));

    $response2 = $this->post(route('admin.clinic-settings.update'), []);
    $response2->assertRedirect(route('login'));

    $appointment = Appointment::factory()->create();
    $response3 = $this->get(route('admin.appointments.receipt', $appointment));
    $response3->assertRedirect(route('login'));
});

test('unauthorized users without manage staff permission cannot access clinic settings', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('admin.clinic-settings'));
    $response->assertForbidden();

    $response2 = $this->actingAs($user)->post(route('admin.clinic-settings.update'), []);
    $response2->assertForbidden();
});

test('authorized users with manage staff permission can view clinic settings', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    ClinicSetting::query()->create([
        'clinic_name' => 'My Health Clinic',
        'tagline' => 'Healing Consciously',
        'doctor_name' => 'Dr. Jane Doe',
        'doctor_qualifications' => 'MBBS, MD',
        'doctor_title' => 'Senior Consultant',
        'doctor_registration_no' => 'REG12345',
        'clinic_registration_no' => 'CLINIC67890',
        'address' => '123 Health Ave, Clinic City',
        'phone' => '1234567890',
        'email' => 'jane@clinic.com',
        'logo_path' => 'clinic/test-logo.png',
    ]);

    $response = $this->actingAs($user)->get(route('admin.clinic-settings'));
    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/ClinicSettings')
            ->where('settings.clinic_name', 'My Health Clinic')
            ->where('settings.tagline', 'Healing Consciously')
            ->where('settings.doctor_name', 'Dr. Jane Doe')
            ->where('settings.doctor_qualifications', 'MBBS, MD')
            ->where('settings.doctor_title', 'Senior Consultant')
            ->where('settings.doctor_registration_no', 'REG12345')
            ->where('settings.clinic_registration_no', 'CLINIC67890')
            ->where('settings.address', '123 Health Ave, Clinic City')
            ->where('settings.phone', '1234567890')
            ->where('settings.email', 'jane@clinic.com')
            ->has('settings.logo_url')
        );
});

test('authorized users can update clinic settings and upload logo', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    $logo = UploadedFile::fake()->image('logo.jpg');

    $payload = [
        'clinic_name' => 'New Clinic Name',
        'tagline' => 'Conscious Care Daily',
        'doctor_name' => 'Dr. John Smith',
        'doctor_qualifications' => 'BAMS',
        'doctor_title' => 'Acupuncture Expert',
        'doctor_registration_no' => 'REG999',
        'clinic_registration_no' => 'CLINIC999',
        'address' => '456 New Street',
        'phone' => '0987654321',
        'email' => 'john@clinic.com',
        'logo' => $logo,
    ];

    $response = $this->actingAs($user)->post(route('admin.clinic-settings.update'), $payload);
    $response->assertRedirect();
    $response->assertSessionHasNoErrors();

    $settings = ClinicSetting::current();
    expect($settings->clinic_name)->toBe('New Clinic Name')
        ->and($settings->tagline)->toBe('Conscious Care Daily')
        ->and($settings->doctor_name)->toBe('Dr. John Smith')
        ->and($settings->doctor_qualifications)->toBe('BAMS')
        ->and($settings->doctor_title)->toBe('Acupuncture Expert')
        ->and($settings->doctor_registration_no)->toBe('REG999')
        ->and($settings->clinic_registration_no)->toBe('CLINIC999')
        ->and($settings->address)->toBe('456 New Street')
        ->and($settings->phone)->toBe('0987654321')
        ->and($settings->email)->toBe('john@clinic.com')
        ->and($settings->logo_path)->not->toBeNull();

    Storage::disk('public')->assertExists($settings->logo_path);
});

test('clinic settings validation prevents invalid emails or images', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    $payload = [
        'email' => 'invalid-email',
        'logo' => UploadedFile::fake()->create('document.pdf', 500, 'application/pdf'),
    ];

    $response = $this->actingAs($user)->post(route('admin.clinic-settings.update'), $payload);
    $response->assertSessionHasErrors(['email', 'logo']);
});

test('authenticated staff can view appointment receipt', function () {
    $user = User::factory()->create();

    $patient = Patient::factory()->create(['name' => 'Test Patient']);
    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'diagnosis' => 'Chronic pain',
        'days_prescription' => 5,
        'amount' => '150.00',
    ]);

    ClinicSetting::query()->create([
        'clinic_name' => 'Test Clinic',
        'doctor_name' => 'Dr. Test',
    ]);

    $response = $this->actingAs($user)->get(route('admin.appointments.receipt', $appointment));
    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/appointments/Receipt')
            ->where('appointment.id', $appointment->id)
            ->where('appointment.patient_name', 'Test Patient')
            ->where('appointment.diagnosis', 'Chronic pain')
            ->where('appointment.days_prescription', 5)
            ->where('appointment.amount', '150.00')
            ->where('clinic.clinic_name', 'Test Clinic')
            ->where('clinic.doctor_name', 'Dr. Test')
        );
});

test('authorized users can upload raster PNG and WebP logos and SVG logos are rejected for XSS protection', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    $pngLogo = UploadedFile::fake()->image('clinic-logo.png', 200, 200);

    $this->actingAs($user)->post(route('admin.clinic-settings.update'), [
        'clinic_name' => 'Raster Clinic',
        'logo' => $pngLogo,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $settings = ClinicSetting::current();
    $firstLogoPath = $settings->logo_path;

    expect($firstLogoPath)->not->toBeNull();
    Storage::disk('public')->assertExists($firstLogoPath);

    $webpLogo = UploadedFile::fake()->image('clinic-logo.webp', 200, 200);

    $this->actingAs($user)->post(route('admin.clinic-settings.update'), [
        'clinic_name' => 'Raster Clinic',
        'logo' => $webpLogo,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $settings = ClinicSetting::current();
    expect($settings->logo_path)->not->toBeNull()
        ->and($settings->logo_path)->not->toBe($firstLogoPath);

    Storage::disk('public')->assertExists($settings->logo_path);
    Storage::disk('public')->assertMissing($firstLogoPath);

    $svgLogo = UploadedFile::fake()->createWithContent(
        'logo.svg',
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><circle cx="50" cy="50" r="40" /></svg>'
    );

    $this->actingAs($user)->post(route('admin.clinic-settings.update'), [
        'clinic_name' => 'SVG Clinic',
        'logo' => $svgLogo,
    ])->assertSessionHasErrors('logo');

    expect(ClinicSetting::current()->logo_path)->toBe($settings->logo_path);
});

test('clinic settings page loads deferred sms balance from sms gateway', function () {
    config([
        'inertia.ssr.enabled' => false,
        'services.sms_gateway.enabled' => true,
        'services.sms_gateway.base_url' => 'https://unify.smsgateway.center/SMSApi',
        'services.sms_gateway.user_id' => 'aomclinic',
        'services.sms_gateway.password' => 'secret',
        'services.sms_gateway.sender_id' => 'AOMCLI',
    ]);

    Http::preventStrayRequests();
    Http::fake([
        'unify.smsgateway.center/SMSApi/account/readstatus*' => Http::response([
            'response' => [
                'status' => 'success',
                'account' => [
                    'smsBalance' => '1850',
                    'expiryDate' => '2027-06-30',
                ],
            ],
        ]),
    ]);

    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('access admin panel', 'web'));
    $user->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    $this->actingAs($user)
        ->get(route('admin.clinic-settings'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/ClinicSettings')
            ->missing('smsBalance')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('smsBalance.configured', true)
                ->where('smsBalance.available', true)
                ->where('smsBalance.balance', '1850')
                ->where('smsBalance.expiry_date', '2027-06-30')
                ->where('smsBalance.sender_id', 'AOMCLI')
            )
        );
});

test('clinic tagline defaults to healing consciously and is shared on login and patient pages', function () {
    $patient = Patient::factory()->create();

    $this->get(route('patient.login'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/auth/Login')
            ->where('clinic.tagline', 'Healing Consciously')
        );

    $this->get(route('home'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Welcome')
            ->where('clinic.tagline', 'Healing Consciously')
        );

    $this->actingAs($patient, 'patient')
        ->get(route('patient.dashboard'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/Dashboard')
            ->where('clinic.tagline', 'Healing Consciously')
        );

    ClinicSetting::query()->create([
        'clinic_name' => 'AOM Clinic',
        'tagline' => 'Healing Consciously Every Day',
    ]);

    $this->actingAs($patient, 'patient')
        ->get(route('patient.dashboard'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('clinic.tagline', 'Healing Consciously Every Day')
        );

    auth('patient')->logout();

    $this->get(route('patient.login'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('clinic.tagline', 'Healing Consciously Every Day')
        );
});
