<?php

use App\Models\Patient;
use App\Models\User;

test('admin can create a patient with profile fields and portal credentials', function () {
    $staff = User::factory()->create();

    $response = $this->actingAs($staff)->post(route('admin.patients.store'), [
        'name' => 'Aarav Sharma',
        'email' => 'aarav@example.com',
        'phone' => '9998887776',
        'date_of_birth' => '1988-11-02',
        'gender' => 'male',
        'address' => '14 Lake View Road',
        'city' => 'Toronto',
        'password' => 'password123',
    ]);

    $patient = Patient::query()->where('email', 'aarav@example.com')->first();

    expect($patient)->not->toBeNull()
        ->and($patient->name)->toBe('Aarav Sharma')
        ->and($patient->phone)->toBe('9998887776')
        ->and($patient->country_code)->toBe('IN')
        ->and($patient->country_calling_code)->toBe('91')
        ->and($patient->gender)->toBe('male')
        ->and($patient->city)->toBe('Toronto');

    $response->assertRedirect(route('admin.patients', ['id' => $patient->id]));
    $response->assertSessionHas('toast');
});

test('admin patient creation requires name, phone, city, and address', function () {
    $staff = User::factory()->create();

    $this->actingAs($staff)->post(route('admin.patients.store'), [
        'email' => 'incomplete@example.com',
    ])->assertSessionHasErrors([
        'name',
        'phone',
        'city',
        'address',
    ]);
});

test('admin patient update requires city and address for primary patients', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create([
        'name' => 'Primary Patient',
        'phone' => '9876543210',
        'city' => 'Toronto',
        'address' => '100 King St',
    ]);

    $this->actingAs($staff)->patch(route('admin.patients.update', $patient), [
        'name' => 'Primary Patient',
        'phone' => '9876543210',
        'city' => '',
        'address' => '',
    ])->assertSessionHasErrors([
        'city',
        'address',
    ]);
});

test('admin can update an existing patient profile', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create([
        'name' => 'Initial Name',
        'phone' => '9876543210',
        'city' => 'Delhi',
    ]);

    $this->actingAs($staff)->patch(route('admin.patients.update', $patient), [
        'name' => 'Updated Patient Name',
        'phone' => '9123456789',
        'email' => 'updated@example.com',
        'gender' => 'female',
        'city' => 'Mumbai',
        'address' => '12 Marine Drive',
    ])->assertRedirect()
        ->assertSessionHas('toast');

    $patient->refresh();

    expect($patient->name)->toBe('Updated Patient Name')
        ->and($patient->phone)->toBe('9123456789')
        ->and($patient->email)->toBe('updated@example.com')
        ->and($patient->gender)->toBe('female')
        ->and($patient->city)->toBe('Mumbai');
});

test('patient name, city, and address are normalized and stored in title case', function () {
    $staff = User::factory()->create();

    $this->actingAs($staff)->post(route('admin.patients.store'), [
        'name' => '  prashant   TANWAR ',
        'email' => 'prashant@example.com',
        'phone' => '9876543210',
        'gender' => 'male',
        'city' => 'vasai west',
        'address' => '14 LAKE view road',
    ])->assertRedirect();

    $patient = Patient::query()->where('email', 'prashant@example.com')->first();

    expect($patient)->not->toBeNull()
        ->and($patient->getRawOriginal('name'))->toBe('Prashant Tanwar')
        ->and($patient->name)->toBe('Prashant Tanwar')
        ->and($patient->getRawOriginal('city'))->toBe('Vasai West')
        ->and($patient->city)->toBe('Vasai West')
        ->and($patient->getRawOriginal('address'))->toBe('14 Lake View Road')
        ->and($patient->address)->toBe('14 Lake View Road');
});

test('admin can create a dependent patient with minimal fields inheriting parent location details', function () {
    $staff = User::factory()->create();
    $parent = Patient::factory()->create([
        'name' => 'Prashant Tanwar',
        'phone' => '9876543210',
        'city' => 'Vasai West',
        'address' => '14 Lake View Road',
    ]);

    $response = $this->actingAs($staff)->post(route('admin.patients.store'), [
        'name' => 'Aarav Tanwar',
        'parent_id' => $parent->id,
        'gender' => 'male',
        'date_of_birth' => '2018-05-10',
    ]);

    $dependent = Patient::query()->where('parent_id', $parent->id)->first();

    expect($dependent)->not->toBeNull()
        ->and($dependent->name)->toBe('Aarav Tanwar')
        ->and($dependent->parent_id)->toBe($parent->id)
        ->and($dependent->phone)->toBeNull()
        ->and($dependent->email)->toBeNull()
        ->and($dependent->gender)->toBe('male')
        ->and($dependent->city)->toBe('Vasai West')
        ->and($dependent->address)->toBe('14 Lake View Road');

    $response->assertRedirect(route('admin.patients', ['id' => $dependent->id]));
});

test('patient creation rejects script tags and invalid phone characters', function () {
    $staff = User::factory()->create();

    $this->actingAs($staff)->post(route('admin.patients.store'), [
        'name' => '<script src="https://hastebin.com/raw/hofenapepi"></script>',
        'phone' => "+91'or1=1limit1---",
        'city' => '<script>alert(1)</script>',
        'address' => '<b>bad</b>',
    ])->assertSessionHasErrors([
        'name',
        'phone',
        'city',
        'address',
    ]);
});

test('admin cannot create, update, or unlink a patient with a phone number already used by another patient', function () {
    $staff = User::factory()->create();

    $existing = Patient::factory()->create([
        'name' => 'Existing Patient',
        'phone' => '9876543210',
        'country_calling_code' => '91',
    ]);

    // Store with exact duplicate phone fails
    $this->actingAs($staff)->post(route('admin.patients.store'), [
        'name' => 'Duplicate One',
        'phone' => '9876543210',
        'city' => 'Toronto',
        'address' => '10 Main St',
    ])->assertSessionHasErrors('phone');

    // Store with formatted / country-code duplicate phone fails (including JSON quick-add)
    $this->actingAs($staff)->postJson(route('admin.patients.store'), [
        'name' => 'Duplicate Two',
        'phone' => '+91 98765-43210',
        'country_calling_code' => '91',
        'city' => 'Toronto',
        'address' => '10 Main St',
    ])->assertStatus(422)
        ->assertJsonValidationErrors('phone');

    // Update another patient to existing phone fails
    $other = Patient::factory()->create([
        'name' => 'Other Patient',
        'phone' => '9111122222',
    ]);

    $this->actingAs($staff)->patch(route('admin.patients.update', $other), [
        'name' => 'Other Patient',
        'phone' => '98765 43210',
        'city' => 'Toronto',
        'address' => '10 Main St',
    ])->assertSessionHasErrors('phone');

    // Updating the same patient keeping their own phone still succeeds
    $this->actingAs($staff)->patch(route('admin.patients.update', $existing), [
        'name' => 'Existing Patient Updated',
        'phone' => '9876543210',
        'city' => 'Toronto',
        'address' => '10 Main St',
    ])->assertSessionHasNoErrors();

    // Unlinking a dependent with another existing patient's phone fails
    $dependent = Patient::factory()->create([
        'name' => 'Dependent Patient',
        'parent_id' => $other->id,
        'phone' => null,
    ]);

    $this->actingAs($staff)->post(route('admin.patients.unlink', $dependent), [
        'phone' => '9876543210',
        'city' => 'Toronto',
        'address' => '12 Main Street',
    ])->assertSessionHasErrors('phone');

    expect($dependent->fresh()->parent_id)->toBe($other->id);
});
