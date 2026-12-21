<?php

use App\Models\Patient;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Cookie;

test('patient login screen can be rendered on care url', function () {
    expect(route('patient.login', absolute: false))->toBe('/care/login')
        ->and(route('patient.dashboard', absolute: false))->toBe('/care/dashboard');

    $this->get('/patient/login')->assertNotFound();

    $response = $this->get(route('patient.login'));

    $response->assertOk();
});

test('patient registration routes are disabled', function () {
    $this->get('/care/register')->assertNotFound();
    $this->get('/patient/register')->assertNotFound();
    $this->post('/care/register', [
        'name' => 'Patient User',
        'email' => 'patient@example.com',
        'phone' => '9876543210',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();
    $this->post('/patient/register', [
        'name' => 'Patient User',
        'email' => 'patient@example.com',
        'phone' => '9876543210',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();
});

test('staff registration routes are disabled', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'Staff User',
        'email' => 'staff@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();
});

test('patients can authenticate using the patient login screen', function () {
    $patient = Patient::factory()->create();

    $response = $this->post(route('patient.login.store'), [
        'email' => $patient->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($patient, 'patient');
    $response->assertRedirect(route('patient.dashboard', absolute: false));
});

test('guests are redirected away from the patient dashboard', function () {
    $response = $this->get(route('patient.dashboard'));

    $response->assertRedirect(route('patient.login'));
});

test('authenticated patients can visit the patient dashboard', function () {
    $patient = Patient::factory()->create();

    $response = $this->actingAs($patient, 'patient')->get(route('patient.dashboard'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/Dashboard'));
});

test('patients can authenticate using their phone number with or without country code', function () {
    $patient = Patient::factory()->create([
        'email' => null,
        'phone' => '9876543210',
        'country_calling_code' => '91',
        'password' => 'password',
    ]);

    // Login with local 10-digit phone number
    $response = $this->post(route('patient.login.store'), [
        'email' => '9876543210',
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($patient, 'patient');
    $response->assertRedirect(route('patient.dashboard', absolute: false));

    $this->post(route('patient.logout'));

    // Login with formatted +91 phone number
    $response2 = $this->post(route('patient.login.store'), [
        'email' => '+91 98765-43210',
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($patient, 'patient');
    $response2->assertRedirect(route('patient.dashboard', absolute: false));
});

test('patients cannot authenticate with phone number and wrong password', function () {
    Patient::factory()->create([
        'phone' => '9876543210',
        'country_calling_code' => '91',
        'password' => 'password',
    ]);

    $this->post(route('patient.login.store'), [
        'email' => '9876543210',
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest('patient');
});

test('patients can log out', function () {
    $patient = Patient::factory()->create();

    $response = $this->actingAs($patient, 'patient')->post(route('patient.logout'));

    $this->assertGuest('patient');
    $response->assertRedirect(route('patient.login'));
});

test('patients can stay signed in via remember me with email or phone and standard checkbox values', function () {
    $patient = Patient::factory()->create([
        'email' => 'remember-patient@example.com',
        'phone' => '9876543211',
        'country_calling_code' => '91',
        'password' => 'password',
        'remember_token' => null,
    ]);

    $recallerName = Auth::guard('patient')->getRecallerName();

    // Standard HTML checkbox value "on" must not fail boolean validation
    $response = $this->post(route('patient.login.store'), [
        'email' => $patient->email,
        'password' => 'password',
        'remember' => 'on',
    ]);

    $response->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($patient, 'patient');
    $response->assertRedirect(route('patient.dashboard', absolute: false));
    $response->assertCookie($recallerName);

    $patient->refresh();
    expect($patient->remember_token)->not->toBeNull();

    $recallerCookie = collect($response->headers->getCookies())
        ->first(fn (Cookie $cookie): bool => $cookie->getName() === $recallerName);

    expect($recallerCookie)->not->toBeNull()
        ->and($recallerCookie->getExpiresTime())->toBeGreaterThan(now()->addDays(300)->getTimestamp());

    $plainRecaller = CookieValuePrefix::remove(Crypt::decryptString((string) $recallerCookie->getValue()));

    // Simulate expired session / new browser visit carrying only the remember cookie
    Auth::forgetGuards();
    $this->flushSession();

    $this->withCookie($recallerName, $plainRecaller)
        ->get(route('patient.dashboard'))
        ->assertOk();

    $this->assertAuthenticatedAs($patient, 'patient');
    expect(Auth::guard('patient')->viaRemember())->toBeTrue();

    // Visiting /care/login while remembered must redirect to /care/dashboard, not admin /dashboard
    Auth::forgetGuards();
    $this->flushSession();

    $this->withCookie($recallerName, $plainRecaller)
        ->get(route('patient.login'))
        ->assertRedirect(route('patient.dashboard'));

    // Phone login with remember=1 also sets persistent recaller cookie
    Auth::forgetGuards();
    $this->flushSession();

    $phoneResponse = $this->post(route('patient.login.store'), [
        'email' => '9876543211',
        'password' => 'password',
        'remember' => '1',
    ]);

    $phoneResponse->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($patient, 'patient');
    $phoneResponse->assertCookie($recallerName);
});

test('patient login always issues a persistent recaller cookie even without remember field and clears it on logout', function () {
    $patient = Patient::factory()->create([
        'phone' => '9876543212',
        'country_calling_code' => '91',
        'remember_token' => null,
    ]);
    $recallerName = Auth::guard('patient')->getRecallerName();

    $response = $this->post(route('patient.login.store'), [
        'email' => $patient->email,
        'password' => 'password',
    ]);

    $response->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($patient, 'patient');
    $response->assertCookie($recallerName);

    $recallerCookie = collect($response->headers->getCookies())
        ->first(fn (Cookie $cookie): bool => $cookie->getName() === $recallerName);

    expect($recallerCookie)->not->toBeNull()
        ->and($recallerCookie->getExpiresTime())->toBeGreaterThan(now()->addDays(300)->getTimestamp());

    $plainRecaller = CookieValuePrefix::remove(Crypt::decryptString((string) $recallerCookie->getValue()));

    // Simulate expired session -> patient stays signed in automatically
    Auth::forgetGuards();
    $this->flushSession();

    $this->withCookie($recallerName, $plainRecaller)
        ->get(route('patient.dashboard'))
        ->assertOk();

    $this->assertAuthenticatedAs($patient, 'patient');
    expect(Auth::guard('patient')->viaRemember())->toBeTrue();

    // Explicit logout rotates remember_token, expires the cookie, and prevents old recaller cookie from logging back in
    $patient->refresh();
    $oldToken = $patient->remember_token;

    $logoutResponse = $this->post(route('patient.logout'));
    $logoutResponse->assertRedirect(route('patient.login'));
    $logoutResponse->assertCookieExpired($recallerName);

    $this->assertGuest('patient');
    expect($patient->fresh()->remember_token)->not->toBe($oldToken);

    Auth::forgetGuards();
    $this->flushSession();

    $this->withCookie($recallerName, $plainRecaller)
        ->get(route('patient.dashboard'))
        ->assertRedirect(route('patient.login'));

    // Phone login without remember parameter also sets persistent recaller cookie
    $phoneResponse = $this->post(route('patient.login.store'), [
        'email' => '9876543212',
        'password' => 'password',
    ]);

    $phoneResponse->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($patient, 'patient');
    $phoneResponse->assertCookie($recallerName);
});

test('patients can authenticate using a leading-zero phone number and legacy un-normalized rows', function () {
    $patient = Patient::factory()->create([
        'email' => null,
        'phone' => '9876543215',
        'country_calling_code' => '91',
        'password' => 'password',
    ]);

    $this->post(route('patient.login.store'), [
        'email' => '09876543215',
        'password' => 'password',
    ])->assertRedirect(route('patient.dashboard', absolute: false));

    $this->assertAuthenticatedAs($patient, 'patient');
    $this->post(route('patient.logout'));

    // Legacy row without normalized_phone populated still authenticates cleanly
    DB::table('patients')->where('id', $patient->id)->update(['normalized_phone' => null]);

    $this->post(route('patient.login.store'), [
        'email' => '0 98765-43215',
        'password' => 'password',
    ])->assertRedirect(route('patient.dashboard', absolute: false));

    $this->assertAuthenticatedAs($patient->fresh(), 'patient');
});

test('patient login rate limiter normalizes phone variants into the same bucket and validation rejects invalid identifiers', function () {
    Patient::factory()->create([
        'email' => null,
        'phone' => '9876543299',
        'country_calling_code' => '91',
        'password' => 'correct-password',
    ]);

    foreach (['9876543299', '+91-9876543299', '09876543299', '98765 43299'] as $variant) {
        $this->post(route('patient.login.store'), [
            'email' => $variant,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
    }

    // Non-email garbage string fails validation AND counts toward the same normalized phone bucket
    $this->post(route('patient.login.store'), [
        'email' => '9876543299a',
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');

    // 6th request within 1 minute is rate-limited even with the correct password
    $this->post(route('patient.login.store'), [
        'email' => '9876543299',
        'password' => 'correct-password',
    ])->assertTooManyRequests();

    $this->assertGuest('patient');
});

test('phone login resolves shared phone accounts safely by password and primary preference and fails safely on ambiguity', function () {
    // Primary + dependent with same phone and different passwords
    $primary = Patient::factory()->create([
        'email' => null,
        'phone' => '9876501111',
        'country_calling_code' => '91',
        'password' => 'primary-pass',
        'parent_id' => null,
    ]);

    $dependent = Patient::factory()->create([
        'email' => null,
        'phone' => '9876501111',
        'country_calling_code' => '91',
        'password' => 'dependent-pass',
        'parent_id' => $primary->id,
    ]);

    $this->post(route('patient.login.store'), [
        'email' => '9876501111',
        'password' => 'dependent-pass',
    ])->assertRedirect(route('patient.dashboard', absolute: false));

    $this->assertAuthenticatedAs($dependent, 'patient');
    $this->post(route('patient.logout'));

    // Primary + dependent with same phone and same password prefers primary
    $sharedPrimary = Patient::factory()->create([
        'email' => null,
        'phone' => '9876502222',
        'country_calling_code' => '91',
        'password' => 'shared-pass',
        'parent_id' => null,
    ]);

    Patient::factory()->create([
        'email' => null,
        'phone' => '9876502222',
        'country_calling_code' => '91',
        'password' => 'shared-pass',
        'parent_id' => $sharedPrimary->id,
    ]);

    $this->post(route('patient.login.store'), [
        'email' => '9876502222',
        'password' => 'shared-pass',
    ])->assertRedirect(route('patient.dashboard', absolute: false));

    $this->assertAuthenticatedAs($sharedPrimary, 'patient');
    $this->post(route('patient.logout'));

    // Two distinct primary accounts with identical phone and identical password fail safely
    Patient::factory()->create([
        'email' => null,
        'phone' => '9876503333',
        'country_calling_code' => '91',
        'password' => 'duplicate-pass',
        'parent_id' => null,
    ]);

    Patient::factory()->create([
        'email' => null,
        'phone' => '9876503333',
        'country_calling_code' => '91',
        'password' => 'duplicate-pass',
        'parent_id' => null,
    ]);

    $this->post(route('patient.login.store'), [
        'email' => '9876503333',
        'password' => 'duplicate-pass',
    ])->assertSessionHasErrors('email');

    $this->assertGuest('patient');
});
