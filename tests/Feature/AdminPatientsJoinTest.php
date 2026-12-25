<?php

use App\Models\Patient;
use App\Models\User;

test('authenticated staff can link patient A as dependent under parent B and inherit parent phone and address', function () {
    $user = User::factory()->create();
    $parent = Patient::factory()->create([
        'name' => 'Parent Patient',
        'phone' => '9876500001',
        'country_code' => 'IN',
        'country_calling_code' => '91',
        'city' => 'Mumbai',
        'address' => '10 Marine Drive',
    ]);
    $child = Patient::factory()->create([
        'name' => 'Child Patient',
        'phone' => '9123456789',
        'city' => 'Pune',
        'address' => '22 FC Road',
    ]);

    $this->actingAs($user)
        ->post(route('admin.patients.join', $parent), [
            'dependent_id' => $child->id,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $freshChild = $child->fresh('parent');

    expect($freshChild->parent_id)->toBe($parent->id)
        ->and($freshChild->parent->id)->toBe($parent->id)
        ->and($freshChild->phone)->toBeNull()
        ->and($freshChild->effectivePhone())->toBe('+91 9876500001')
        ->and($freshChild->city)->toBe('Mumbai')
        ->and($freshChild->address)->toBe('10 Marine Drive');
});

test('authenticated staff can unlink dependent patient from their parent with their own phone number and address', function () {
    $user = User::factory()->create();
    $parent = Patient::factory()->create([
        'name' => 'Parent Patient',
        'phone' => '9876500001',
        'city' => 'Mumbai',
        'address' => '10 Marine Drive',
    ]);
    $child = Patient::factory()->create([
        'name' => 'Child Patient',
        'parent_id' => $parent->id,
        'phone' => null,
        'city' => 'Mumbai',
        'address' => '10 Marine Drive',
    ]);

    expect($child->parent_id)->toBe($parent->id);

    $this->actingAs($user)
        ->post(route('admin.patients.unlink', $child), [
            'phone' => '9876543210',
            'country_code' => 'IN',
            'country_calling_code' => '91',
            'city' => 'Thane',
            'address' => '45 Station Road',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $freshChild = $child->fresh();

    expect($freshChild->parent_id)->toBeNull()
        ->and($freshChild->phone)->toBe('9876543210')
        ->and($freshChild->country_code)->toBe('IN')
        ->and($freshChild->country_calling_code)->toBe('91')
        ->and($freshChild->city)->toBe('Thane')
        ->and($freshChild->address)->toBe('45 Station Road');
});

test('unlinking a dependent requires a valid own phone number and address', function () {
    $user = User::factory()->create();
    $parent = Patient::factory()->create(['name' => 'Parent Patient']);
    $child = Patient::factory()->create([
        'name' => 'Child Patient',
        'parent_id' => $parent->id,
        'phone' => null,
    ]);

    $this->actingAs($user)
        ->post(route('admin.patients.unlink', $child), [])
        ->assertRedirect()
        ->assertSessionHasErrors(['phone', 'city', 'address']);

    expect($child->fresh()->parent_id)->toBe($parent->id);

    $this->actingAs($user)
        ->post(route('admin.patients.unlink', $child), [
            'phone' => '123',
            'city' => 'Thane',
            'address' => '45 Station Road',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors(['phone']);

    expect($child->fresh()->parent_id)->toBe($parent->id);
});

test('unlinking a dependent rejects using the same phone number as the parent', function () {
    $user = User::factory()->create();
    $parent = Patient::factory()->create([
        'name' => 'Parent Patient',
        'phone' => '9876543210',
        'country_calling_code' => '91',
    ]);
    $child = Patient::factory()->create([
        'name' => 'Child Patient',
        'parent_id' => $parent->id,
        'phone' => null,
    ]);

    // Exact same number
    $this->actingAs($user)
        ->post(route('admin.patients.unlink', $child), [
            'phone' => '9876543210',
            'city' => 'Thane',
            'address' => '45 Station Road',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors(['phone']);

    expect($child->fresh()->parent_id)->toBe($parent->id);

    // Same number with formatting / country code
    $this->actingAs($user)
        ->post(route('admin.patients.unlink', $child), [
            'phone' => '+91 98765-43210',
            'country_calling_code' => '91',
            'city' => 'Thane',
            'address' => '45 Station Road',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors(['phone']);

    expect($child->fresh()->parent_id)->toBe($parent->id);
});

test('validation prevents self-linking (joining patient to themselves)', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Self Patient']);

    $this->actingAs($user)
        ->post(route('admin.patients.join', $patient), [
            'dependent_id' => $patient->id,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors(['dependent_id']);

    expect($patient->fresh()->parent_id)->toBeNull();
});

test('validation prevents circular dependency', function () {
    $user = User::factory()->create();

    // Create chain: A (grandparent) -> B (parent) -> C (child)
    $grandparent = Patient::factory()->create(['name' => 'Grandparent']);
    $parent = Patient::factory()->create(['name' => 'Parent', 'parent_id' => $grandparent->id]);
    $child = Patient::factory()->create(['name' => 'Child', 'parent_id' => $parent->id]);

    // Try to make Grandparent A a dependent of Parent B. Since B's parent is A, B is already dependent of A.
    // If A is added as dependent under B, it would create a circular loop (A's parent is B, B's parent is A).
    $this->actingAs($user)
        ->post(route('admin.patients.join', $parent), [
            'dependent_id' => $grandparent->id,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors(['dependent_id']);
});

test('staff can directly re-link a sub-dependent to another primary account holder without unlinking first', function () {
    $user = User::factory()->create();
    $parent1 = Patient::factory()->create([
        'name' => 'Parent 1',
        'phone' => '9876511111',
        'city' => 'Pune',
        'address' => '10 FC Road',
    ]);
    $parent2 = Patient::factory()->create([
        'name' => 'Parent 2',
        'phone' => '9876522222',
        'country_code' => 'IN',
        'country_calling_code' => '91',
        'city' => 'Mumbai',
        'address' => '22 Marine Drive',
    ]);
    $child = Patient::factory()->create([
        'name' => 'Sub Dependent',
        'parent_id' => $parent1->id,
        'phone' => null,
        'city' => 'Pune',
        'address' => '10 FC Road',
    ]);

    $this->actingAs($user)
        ->post(route('admin.patients.join', $parent2), [
            'dependent_id' => $child->id,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('toast.type', 'success');

    $freshChild = $child->fresh('parent');

    expect($freshChild->parent_id)->toBe($parent2->id)
        ->and($freshChild->phone)->toBeNull()
        ->and($freshChild->effectivePhone())->toBe('+91 9876522222')
        ->and($freshChild->city)->toBe('Mumbai')
        ->and($freshChild->address)->toBe('22 Marine Drive');

    // Re-linking to the exact same account holder is cleanly rejected
    $this->actingAs($user)
        ->post(route('admin.patients.join', $parent2), [
            'dependent_id' => $child->id,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors(['dependent_id']);
});

test('validation prevents linking a patient who has their own dependents', function () {
    $user = User::factory()->create();
    $parent = Patient::factory()->create(['name' => 'Target Parent']);
    $newDependent = Patient::factory()->create(['name' => 'New Dependent']);
    $childOfNewDependent = Patient::factory()->create([
        'name' => 'Child of New Dependent',
        'parent_id' => $newDependent->id,
    ]);

    // Try to make newDependent (who is already a parent of childOfNewDependent) a dependent of target parent
    $this->actingAs($user)
        ->post(route('admin.patients.join', $parent), [
            'dependent_id' => $newDependent->id,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors(['dependent_id']);

    expect($newDependent->fresh()->parent_id)->toBeNull();
});

test('validation prevents adding dependents to a parent that is itself a dependent', function () {
    $user = User::factory()->create();
    $grandparent = Patient::factory()->create(['name' => 'Grandparent']);
    $parent = Patient::factory()->create(['name' => 'Parent', 'parent_id' => $grandparent->id]);
    $newDependent = Patient::factory()->create(['name' => 'New Dependent']);

    // Try to make newDependent a dependent under parent (who is already a dependent under grandparent)
    $this->actingAs($user)
        ->post(route('admin.patients.join', $parent), [
            'dependent_id' => $newDependent->id,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors(['dependent_id']);

    expect($newDependent->fresh()->parent_id)->toBeNull();
});

test('admin can edit a dependent without triggering duplicate phone error from parent phone', function () {
    $user = User::factory()->create();
    $parent = Patient::factory()->create([
        'name' => 'Parent Holder',
        'phone' => '9876500111',
        'country_calling_code' => '91',
    ]);
    $dependent = Patient::factory()->create([
        'name' => 'Dependent Old',
        'parent_id' => $parent->id,
        'phone' => null,
        'country_calling_code' => '91',
    ]);

    $this->actingAs($user)
        ->patch(route('admin.patients.update', $dependent), [
            'name' => 'Dependent Updated',
            'phone' => '9876500111',
            'country_calling_code' => '91',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $fresh = $dependent->fresh();
    expect($fresh->name)->toBe('Dependent Updated')
        ->and($fresh->phone)->toBeNull();
});

test('admin can edit an existing patient with a legacy shared phone when phone is unchanged, but cannot change it to another patients phone', function () {
    $user = User::factory()->create();
    $legacyA = Patient::factory()->create([
        'name' => 'Legacy A',
        'phone' => '9876500222',
        'country_calling_code' => '91',
    ]);
    $legacyB = Patient::factory()->create([
        'name' => 'Legacy B',
        'phone' => '9876500222',
        'country_calling_code' => '91',
    ]);
    $other = Patient::factory()->create([
        'name' => 'Other Patient',
        'phone' => '9876500333',
        'country_calling_code' => '91',
    ]);

    // Keeping the same legacy phone while updating name succeeds
    $this->actingAs($user)
        ->patch(route('admin.patients.update', $legacyA), [
            'name' => 'Legacy A Updated',
            'phone' => '9876500222',
            'country_calling_code' => '91',
            'city' => 'Toronto',
            'address' => '100 Main St',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($legacyA->fresh()->name)->toBe('Legacy A Updated');

    // Changing to another patient's phone is still rejected
    $this->actingAs($user)
        ->patch(route('admin.patients.update', $legacyA), [
            'name' => 'Legacy A Updated',
            'phone' => '9876500333',
            'country_calling_code' => '91',
            'city' => 'Toronto',
            'address' => '100 Main St',
        ])
        ->assertSessionHasErrors('phone');
});

test('unlinking a standalone primary patient account is rejected without mutating the record', function () {
    $user = User::factory()->create();
    $primary = Patient::factory()->create([
        'name' => 'Primary Holder',
        'parent_id' => null,
        'phone' => '9876500444',
        'city' => 'Mumbai',
        'address' => '12 Marine Drive',
    ]);

    $this->actingAs($user)
        ->post(route('admin.patients.unlink', $primary), [
            'phone' => '9876500555',
            'city' => 'Delhi',
            'address' => '99 Connaught Place',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('patient');

    $fresh = $primary->fresh();
    expect($fresh->parent_id)->toBeNull()
        ->and($fresh->phone)->toBe('9876500444')
        ->and($fresh->city)->toBe('Mumbai')
        ->and($fresh->address)->toBe('12 Marine Drive');
});

test('joining rejects string self dependent_id cast cleanly', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Self Cast Patient']);

    $this->actingAs($user)
        ->post(route('admin.patients.join', $patient), [
            'dependent_id' => (string) $patient->id,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('dependent_id');

    expect($patient->fresh()->parent_id)->toBeNull();
});
