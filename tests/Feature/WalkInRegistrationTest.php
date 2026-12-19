<?php

use App\Events\LiveDisplayPinUpdated;
use App\Models\BookingSetting;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function makeBookingSettingsAdmin(): User
{
    $manageStaff = Permission::findOrCreate('manage staff', 'web');
    $adminRole = Role::findOrCreate('admin', 'web');

    $admin = User::factory()->create();
    $admin->assignRole($adminRole);
    $admin->givePermissionTo($manageStaff);

    return $admin;
}

function seedTodayDeletePin(string $deletePin = '4829'): BookingSetting
{
    return BookingSetting::query()->create([
        'morning_slot_capacity' => 40,
        'evening_slot_capacity' => 20,
        'booking_enabled' => true,
        'booking_open_days' => 2,
        'completed_appointment_delete_pin' => $deletePin,
        'completed_appointment_delete_pin_date' => BookingSetting::clinicToday()->toDateString(),
    ]);
}

test('walk-in QR PIN is strictly derived as completed appointment delete PIN plus one modulo 10000', function (string $deletePin, string $expectedWalkInPin) {
    seedTodayDeletePin($deletePin);

    expect(BookingSetting::deriveWalkInPinFromDeletePin($deletePin))->toBe($expectedWalkInPin)
        ->and(BookingSetting::currentWalkInPin())->toBe($expectedWalkInPin)
        ->and(BookingSetting::verifyWalkInPin($expectedWalkInPin))->toBeTrue()
        ->and(BookingSetting::verifyWalkInPin($deletePin))->toBeFalse()
        ->and(BookingSetting::verifyDeletePin($expectedWalkInPin))->toBeFalse();
})->with([
    'standard increment' => ['4829', '4830'],
    'leading zero preserved' => ['0009', '0010'],
    '9999 wraps cleanly to 0000' => ['9999', '0000'],
]);

test('regenerating delete PIN in booking settings broadcasts LiveDisplayPinUpdated on private admin display channel', function () {
    $admin = makeBookingSettingsAdmin();
    seedTodayDeletePin('4829');

    $this->actingAs($admin)
        ->get(route('admin.booking-settings'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/BookingSettings')
            ->where('completedDeletePin.pin', '4829')
            ->where('completedDeletePin.walkInPin', '4830')
        );

    Event::fake([LiveDisplayPinUpdated::class]);

    $this->actingAs($admin)
        ->post(route('admin.booking-settings.delete-pin.regenerate'))
        ->assertRedirect();

    $updated = BookingSetting::query()->latest('id')->firstOrFail();
    $expectedWalkInPin = BookingSetting::deriveWalkInPinFromDeletePin($updated->completed_appointment_delete_pin);

    Event::assertDispatched(LiveDisplayPinUpdated::class, function (LiveDisplayPinUpdated $event) use ($expectedWalkInPin, $updated): bool {
        $channels = $event->broadcastOn();

        return $event->walkInPin === $expectedWalkInPin
            && $event->walkInPin !== $updated->completed_appointment_delete_pin
            && count($channels) === 1
            && $channels[0]->name === 'private-admin.live-display';
    });
});

test('midnight PIN rotation command broadcasts the updated derived walk-in PIN', function () {
    seedTodayDeletePin('5100');

    Event::fake([LiveDisplayPinUpdated::class]);

    $this->artisan('appointments:rotate-delete-pin')->assertSuccessful();

    $updated = BookingSetting::query()->latest('id')->firstOrFail();
    $expectedWalkInPin = BookingSetting::deriveWalkInPinFromDeletePin($updated->completed_appointment_delete_pin);

    Event::assertDispatched(LiveDisplayPinUpdated::class, fn (LiveDisplayPinUpdated $event): bool => $event->walkInPin === $expectedWalkInPin);
});

test('public patient live status never exposes the walk-in PIN or delete PIN', function () {
    seedTodayDeletePin('6421');
    $patient = Patient::factory()->create();

    $response = $this->actingAs($patient, 'patient')
        ->get(route('patient.live-status'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/LiveStatus')
            ->missing('walkInPin')
            ->missing('completedDeletePin')
        );

    expect($response->getContent())
        ->not->toContain('6421')
        ->not->toContain('6422');
});

test('walk-in registration page renders for guests and recognizes already signed-in patients', function () {
    seedTodayDeletePin('2210');

    $this->get(route('patient.walk-in'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/auth/WalkIn')
            ->where('isPinVerified', false)
            ->where('alreadySignedIn', false)
        );

    $patient = Patient::factory()->create(['name' => 'Aarti Deshmukh']);

    $this->actingAs($patient, 'patient')
        ->get(route('patient.walk-in'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/auth/WalkIn')
            ->where('alreadySignedIn', true)
            ->where('signedInName', 'Aarti Deshmukh')
        );
});

test('walk-in PIN verification rejects wrong PIN and delete PIN, unlocks with derived PIN, and invalidates after admin rotation', function () {
    $admin = makeBookingSettingsAdmin();
    seedTodayDeletePin('4829');

    // Wrong PIN rejected
    $this->postJson(route('patient.walk-in.verify-pin'), ['pin' => '1111'])
        ->assertUnprocessable()
        ->assertJsonPath('verified', false);

    // Delete PIN itself must NOT unlock walk-in
    $this->postJson(route('patient.walk-in.verify-pin'), ['pin' => '4829'])
        ->assertUnprocessable()
        ->assertJsonPath('verified', false);

    // Phone check before PIN verification is rejected
    $this->postJson(route('patient.walk-in.check-phone'), ['phone' => '9876543210'])
        ->assertForbidden()
        ->assertJsonPath('pinExpired', true);

    // Derived PIN (+1 = 4830) succeeds
    $this->postJson(route('patient.walk-in.verify-pin'), ['pin' => '4830'])
        ->assertOk()
        ->assertJsonPath('verified', true);

    // Phone check now allowed
    $this->postJson(route('patient.walk-in.check-phone'), ['phone' => '9876543210'])
        ->assertOk()
        ->assertJsonPath('exists', false);

    // Admin rotates PIN -> existing walk-in browser session is immediately invalidated
    Event::fake([LiveDisplayPinUpdated::class]);
    $this->actingAs($admin)
        ->post(route('admin.booking-settings.delete-pin.regenerate'))
        ->assertRedirect();

    $this->postJson(route('patient.walk-in.check-phone'), ['phone' => '9876543210'])
        ->assertForbidden()
        ->assertJsonPath('pinExpired', true);
});

test('phone check detects existing patients without leaking PHI and login supports prefilled phone', function () {
    seedTodayDeletePin('3310');

    Patient::factory()->create([
        'name' => 'Secret Registered Patient',
        'email' => 'secret@example.com',
        'phone' => '9876543210',
        'country_calling_code' => '91',
    ]);

    $this->postJson(route('patient.walk-in.verify-pin'), ['pin' => '3311'])->assertOk();

    $existingResponse = $this->postJson(route('patient.walk-in.check-phone'), [
        'phone' => '+91 9876543210',
    ])->assertOk()
        ->assertJsonPath('exists', true)
        ->assertJsonPath('phoneForLogin', '9876543210');

    expect($existingResponse->getContent())
        ->not->toContain('Secret Registered Patient')
        ->not->toContain('secret@example.com');

    $this->get(route('patient.login', ['phone' => '9876543210']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/auth/Login')
            ->where('prefillIdentifier', '9876543210')
        );
});

test('name check catches all 2-part matches in either order without false substring matches or PHI leaks', function (
    string $firstName,
    string $middleName,
    string $lastName,
    bool $expectedDuplicate,
) {
    seedTodayDeletePin('7700');

    Patient::factory()->create([
        'name' => 'Ramesh Kumar Sharma',
        'phone' => '9123456780',
    ]);

    $this->postJson(route('patient.walk-in.verify-pin'), ['pin' => '7701'])->assertOk();

    $response = $this->postJson(route('patient.walk-in.check-name'), [
        'first_name' => $firstName,
        'middle_name' => $middleName,
        'last_name' => $lastName,
    ])->assertOk()
        ->assertJsonPath('duplicate', $expectedDuplicate);

    expect($response->getContent())
        ->not->toContain('Ramesh Kumar Sharma')
        ->not->toContain('9123456780');
})->with([
    'first + middle match' => ['Ramesh', 'Kumar', 'Verma', true],
    'middle + first vice versa match' => ['Kumar', 'Ramesh', 'Verma', true],
    'middle + last match' => ['Suresh', 'Kumar', 'Sharma', true],
    'last + middle vice versa match' => ['Suresh', 'Sharma', 'Kumar', true],
    'first + last match' => ['Ramesh', 'Prakash', 'Sharma', true],
    'last + first vice versa match' => ['Sharma', 'Prakash', 'Ramesh', true],
    'case insensitive match' => ['ramesh', 'KUMAR', 'Patil', true],
    'partial substring does not falsely match' => ['Ram', 'Kum', 'Patel', false],
    'single token match only is allowed' => ['Ramesh', 'Prakash', 'Patel', false],
    'completely unrelated name is allowed' => ['Ananya', 'Rajesh', 'Deshmukh', false],
]);

test('complete walk-in registration creates patient, signs in, redirects to appointment booking, and blocks bypass attempts', function () {
    seedTodayDeletePin('1900');

    $existing = Patient::factory()->create([
        'name' => 'Mohan Lal Joshi',
        'phone' => '9811122233',
        'country_calling_code' => '91',
    ]);

    $validPayload = [
        'first_name' => 'Neha',
        'middle_name' => 'Suresh',
        'last_name' => 'Kulkarni',
        'phone' => '9822334455',
        'country_code' => 'IN',
        'country_calling_code' => '91',
        'gender' => 'female',
        'marital_status' => 'unmarried',
        'date_of_birth' => '1996-05-14',
        'city' => 'Vasai West',
        'address' => 'B-202 Green Park, Bhabola',
        'email' => 'neha.kulkarni@example.com',
        'password' => 'SecurePass#2026',
        'password_confirmation' => 'SecurePass#2026',
    ];

    // Direct bypass without verified PIN session is blocked
    $this->post(route('patient.walk-in.register'), $validPayload)
        ->assertSessionHasErrors('pin');

    // Unlock with derived PIN (+1 = 1901)
    $this->postJson(route('patient.walk-in.verify-pin'), ['pin' => '1901'])->assertOk();

    // Duplicate phone bypass is blocked server-side
    $this->post(route('patient.walk-in.register'), [
        ...$validPayload,
        'phone' => $existing->phone,
    ])->assertSessionHasErrors('phone');

    // Pairwise duplicate name bypass is blocked server-side
    $this->post(route('patient.walk-in.register'), [
        ...$validPayload,
        'first_name' => 'Lal',
        'middle_name' => 'Mohan',
        'last_name' => 'Patil',
    ])->assertSessionHasErrors('first_name');

    // Valid new patient succeeds
    $this->post(route('patient.walk-in.register'), $validPayload)
        ->assertRedirect(route('patient.appointments.create'))
        ->assertSessionHasNoErrors();

    $created = Patient::query()->where('email', 'neha.kulkarni@example.com')->first();

    expect($created)->not->toBeNull()
        ->and($created->name)->toBe('Neha Suresh Kulkarni')
        ->and($created->phone)->toBe('9822334455')
        ->and($created->normalized_phone)->toBe('9822334455')
        ->and($created->gender)->toBe('female')
        ->and($created->marital_status)->toBe('unmarried');

    $this->assertAuthenticatedAs($created, 'patient');
});

test('walk-in name validation blocks fake, numeric, single-letter, and gibberish names', function (
    string $firstName,
    string $middleName,
    string $lastName,
) {
    seedTodayDeletePin('4100');
    $this->postJson(route('patient.walk-in.verify-pin'), ['pin' => '4101'])->assertOk();

    $this->postJson(route('patient.walk-in.check-name'), [
        'first_name' => $firstName,
        'middle_name' => $middleName,
        'last_name' => $lastName,
    ])->assertUnprocessable();
})->with([
    'test keyword' => ['Test', 'Kumar', 'Sharma'],
    'numeric digits' => ['Rahul1', 'Kumar', 'Sharma'],
    'pure numbers 1 and 2' => ['1', '2', 'Sharma'],
    'single letter f' => ['f', 'Kumar', 'Sharma'],
    'single letter middle f' => ['Rahul', 'f', 'Sharma'],
    'repeated letters aaa' => ['aaaa', 'Kumar', 'Sharma'],
    'consonant gibberish fghj' => ['fghj', 'Kumar', 'Sharma'],
    'keyboard mash qwerty' => ['Qwerty', 'Kumar', 'Sharma'],
    'placeholder abc' => ['Abc', 'Def', 'Ghi'],
    'all three identical' => ['Rahul', 'Rahul', 'Rahul'],
    'split test across fields' => ['Te', 'St', 'Er'],
    'title prefix mr' => ['Mr', 'Kumar', 'Sharma'],
]);

test('walk-in name validation allows legitimate short and apostrophe regional names and catches apostrophe duplicates', function (
    string $firstName,
    string $middleName,
    string $lastName,
) {
    seedTodayDeletePin('4200');

    Patient::factory()->create([
        'name' => 'Sneha Suhas Dcunha',
        'phone' => '9000011111',
    ]);

    $this->postJson(route('patient.walk-in.verify-pin'), ['pin' => '4201'])->assertOk();

    $this->postJson(route('patient.walk-in.check-name'), [
        'first_name' => $firstName,
        'middle_name' => $middleName,
        'last_name' => $lastName,
    ])->assertOk()
        ->assertJsonPath('duplicate', false);
})->with([
    'short Indian names Om Dev Roy' => ['Om', 'Dev', 'Roy'],
    'regional apostrophe surname' => ['Maria', 'Joseph', "D'Souza"],
    'Marathi repeated syllable Nana' => ['Nana', 'Suresh', 'Patil'],
]);

test('apostrophe surname matches non-apostrophe DB record in both directions during pairwise duplicate check', function () {
    seedTodayDeletePin('4300');

    Patient::factory()->create([
        'name' => 'Sneha Suhas Dcunha',
        'phone' => '9000022222',
    ]);

    Patient::factory()->create([
        'name' => "Peter Paul D'Mello",
        'phone' => '9000033333',
    ]);

    $this->postJson(route('patient.walk-in.verify-pin'), ['pin' => '4301'])->assertOk();

    $this->postJson(route('patient.walk-in.check-name'), [
        'first_name' => 'Sneha',
        'middle_name' => 'Prakash',
        'last_name' => "D'Cunha",
    ])->assertOk()
        ->assertJsonPath('duplicate', true);

    $this->postJson(route('patient.walk-in.check-name'), [
        'first_name' => 'Peter',
        'middle_name' => 'John',
        'last_name' => 'Dmello',
    ])->assertOk()
        ->assertJsonPath('duplicate', true);
});
