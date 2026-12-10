<?php

use App\Models\Patient;
use Inertia\Testing\AssertableInertia as Assert;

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
