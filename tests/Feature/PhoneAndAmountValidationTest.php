<?php

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use App\Rules\ValidPhoneNumber;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

test('ValidPhoneNumber accepts valid phone formats and rejects letters or symbol-only strings', function (string $value, bool $expectedValid) {
    $validator = Validator::make(
        ['phone' => $value],
        ['phone' => ['required', 'string', new ValidPhoneNumber]],
    );

    expect($validator->passes())->toBe($expectedValid);
})->with([
    'plain 10-digit Indian mobile' => ['9876543210', true],
    'international with spaces' => ['+91 98765 43210', true],
    'north american formatted' => ['(416) 555-1234', true],
    'landline with hyphen' => ['022-28901234', true],
    'letters with country prefix' => ['+91Vasaiwest', false],
    'letters mixed with digits' => ['9876543210abc', false],
    'dashes only' => ['-------', false],
    'parentheses only' => ['(((())))', false],
    'embedded plus sign' => ['987+6543210', false],
    'too few digits' => ['123456', false],
    'too many digits' => ['1234567890123456', false],
    'special symbols' => ['98765@4321', false],
]);

test('admin patient creation rejects letters and symbol-only phone numbers', function (string $badPhone) {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('manage patients', 'web'));

    $this->actingAs($user)
        ->postJson(route('admin.patients.store'), [
            'name' => 'Ramesh Patel',
            'phone' => $badPhone,
            'country_code' => 'IN',
            'country_calling_code' => '91',
            'city' => 'Mumbai',
            'address' => '123 Main Road',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone']);
})->with([
    'letters' => ['+91Vasaiwest'],
    'dashes only' => ['-------'],
    'too short' => ['12345'],
]);

test('clinic settings rejects invalid phone characters and accepts formatted clinic numbers', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    $this->actingAs($user)
        ->post(route('admin.clinic-settings.update'), [
            'clinic_name' => 'AOM Clinic',
            'phone' => 'call-me-now',
        ])
        ->assertSessionHasErrors(['phone']);

    $this->actingAs($user)
        ->post(route('admin.clinic-settings.update'), [
            'clinic_name' => 'AOM Clinic',
            'phone' => '-------',
        ])
        ->assertSessionHasErrors(['phone']);

    $this->actingAs($user)
        ->post(route('admin.clinic-settings.update'), [
            'clinic_name' => 'AOM Clinic',
            'phone' => '+91 98765 43210',
        ])
        ->assertSessionHasNoErrors();
});

test('staff creation and profile update reject phone numbers containing letters', function () {
    $admin = User::factory()->create();
    $admin->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));
    $staffRole = Role::findOrCreate('Staff', 'web');

    $this->actingAs($admin)
        ->post(route('admin.users.store'), [
            'name' => 'Reception Desk',
            'email' => 'desk@clinic.test',
            'phone' => '9876543210abc',
            'password' => 'StrongPass123!',
            'roles' => [$staffRole->name],
        ])
        ->assertSessionHasErrors(['phone']);

    $this->actingAs($admin)
        ->patchJson(route('profile.update'), [
            'name' => $admin->name,
            'email' => $admin->email,
            'phone' => '9876543210abc',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone']);
});

test('appointments and courier parcels reject non-numeric amounts', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('manage patients', 'web'));

    $patient = Patient::factory()->create();
    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
    ]);

    $this->actingAs($user)
        ->patchJson(route('booking.update', $appointment), [
            'chief_complaint' => 'Headache',
            'present_complaint' => 'Two days',
            'medication_instructions' => 'After meals',
            'amount' => '500rs',
            'complete' => false,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['amount']);

    $this->actingAs($user)
        ->postJson(route('admin.courier-parcels.store'), [
            'patient_id' => $patient->id,
            'parcel_status' => 'order_received',
            'parcel_date' => '2026-12-15',
            'amount' => 'abc',
            'payment_status' => 'unpaid',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['amount']);
});
