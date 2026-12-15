<?php

use App\Http\Requests\Patient\Auth\StorePatientRegistrationRequest;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

test('clinic:link-duplicate-phones links duplicate primary accounts cleanly and unblocks phone login', function () {
    $primaryWithAppt = Patient::factory()->create([
        'name' => 'Prashant Tanwar',
        'phone' => '+917028489282',
        'email' => '16752@gmail.com',
        'password' => 'ResetPass123!',
        'parent_id' => null,
    ]);
    Appointment::factory()->create(['patient_id' => $primaryWithAppt->id]);

    $duplicatePrimary = Patient::factory()->create([
        'name' => 'Prashant Tanwar',
        'phone' => '7028489282',
        'email' => 'prashant@example.com',
        'password' => 'ResetPass123!',
        'parent_id' => null,
    ]);

    $grandchild = Patient::factory()->create([
        'name' => 'Child Member',
        'phone' => null,
        'parent_id' => $duplicatePrimary->id,
    ]);

    // Dry run does not mutate records
    $this->artisan('clinic:link-duplicate-phones --dry-run')
        ->expectsOutputToContain('[Dry Run] Linked 1 duplicate primary accounts across 1 phone numbers (re-parented 0 dependents).')
        ->assertSuccessful();

    expect($duplicatePrimary->fresh()->parent_id)->toBeNull();

    // Live run picks the candidate with dependents/appointments properly (duplicatePrimary has 1 child, so it wins)
    $this->artisan('clinic:link-duplicate-phones')
        ->expectsOutputToContain('Linked 1 duplicate primary accounts across 1 phone numbers (re-parented 0 dependents).')
        ->assertSuccessful();

    // Wait: duplicatePrimary had 1 dependent so it stayed primary, primaryWithAppt linked under it
    expect($duplicatePrimary->fresh()->parent_id)->toBeNull()
        ->and($primaryWithAppt->fresh()->parent_id)->toBe($duplicatePrimary->id)
        ->and($primaryWithAppt->fresh()->phone)->toBeNull()
        ->and($primaryWithAppt->fresh()->normalized_phone)->toBeNull()
        ->and($grandchild->fresh()->parent_id)->toBe($duplicatePrimary->id);

    // Second run is idempotent
    $this->artisan('clinic:link-duplicate-phones')
        ->expectsOutputToContain('No duplicate primary phone numbers found.')
        ->assertSuccessful();

    // Phone login now succeeds cleanly without ambiguity
    $this->post(route('patient.login.store'), [
        'email' => '7028489282',
        'password' => 'ResetPass123!',
    ])->assertRedirect(route('patient.dashboard', absolute: false));

    $this->assertAuthenticatedAs($duplicatePrimary, 'patient');
});

test('clinic:link-duplicate-phones flattens secondary children onto canonical primary when primary has more dependents', function () {
    $canonical = Patient::factory()->create([
        'name' => 'Family Head',
        'phone' => '9876543210',
        'parent_id' => null,
    ]);
    Patient::factory()->count(2)->create(['parent_id' => $canonical->id, 'phone' => null]);

    $secondary = Patient::factory()->create([
        'name' => 'Secondary Head',
        'phone' => '+919876543210',
        'parent_id' => null,
    ]);
    $secondaryChild = Patient::factory()->create(['parent_id' => $secondary->id, 'phone' => null]);

    $this->artisan('clinic:link-duplicate-phones')
        ->expectsOutputToContain('Linked 1 duplicate primary accounts across 1 phone numbers (re-parented 1 dependents).')
        ->assertSuccessful();

    expect($canonical->fresh()->parent_id)->toBeNull()
        ->and($secondary->fresh()->parent_id)->toBe($canonical->id)
        ->and($secondaryChild->fresh()->parent_id)->toBe($canonical->id);
});

test('duplicate phone checks reject leading-zero, country-code, and formatted variants across admin and registration', function (string $variant) {
    $staff = User::factory()->create();
    $staff->givePermissionTo(Permission::findOrCreate('manage patients', 'web'));

    Patient::factory()->create([
        'name' => 'Original Patient',
        'phone' => '9876543210',
        'country_calling_code' => '91',
    ]);

    $this->actingAs($staff)
        ->postJson(route('admin.patients.store'), [
            'name' => 'Duplicate Attempt',
            'phone' => $variant,
            'country_code' => 'IN',
            'country_calling_code' => '91',
            'city' => 'Mumbai',
            'address' => '10 Main Road',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone']);

    $request = StorePatientRegistrationRequest::create('/register', 'POST', [
        'name' => 'Self Register Duplicate',
        'email' => 'unique-new@example.com',
        'phone' => $variant,
        'country_code' => 'IN',
        'country_calling_code' => '91',
        'date_of_birth' => '1995-05-10',
        'gender' => 'male',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
    ]);
    $validator = Validator::make($request->all(), $request->rules());
    $validator->after($request->after());

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->has('phone'))->toBeTrue();
})->with([
    'exact digits' => ['9876543210'],
    'leading zero' => ['09876543210'],
    'with +91 prefix' => ['+919876543210'],
    'with +91 and spaces/hyphen' => ['+91 98765-43210'],
    'formatted with spaces' => ['98765 43210'],
]);
