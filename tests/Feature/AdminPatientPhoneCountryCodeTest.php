<?php

use App\Models\Patient;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('admin can create and update patients with country code and calling code', function () {
    $admin = User::factory()->create();

    $createResponse = $this->actingAs($admin)
        ->postJson(route('admin.patients.store'), [
            'name' => 'Rohan Mehta',
            'phone' => '4165550199',
            'country_code' => 'CA',
            'country_calling_code' => '1',
            'city' => 'Toronto',
            'address' => '100 King St W',
        ]);

    $createResponse->assertOk()
        ->assertJsonPath('patient.phone', '+1 4165550199');

    $patient = Patient::query()->where('name', 'Rohan Mehta')->firstOrFail();

    expect($patient->country_code)->toBe('CA')
        ->and($patient->country_calling_code)->toBe('1')
        ->and($patient->phone)->toBe('4165550199');

    $this->actingAs($admin)
        ->get(route('admin.patients'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('patients.data.0.phone', '+1 4165550199')
            ->where('patients.data.0.countryCode', 'CA')
            ->where('patients.data.0.countryCallingCode', '1'));

    $this->actingAs($admin)
        ->patch(route('admin.patients.update', $patient), [
            'name' => 'Rohan Mehta',
            'phone' => '7911123456',
            'country_code' => 'GB',
            'country_calling_code' => '44',
            'city' => 'London',
            'address' => '221B Baker St',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $patient->refresh();

    expect($patient->country_code)->toBe('GB')
        ->and($patient->country_calling_code)->toBe('44')
        ->and($patient->effectivePhone())->toBe('+44 7911123456');
});

test('admin can unlink a dependent with a custom country code', function () {
    $admin = User::factory()->create();
    $parent = Patient::factory()->create([
        'name' => 'Parent Account',
        'phone' => '9876543210',
        'country_code' => 'IN',
        'country_calling_code' => '91',
    ]);
    $dependent = Patient::factory()->create([
        'name' => 'Dependent Account',
        'parent_id' => $parent->id,
        'phone' => null,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.patients.unlink', $dependent), [
            'phone' => '501234567',
            'country_code' => 'AE',
            'country_calling_code' => '971',
            'city' => 'Dubai',
            'address' => 'Marina Walk',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $dependent->refresh();

    expect($dependent->parent_id)->toBeNull()
        ->and($dependent->country_code)->toBe('AE')
        ->and($dependent->country_calling_code)->toBe('971')
        ->and($dependent->effectivePhone())->toBe('+971 501234567');
});
