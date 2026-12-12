<?php

use App\Events\QueueUpdated;
use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

test('guest users are redirected to login from admin booking routes', function () {
    $this->get(route('admin.appointments.book'))->assertRedirect(route('login'));
    $this->post(route('admin.appointments.book.store'), [])->assertRedirect(route('login'));
});

test('authenticated staff can search patients dynamically', function () {
    $user = User::factory()->create();
    $patient1 = Patient::factory()->create(['name' => 'John Doe', 'email' => 'john@example.com']);
    $patient2 = Patient::factory()->create(['name' => 'Jane Smith', 'email' => 'jane@example.com']);

    $response = $this->actingAs($user)->get(route('admin.patients.search', ['query' => 'John']));

    $response->assertSuccessful();
    $response->assertJsonCount(1);
    $response->assertJsonFragment([
        'id' => $patient1->id,
        'name' => 'John Doe',
    ]);
});

test('authenticated staff can load admin booking form', function () {
    $user = User::factory()->create();

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'evening_slot_capacity' => 5,
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    $response = $this->actingAs($user)->get(route('admin.appointments.book'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/BookAppointment')
            ->has('appointmentTypes', 2)
            ->has('dateOptions', 3)
        );
});

test('admin booking creates appointment successfully', function () {
    Event::fake([
        QueueUpdated::class,
    ]);

    $user = User::factory()->create();
    $patient = Patient::factory()->create();

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'evening_slot_capacity' => 5,
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    $response = $this->actingAs($user)->post(route('admin.appointments.book.store'), [
        'patient_id' => $patient->id,
        'appointment_date' => today()->toDateString(),
        'appointment_session' => 'morning',
        'appointment_number' => 1,
        'appointment_type' => 'new',
        'reason_for_visit' => 'Staff booked appointment',
    ]);

    $response->assertRedirect(route('booking'));

    $appointment = Appointment::where('patient_id', $patient->id)->first();
    expect($appointment)->not->toBeNull()
        ->and($appointment->appointment_number)->toBe('1')
        ->and($appointment->slot)->toBe(Appointment::SLOT_MORNING)
        ->and($appointment->purpose_of_appointment)->toBe('Staff booked appointment');

    Event::assertDispatched(QueueUpdated::class);
});

test('admin booking works even when online patient booking is disabled globally', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create();

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'evening_slot_capacity' => 5,
        'booking_enabled' => false, // patient cannot book
        'booking_open_days' => 3,
    ]);

    $response = $this->actingAs($user)->post(route('admin.appointments.book.store'), [
        'patient_id' => $patient->id,
        'appointment_date' => today()->toDateString(),
        'appointment_session' => 'morning',
        'appointment_number' => 2,
        'appointment_type' => 'follow_up',
    ]);

    $response->assertRedirect(route('booking'));

    $appointment = Appointment::where('patient_id', $patient->id)->first();
    expect($appointment)->not->toBeNull()
        ->and($appointment->appointment_number)->toBe('2');
});

test('admin booking blocks double appointments for the same patient across sessions and dates until completed', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create();
    $today = BookingSetting::clinicToday()->toDateString();
    $tomorrow = BookingSetting::clinicToday()->addDay()->toDateString();

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'evening_slot_capacity' => 5,
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    // First active booking
    $first = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    // Same date, same session -> rejected
    $this->actingAs($user)->post(route('admin.appointments.book.store'), [
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'appointment_session' => 'morning',
        'appointment_number' => 2,
        'appointment_type' => 'new',
    ])->assertSessionHasErrors('appointment_number');

    // Same date, different session -> rejected
    $this->actingAs($user)->post(route('admin.appointments.book.store'), [
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'appointment_session' => 'evening',
        'appointment_number' => 1,
        'appointment_type' => 'follow_up',
    ])->assertSessionHasErrors('appointment_number');

    // Different future date -> rejected
    $this->actingAs($user)->post(route('admin.appointments.book.store'), [
        'patient_id' => $patient->id,
        'appointment_date' => $tomorrow,
        'appointment_session' => 'morning',
        'appointment_number' => 1,
        'appointment_type' => 'follow_up',
    ])->assertSessionHasErrors('appointment_number');

    expect(Appointment::where('patient_id', $patient->id)->count())->toBe(1);

    // Once completed, admin can book a new appointment for the patient
    $first->update(['status' => 'complete']);

    $this->actingAs($user)->post(route('admin.appointments.book.store'), [
        'patient_id' => $patient->id,
        'appointment_date' => $tomorrow,
        'appointment_session' => 'morning',
        'appointment_number' => 1,
        'appointment_type' => 'follow_up',
    ])->assertRedirect(route('booking'));

    expect(Appointment::where('patient_id', $patient->id)->count())->toBe(2);
});

test('admin patient search includes active appointment details for primary patients and dependents', function () {
    $user = User::factory()->create();
    $today = BookingSetting::clinicToday()->toDateString();

    $parent = Patient::factory()->create(['name' => 'Asha Kulkarni']);
    $dependent = Patient::factory()->create([
        'name' => 'Rohan Kulkarni',
        'parent_id' => $parent->id,
    ]);

    $parentAppointment = Appointment::factory()->create([
        'patient_id' => $parent->id,
        'appointment_date' => $today,
        'appointment_number' => '4',
        'appointment_order' => 4,
        'slot' => Appointment::SLOT_EVENING,
        'status' => 'pending',
    ]);

    $dependentAppointment = Appointment::factory()->create([
        'patient_id' => $dependent->id,
        'appointment_date' => $today,
        'appointment_number' => '7',
        'appointment_order' => 7,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    $response = $this->actingAs($user)->getJson(route('admin.patients.search', ['query' => 'Asha']));

    $response->assertOk()
        ->assertJsonPath('0.id', $parent->id)
        ->assertJsonPath('0.active_appointment.id', $parentAppointment->id)
        ->assertJsonPath('0.active_appointment.token', '4')
        ->assertJsonPath('0.active_appointment.session', 'Evening')
        ->assertJsonPath('0.children.0.id', $dependent->id)
        ->assertJsonPath('0.children.0.active_appointment.id', $dependentAppointment->id)
        ->assertJsonPath('0.children.0.token', null)
        ->assertJsonPath('0.children.0.active_appointment.token', '7')
        ->assertJsonPath('0.children.0.active_appointment.session', 'Morning');

    // Completed appointment should no longer appear as active_appointment
    $parentAppointment->update(['status' => 'complete']);

    $this->actingAs($user)->getJson(route('admin.patients.search', ['query' => 'Asha']))
        ->assertOk()
        ->assertJsonPath('0.active_appointment', null);
});

test('admin booking can bypass clinic closures', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create();
    $closedDate = today()->addDay()->toDateString();

    BookingSetting::query()->create([
        'booking_enabled' => true,
        'booking_open_days' => 3,
        'clinic_closures' => [
            ['date' => $closedDate, 'slot' => ['Morning']],
        ],
    ]);

    $response = $this->actingAs($user)->post(route('admin.appointments.book.store'), [
        'patient_id' => $patient->id,
        'appointment_date' => $closedDate,
        'appointment_session' => 'morning',
        'appointment_number' => 1,
        'appointment_type' => 'new',
    ]);

    $response->assertRedirect(route('booking'));
    expect(Appointment::where('patient_id', $patient->id)->count())->toBe(1);
});

test('admin booking can overbook beyond capacity', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create();

    BookingSetting::query()->create([
        'morning_slot_capacity' => 1, // Only 1 token allowed for patients
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    // Already 1 appointment booked
    Appointment::factory()->create([
        'appointment_date' => today()->toDateString(),
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
    ]);

    // Admin books token 2 (which is beyond capacity of 1)
    $response = $this->actingAs($user)->post(route('admin.appointments.book.store'), [
        'patient_id' => $patient->id,
        'appointment_date' => today()->toDateString(),
        'appointment_session' => 'morning',
        'appointment_number' => 2,
        'appointment_type' => 'new',
    ]);

    $response->assertRedirect(route('booking'));

    $appointment = Appointment::where('patient_id', $patient->id)->first();
    expect($appointment)->not->toBeNull()
        ->and($appointment->appointment_order)->toBe(2);
});

test('admin booking auto-assigns New for first-time patients and Follow Up for returning patients when consultation type is omitted', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create();
    $today = BookingSetting::clinicToday()->toDateString();

    $this->actingAs($user)->post(route('admin.appointments.book.store'), [
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'appointment_session' => 'morning',
        'appointment_number' => 1,
    ])->assertRedirect(route('booking'));

    // Complete first visit before booking the follow-up visit
    Appointment::where('patient_id', $patient->id)->update(['status' => 'complete']);

    $this->actingAs($user)->post(route('admin.appointments.book.store'), [
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'appointment_session' => 'evening',
        'appointment_number' => 1,
    ])->assertRedirect(route('booking'));

    $appointments = Appointment::where('patient_id', $patient->id)->orderBy('id')->get();
    expect($appointments)->toHaveCount(2)
        ->and($appointments[0]->appointment_type)->toBe('New')
        ->and($appointments[1]->appointment_type)->toBe('Follow Up');
});

test('admin can delete an appointment and broadcasts queue update', function () {
    Event::fake([QueueUpdated::class]);

    $user = User::factory()->create();
    $patient = Patient::factory()->create();
    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => today()->toDateString(),
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
    ]);

    $this->actingAs($user)
        ->from(route('booking'))
        ->delete(route('admin.appointments.destroy', $appointment))
        ->assertRedirect(route('booking'));

    expect(Appointment::find($appointment->id))->toBeNull();
    Event::assertDispatched(QueueUpdated::class, fn (QueueUpdated $event) => $event->session === 'Morning');
});

test('admin booking never exposes token zero when session capacity is zero and no appointments are booked', function () {
    $user = User::factory()->create();

    BookingSetting::query()->create([
        'morning_slot_capacity' => 0,
        'evening_slot_capacity' => 5,
        'booking_enabled' => true,
        'booking_open_days' => 2,
    ]);

    $this->actingAs($user)
        ->get(route('admin.appointments.book'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/BookAppointment')
            ->where('dateOptions.0.sessions.0.value', 'morning')
            ->where('dateOptions.0.sessions.0.availableTokens', [1])
            ->where('dateOptions.0.sessions.0.remaining', 1)
            ->where('dateOptions.0.sessions.1.value', 'evening')
            ->where('dateOptions.0.sessions.1.availableTokens', [1, 2, 3, 4, 5])
            ->where('dateOptions.0.sessions.1.remaining', 5)
        );
});

test('admin booking rejects non-Y-m-d appointment dates and overly long reason_for_visit', function (string $invalidDate) {
    $user = User::factory()->create();
    $patient = Patient::factory()->create();

    $this->actingAs($user)
        ->post(route('admin.appointments.book.store'), [
            'patient_id' => $patient->id,
            'appointment_date' => $invalidDate,
            'appointment_session' => 'morning',
            'appointment_number' => 1,
        ])
        ->assertSessionHasErrors('appointment_date');
})->with([
    'datetime string' => '2026-07-10 12:00:00',
    'iso8601 timestamp' => '2026-07-10T09:00:00Z',
    'relative phrase' => 'tomorrow',
]);

test('admin booking rejects reason_for_visit longer than 1000 characters and forbids users without manage patients permission', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();

    $this->actingAs($staff)
        ->post(route('admin.appointments.book.store'), [
            'patient_id' => $patient->id,
            'appointment_date' => BookingSetting::clinicToday()->toDateString(),
            'appointment_session' => 'morning',
            'appointment_number' => 1,
            'reason_for_visit' => str_repeat('x', 1001),
        ])
        ->assertSessionHasErrors('reason_for_visit');

    $unprivileged = User::factory()->withoutRoles()->create();

    $this->actingAs($unprivileged)
        ->post(route('admin.appointments.book.store'), [
            'patient_id' => $patient->id,
            'appointment_date' => BookingSetting::clinicToday()->toDateString(),
            'appointment_session' => 'morning',
            'appointment_number' => 1,
        ])
        ->assertForbidden();
});

test('admin booking dateOptions excludes booked tokens on the last open day and when booking_open_days is 1', function () {
    $user = User::factory()->create();
    $today = BookingSetting::clinicToday()->toDateString();
    $tomorrow = BookingSetting::clinicToday()->addDay()->toDateString();

    $settings = BookingSetting::query()->create([
        'morning_slot_capacity' => 3,
        'evening_slot_capacity' => 3,
        'booking_enabled' => true,
        'booking_open_days' => 1,
    ]);

    Appointment::factory()->create([
        'appointment_date' => $today,
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
    ]);

    $this->actingAs($user)
        ->get(route('admin.appointments.book'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dateOptions', 1)
            ->where('dateOptions.0.value', $today)
            ->where('dateOptions.0.sessions.0.availableTokens', [2, 3])
            ->where('dateOptions.0.sessions.0.remaining', 2)
        );

    $settings->update(['booking_open_days' => 2]);

    Appointment::factory()->create([
        'appointment_date' => $tomorrow,
        'appointment_number' => '2',
        'appointment_order' => 2,
        'slot' => Appointment::SLOT_EVENING,
    ]);

    $this->actingAs($user)
        ->get(route('admin.appointments.book'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dateOptions', 2)
            ->where('dateOptions.1.value', $tomorrow)
            ->where('dateOptions.1.sessions.1.availableTokens', [1, 3])
            ->where('dateOptions.1.sessions.1.remaining', 2)
        );
});
