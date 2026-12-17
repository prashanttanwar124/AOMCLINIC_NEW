<?php

use App\Models\BookingSetting;
use App\Models\ClinicClosureHistory;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

test('unauthenticated guests are redirected to login from booking settings', function () {
    $response = $this->get(route('admin.booking-settings'));
    $response->assertRedirect(route('login'));

    $response2 = $this->patch(route('admin.booking-settings.update'), []);
    $response2->assertRedirect(route('login'));
});

test('unauthorized users without manage patients or manage staff permission cannot access booking settings', function () {
    $observer = User::factory()->withoutRoles()->create();
    $observer->givePermissionTo(Permission::findOrCreate('access admin panel', 'web'));

    $response = $this->actingAs($observer)->get(route('admin.booking-settings'));
    $response->assertForbidden();

    $response2 = $this->actingAs($observer)->patch(route('admin.booking-settings.update'), []);
    $response2->assertForbidden();
});

test('non-admin clinic staff can view and update booking settings without seeing or regenerating the admin delete PIN', function () {
    $staff = User::factory()->withRole('reception')->create();

    BookingSetting::query()->create([
        'morning_slot_capacity' => 40,
        'evening_slot_capacity' => 20,
        'booking_enabled' => true,
        'booking_open_days' => 2,
        'completed_appointment_delete_pin' => '7391',
        'completed_appointment_delete_pin_date' => BookingSetting::clinicToday()->toDateString(),
    ]);

    $this->actingAs($staff)
        ->get(route('admin.booking-settings'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/BookingSettings')
            ->where('settings.morning_slot_capacity', 40)
            ->where('completedDeletePin', null)
        );

    $this->actingAs($staff)
        ->patch(route('admin.booking-settings.update'), [
            'morning_slot_capacity' => 50,
            'evening_slot_capacity' => 25,
            'booking_enabled' => true,
            'booking_open_days' => 3,
            'closed_days' => [],
            'clinic_closures' => [],
            'notice_enabled' => false,
            'notice_text' => '',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(BookingSetting::current()->morning_slot_capacity)->toBe(50)
        ->and(BookingSetting::current()->completed_appointment_delete_pin)->toBe('7391');

    $this->actingAs($staff)
        ->post(route('admin.booking-settings.delete-pin.regenerate'))
        ->assertForbidden();
});

test('authorized users with manage staff permission can view booking settings', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    // Ensure at least one setting exists
    BookingSetting::query()->create([
        'morning_slot_capacity' => 45,
        'evening_slot_capacity' => 15,
        'booking_enabled' => true,
        'booking_open_days' => 5,
        'closed_days' => [0],
        'notice_text' => 'Weekly closed notice',
    ]);

    $response = $this->actingAs($user)->get(route('admin.booking-settings'));
    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/BookingSettings')
            ->where('settings.morning_slot_capacity', 45)
            ->where('settings.evening_slot_capacity', 15)
            ->where('settings.booking_enabled', true)
            ->where('settings.booking_open_days', 5)
            ->where('settings.closed_days', [0])
            ->where('settings.notice_text', 'Weekly closed notice')
        );
});

test('authorized users can update booking settings', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    BookingSetting::query()->create([
        'morning_slot_capacity' => 10,
        'evening_slot_capacity' => 10,
        'booking_enabled' => false,
        'booking_open_days' => 1,
    ]);

    $payload = [
        'morning_slot_capacity' => 25,
        'evening_slot_capacity' => 35,
        'booking_enabled' => true,
        'booking_open_days' => 7,
        'morning_opening_time' => '09:00',
        'morning_closing_time' => '13:00',
        'evening_opening_time' => '17:00',
        'evening_closing_time' => '21:00',
        'clinic_closures' => [
            ['date' => '2026-06-15', 'slot' => ['Morning', 'Evening']],
        ],
        'closed_days' => [0, 6],
        'notice_enabled' => true,
        'notice_text' => 'Dynamic Notice Text',
    ];

    $response = $this->actingAs($user)->patch(route('admin.booking-settings.update'), $payload);
    $response->assertRedirect();
    $response->assertSessionHasNoErrors();

    $settings = BookingSetting::current();
    expect($settings->morning_slot_capacity)->toBe(25)
        ->and($settings->evening_slot_capacity)->toBe(35)
        ->and($settings->booking_enabled)->toBeTrue()
        ->and($settings->booking_open_days)->toBe(7)
        ->and(substr($settings->morning_opening_time, 0, 5))->toBe('09:00')
        ->and(substr($settings->morning_closing_time, 0, 5))->toBe('13:00')
        ->and($settings->clinic_closures)->toBe([
            ['date' => '2026-06-15', 'slot' => ['Morning', 'Evening']],
        ])
        ->and($settings->closed_days)->toBe([0, 6])
        ->and($settings->notice_enabled)->toBeTrue()
        ->and($settings->notice_text)->toBe('Dynamic Notice Text');
});

test('booking settings validation prevents invalid parameters', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    $payload = [
        'morning_slot_capacity' => -5, // Invalid capacity
        'evening_slot_capacity' => 20,
        'booking_enabled' => 'not-a-boolean', // Invalid boolean
        'booking_open_days' => 0, // Invalid days
        'morning_opening_time' => '09:00',
        'morning_closing_time' => '13:00',
        'evening_opening_time' => '17:00',
        'evening_closing_time' => '21:00',
        'clinic_closures' => [
            ['date' => 'invalid-date', 'slot' => ['Afternoon']], // Invalid date format and slot type
        ],
        'closed_days' => ['invalid-day'], // Invalid closed days format
        'notice_enabled' => false,
    ];

    $response = $this->actingAs($user)->patch(route('admin.booking-settings.update'), $payload);
    $response->assertSessionHasErrors([
        'morning_slot_capacity',
        'booking_enabled',
        'booking_open_days',
        'clinic_closures.0.date',
        'clinic_closures.0.slot.0',
        'closed_days.0',
    ]);
});

test('booking settings normalizes empty opening/closing times to null', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    BookingSetting::query()->create([
        'morning_opening_time' => '09:00',
        'morning_closing_time' => '13:00',
        'evening_opening_time' => '17:00',
        'evening_closing_time' => '21:00',
    ]);

    $payload = [
        'morning_slot_capacity' => 25,
        'evening_slot_capacity' => 35,
        'booking_enabled' => true,
        'booking_open_days' => 7,
        'morning_opening_time' => '', // empty
        'morning_closing_time' => '   ', // empty string spaces
        'evening_opening_time' => null, // null
        'evening_closing_time' => '21:00', // filled
        'clinic_closures' => [],
        'notice_enabled' => true,
    ];

    $response = $this->actingAs($user)->patch(route('admin.booking-settings.update'), $payload);
    $response->assertRedirect();
    $response->assertSessionHasNoErrors();

    $settings = BookingSetting::current();
    expect($settings->morning_opening_time)->toBeNull()
        ->and($settings->morning_closing_time)->toBeNull()
        ->and($settings->evening_opening_time)->toBeNull()
        ->and(substr($settings->evening_closing_time, 0, 5))->toBe('21:00');
});

test('updating booking_open_days immediately controls patient booking date window', function () {
    $this->travelTo(Carbon::parse('2026-12-03 10:00:00', 'Asia/Kolkata'));

    $admin = User::factory()->create();
    $admin->givePermissionTo(Permission::findOrCreate('access admin panel', 'web'));
    $admin->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    $patient = Patient::factory()->create();

    BookingSetting::query()->create([
        'morning_slot_capacity' => 10,
        'evening_slot_capacity' => 10,
        'morning_opening_time' => '09:00:00',
        'morning_closing_time' => '14:00:00',
        'evening_opening_time' => '16:00:00',
        'evening_closing_time' => '21:00:00',
        'booking_enabled' => true,
        'booking_open_days' => 2,
    ]);

    $this->actingAs($admin)
        ->patch(route('admin.booking-settings.update'), [
            'morning_slot_capacity' => 10,
            'evening_slot_capacity' => 10,
            'booking_enabled' => true,
            'booking_open_days' => 5,
            'morning_opening_time' => '09:00',
            'morning_closing_time' => '14:00',
            'evening_opening_time' => '16:00',
            'evening_closing_time' => '21:00',
            'clinic_closures' => [],
            'closed_days' => [],
            'notice_enabled' => false,
            'notice_text' => null,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->actingAs($patient, 'patient')
        ->get(route('patient.appointments.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dateOptions', 5)
            ->where('dateOptions.0.value', '2026-12-03')
            ->where('dateOptions.4.value', '2026-12-07')
        );

    $this->actingAs($admin)
        ->patch(route('admin.booking-settings.update'), [
            'morning_slot_capacity' => 10,
            'evening_slot_capacity' => 10,
            'booking_enabled' => true,
            'booking_open_days' => 1,
            'morning_opening_time' => '09:00',
            'morning_closing_time' => '14:00',
            'evening_opening_time' => '16:00',
            'evening_closing_time' => '21:00',
            'clinic_closures' => [],
            'closed_days' => [],
            'notice_enabled' => false,
            'notice_text' => null,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->actingAs($patient, 'patient')
        ->get(route('patient.appointments.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dateOptions', 1)
            ->where('dateOptions.0.value', '2026-12-03')
        );
});

test('booking settings records and preserves clinic closure history for past, cancelled, and paused closures', function () {
    $this->travelTo(Carbon::parse('2026-12-10 10:00:00', 'Asia/Kolkata'));

    $admin = User::factory()->create(['name' => 'Dr. Admin']);
    $admin->givePermissionTo(Permission::findOrCreate('access admin panel', 'web'));
    $admin->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    BookingSetting::query()->create([
        'morning_slot_capacity' => 20,
        'evening_slot_capacity' => 20,
        'booking_enabled' => true,
        'booking_open_days' => 2,
    ]);

    $basePayload = [
        'morning_slot_capacity' => 20,
        'evening_slot_capacity' => 20,
        'booking_enabled' => true,
        'booking_open_days' => 2,
        'morning_opening_time' => '09:30',
        'morning_closing_time' => '13:30',
        'evening_opening_time' => '17:00',
        'evening_closing_time' => '20:30',
        'closed_days' => [],
        'notice_enabled' => false,
        'notice_text' => null,
    ];

    // 1. Add a past closure and an upcoming closure with reasons
    $this->actingAs($admin)
        ->patch(route('admin.booking-settings.update'), [
            ...$basePayload,
            'clinic_closures' => [
                ['date' => '2026-12-05', 'slot' => ['Morning', 'Evening'], 'reason' => 'Clinic maintenance'],
                ['date' => '2026-12-25', 'slot' => ['Morning'], 'reason' => 'Christmas morning off'],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(ClinicClosureHistory::query()->count())->toBe(2);

    // 2. Remove both from active list — past stays completed, upcoming is marked cancelled
    $this->actingAs($admin)
        ->patch(route('admin.booking-settings.update'), [
            ...$basePayload,
            'clinic_closures' => [],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $pastEntry = ClinicClosureHistory::query()->whereDate('closure_date', '2026-12-05')->first();
    $futureEntry = ClinicClosureHistory::query()->whereDate('closure_date', '2026-12-25')->first();

    expect($pastEntry)->not->toBeNull()
        ->and($pastEntry->status)->toBe(ClinicClosureHistory::STATUS_COMPLETED)
        ->and($pastEntry->reason)->toBe('Clinic maintenance')
        ->and($futureEntry)->not->toBeNull()
        ->and($futureEntry->status)->toBe(ClinicClosureHistory::STATUS_CANCELLED)
        ->and($futureEntry->cancelled_at)->not->toBeNull();

    // 3. Pause online booking globally -> logged in closure history
    $this->actingAs($admin)
        ->patch(route('admin.booking-settings.update'), [
            ...$basePayload,
            'booking_enabled' => false,
            'notice_enabled' => true,
            'notice_text' => 'Emergency doctor leave',
            'clinic_closures' => [],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $pauseEntry = ClinicClosureHistory::query()
        ->where('closure_type', ClinicClosureHistory::TYPE_BOOKING_PAUSED)
        ->first();

    expect($pauseEntry)->not->toBeNull()
        ->and($pauseEntry->status)->toBe(ClinicClosureHistory::STATUS_ACTIVE)
        ->and($pauseEntry->reason)->toBe('Emergency doctor leave');

    // 4. Booking settings index exposes all 3 closureHistory records
    $this->actingAs($admin)
        ->get(route('admin.booking-settings'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/BookingSettings')
            ->has('closureHistory', 3));

    // 5. Admin can remove an individual closure history record
    $this->actingAs($admin)
        ->delete(route('admin.booking-settings.closure-history.destroy', $futureEntry))
        ->assertRedirect();

    expect(ClinicClosureHistory::query()->find($futureEntry->id))->toBeNull()
        ->and(ClinicClosureHistory::query()->count())->toBe(2);
});

test('deleted closure history record is not resurrected on booking settings index reload and duplicate dates and cleared reasons are handled properly', function () {
    $this->travelTo(Carbon::parse('2026-12-10 10:00:00', 'Asia/Kolkata'));

    $admin = User::factory()->create();
    $admin->givePermissionTo(Permission::findOrCreate('access admin panel', 'web'));
    $admin->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    $basePayload = [
        'morning_slot_capacity' => 20,
        'evening_slot_capacity' => 20,
        'booking_enabled' => true,
        'booking_open_days' => 2,
        'morning_opening_time' => '09:30',
        'morning_closing_time' => '13:30',
        'evening_opening_time' => '17:00',
        'evening_closing_time' => '20:30',
        'closed_days' => [],
        'notice_enabled' => false,
        'notice_text' => null,
    ];

    // 1. Closing time <= opening time must be rejected
    $this->actingAs($admin)
        ->patch(route('admin.booking-settings.update'), [
            ...$basePayload,
            'morning_opening_time' => '13:00',
            'morning_closing_time' => '09:00',
            'evening_opening_time' => '20:00',
            'evening_closing_time' => '20:00',
            'clinic_closures' => [],
        ])
        ->assertSessionHasErrors(['morning_closing_time', 'evening_closing_time']);

    // 2. Duplicate closure dates are merged into one deduplicated entry
    $this->actingAs($admin)
        ->patch(route('admin.booking-settings.update'), [
            ...$basePayload,
            'clinic_closures' => [
                ['date' => '2026-12-20', 'slot' => ['Morning'], 'reason' => 'Staff training'],
                ['date' => '2026-12-20', 'slot' => ['Evening'], 'reason' => 'Staff training'],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $settings = BookingSetting::current();
    expect($settings->clinic_closures)->toBe([
        ['date' => '2026-12-20', 'slot' => ['Morning', 'Evening'], 'reason' => 'Staff training'],
    ]);

    $entry = ClinicClosureHistory::query()->whereDate('closure_date', '2026-12-20')->firstOrFail();
    expect($entry->slots)->toBe(['Morning', 'Evening'])
        ->and($entry->reason)->toBe('Staff training');

    // 3. Clearing a saved reason updates history reason to null
    $this->actingAs($admin)
        ->patch(route('admin.booking-settings.update'), [
            ...$basePayload,
            'clinic_closures' => [
                ['date' => '2026-12-20', 'slot' => ['Morning', 'Evening'], 'reason' => ''],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($entry->fresh()->reason)->toBeNull();

    // 4. Deleting a closure history record stays deleted even when date is still in clinic_closures and index is reloaded
    $this->actingAs($admin)
        ->delete(route('admin.booking-settings.closure-history.destroy', $entry))
        ->assertRedirect();

    expect(ClinicClosureHistory::query()->find($entry->id))->toBeNull();

    $this->actingAs($admin)
        ->get(route('admin.booking-settings'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/BookingSettings')
            ->has('closureHistory', 0)
        );

    expect(ClinicClosureHistory::query()->count())->toBe(0);
});

test('only admin role can view and regenerate the daily completed-appointment delete PIN in booking settings', function () {
    $manageStaff = Permission::findOrCreate('manage staff', 'web');
    $adminRole = Role::findOrCreate('admin', 'web');
    $doctorRole = Role::findOrCreate('doctor', 'web');

    $admin = User::factory()->create();
    $admin->assignRole($adminRole);
    $admin->givePermissionTo($manageStaff);

    $nonAdminManager = User::factory()->create();
    $nonAdminManager->assignRole($doctorRole);
    $nonAdminManager->givePermissionTo($manageStaff);

    BookingSetting::query()->create([
        'morning_slot_capacity' => 50,
        'evening_slot_capacity' => 20,
        'booking_enabled' => true,
        'booking_open_days' => 2,
        'completed_appointment_delete_pin' => '4829',
        'completed_appointment_delete_pin_date' => BookingSetting::clinicToday()->toDateString(),
    ]);

    // Non-admin with manage staff permission must NOT receive the PIN and cannot regenerate it
    $this->actingAs($nonAdminManager)
        ->get(route('admin.booking-settings'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/BookingSettings')
            ->where('completedDeletePin', null)
        );

    $this->actingAs($nonAdminManager)
        ->post(route('admin.booking-settings.delete-pin.regenerate'))
        ->assertForbidden();

    // Admin sees today's PIN and can regenerate it
    $this->actingAs($admin)
        ->get(route('admin.booking-settings'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/BookingSettings')
            ->where('completedDeletePin.pin', '4829')
            ->where('completedDeletePin.generatedDate', BookingSetting::clinicToday()->toDateString())
        );

    $this->actingAs($admin)
        ->post(route('admin.booking-settings.delete-pin.regenerate'))
        ->assertRedirect();

    $rotatedPin = BookingSetting::current()->completed_appointment_delete_pin;
    expect($rotatedPin)->toMatch('/^\d{4}$/')
        ->and($rotatedPin)->not->toBe('4829');

    // Saving normal booking settings preserves the active PIN
    $this->actingAs($admin)
        ->patch(route('admin.booking-settings.update'), [
            'morning_slot_capacity' => 55,
            'evening_slot_capacity' => 25,
            'booking_enabled' => true,
            'booking_open_days' => 2,
            'closed_days' => [],
            'clinic_closures' => [],
            'notice_enabled' => false,
            'notice_text' => '',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(BookingSetting::current()->completed_appointment_delete_pin)->toBe($rotatedPin);
});

test('midnight scheduler command rotates the 4-digit delete PIN daily in IST and stale pins auto-rotate on new day', function () {
    $this->travelTo(Carbon::parse('2026-12-18 00:00:00', 'Asia/Kolkata'));

    BookingSetting::query()->create([
        'morning_slot_capacity' => 60,
        'evening_slot_capacity' => 20,
        'booking_enabled' => true,
        'booking_open_days' => 2,
        'completed_appointment_delete_pin' => '1234',
        'completed_appointment_delete_pin_date' => '2026-12-17',
    ]);

    $this->artisan('appointments:rotate-delete-pin')
        ->expectsOutputToContain('Rotated completed-appointment delete PIN for 2026-12-18 (IST).')
        ->assertSuccessful();

    $fresh = BookingSetting::current();
    expect($fresh->completed_appointment_delete_pin)->toMatch('/^\d{4}$/')
        ->and($fresh->completed_appointment_delete_pin)->not->toBe('1234')
        ->and($fresh->completed_appointment_delete_pin_date?->toDateString())->toBe('2026-12-18');

    $dec18Pin = $fresh->completed_appointment_delete_pin;

    // On the next IST day, even before cron fires, ensureTodayDeletePin automatically rotates stale PIN
    $this->travelTo(Carbon::parse('2026-12-19 00:05:00', 'Asia/Kolkata'));

    $nextDay = BookingSetting::ensureTodayDeletePin();
    expect($nextDay->completed_appointment_delete_pin)->toMatch('/^\d{4}$/')
        ->and($nextDay->completed_appointment_delete_pin)->not->toBe($dec18Pin)
        ->and($nextDay->completed_appointment_delete_pin_date?->toDateString())->toBe('2026-12-19')
        ->and(BookingSetting::verifyDeletePin($dec18Pin))->toBeFalse()
        ->and(BookingSetting::verifyDeletePin($nextDay->completed_appointment_delete_pin))->toBeTrue();
});
