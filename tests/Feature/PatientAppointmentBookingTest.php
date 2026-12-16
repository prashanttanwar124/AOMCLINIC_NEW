<?php

use App\Events\IntercomMessageAcknowledged;
use App\Events\IntercomMessageSent;
use App\Events\MedicineBookingUpdated;
use App\Events\QueueUpdated;
use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\Patient;
use Carbon\Carbon;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

test('authenticated patients can open the booking page', function () {
    $patient = Patient::factory()->create();
    $bookingDate = today()->toDateString();

    BookingSetting::query()->create([
        'morning_slot_capacity' => 3,
        'evening_slot_capacity' => 2,
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    Appointment::factory()->create([
        'appointment_date' => $bookingDate,
        'appointment_number' => '2',
        'appointment_order' => 2,
        'slot' => Appointment::SLOT_MORNING,
    ]);

    $response = $this->actingAs($patient, 'patient')->get(route('patient.appointments.create'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/Booking')
            ->has('appointmentTypes', 2)
            ->has('dateOptions', 3)
            ->where('dateOptions.0.value', $bookingDate)
            ->where('dateOptions.0.sessions.0.availableTokens', [1, 3]));
});

test('patient booking stores the selected available token for the chosen slot', function () {
    Event::fake([
        QueueUpdated::class,
    ]);

    $patient = Patient::factory()->create();

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'evening_slot_capacity' => 5,
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    Appointment::factory()->create([
        'appointment_date' => today()->toDateString(),
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
    ]);

    $response = $this->actingAs($patient, 'patient')->post(route('patient.appointments.store'), [
        'appointment_date' => today()->toDateString(),
        'appointment_session' => 'morning',
        'appointment_number' => 4,
        'appointment_type' => 'new',
        'reason_for_visit' => 'Recurring headache and fatigue',
    ]);

    $response->assertRedirect(route('patient.dashboard', absolute: false));

    $appointment = Appointment::query()
        ->whereBelongsTo($patient)
        ->latest('id')
        ->first();

    expect($appointment)->not->toBeNull()
        ->and($appointment->appointment_number)->toBe('4')
        ->and((int) $appointment->appointment_order)->toBe(4)
        ->and($appointment->slot)->toBe(Appointment::SLOT_MORNING)
        ->and($appointment->appointment_type)->toBe('New')
        ->and($appointment->purpose_of_appointment)->toBe('Recurring headache and fatigue');

    Event::assertDispatched(QueueUpdated::class, function ($event) {
        return $event->session === 'Morning';
    });
});

test('patient booking automatically assigns the next open token in the same group when the requested token was just booked', function () {
    Event::fake([
        QueueUpdated::class,
    ]);

    $patient = Patient::factory()->create();

    BookingSetting::query()->create([
        'morning_slot_capacity' => 10,
        'evening_slot_capacity' => 10,
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    Appointment::factory()->create([
        'appointment_date' => today()->toDateString(),
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
    ]);

    $response = $this->actingAs($patient, 'patient')->postJson(route('patient.appointments.store'), [
        'appointment_date' => today()->toDateString(),
        'appointment_session' => 'morning',
        'appointment_number' => 1,
        'appointment_type' => 'new',
        'reason_for_visit' => 'Need a same-day review',
    ]);

    $response->assertSuccessful()
        ->assertJsonPath('toast.type', 'success');

    expect($response->json('toast.message'))
        ->toContain('Token #1 was just booked')
        ->toContain('Token #2');

    $appointment = Appointment::query()->whereBelongsTo($patient)->first();

    expect($appointment)->not->toBeNull()
        ->and($appointment->appointment_number)->toBe('2')
        ->and((int) $appointment->appointment_order)->toBe(2);

    // Another patient still holding stale token 1 gets token 3 next
    $thirdPatient = Patient::factory()->create();

    $this->actingAs($thirdPatient, 'patient')
        ->post(route('patient.appointments.store'), [
            'appointment_date' => today()->toDateString(),
            'appointment_session' => 'morning',
            'appointment_number' => 1,
        ])
        ->assertRedirect(route('patient.dashboard', absolute: false));

    expect(Appointment::query()->whereBelongsTo($thirdPatient)->first()?->appointment_order)->toBe(3);
});

test('patient booking wraps to an earlier open token in the same group when later tokens in that group are taken', function () {
    $patient = Patient::factory()->create();

    BookingSetting::query()->create([
        'morning_slot_capacity' => 10,
        'evening_slot_capacity' => 10,
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    foreach ([1, 3, 4, 5] as $token) {
        Appointment::factory()->create([
            'appointment_date' => today()->toDateString(),
            'appointment_number' => (string) $token,
            'appointment_order' => $token,
            'slot' => Appointment::SLOT_MORNING,
        ]);
    }

    $this->actingAs($patient, 'patient')
        ->post(route('patient.appointments.store'), [
            'appointment_date' => today()->toDateString(),
            'appointment_session' => 'morning',
            'appointment_number' => 5,
        ])
        ->assertRedirect(route('patient.dashboard', absolute: false));

    expect(Appointment::query()->whereBelongsTo($patient)->first()?->appointment_order)->toBe(2);
});

test('patient booking rejects when every token in the selected token group is already taken', function () {
    $patient = Patient::factory()->create();

    BookingSetting::query()->create([
        'morning_slot_capacity' => 10,
        'evening_slot_capacity' => 10,
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    foreach (range(1, 5) as $token) {
        Appointment::factory()->create([
            'appointment_date' => today()->toDateString(),
            'appointment_number' => (string) $token,
            'appointment_order' => $token,
            'slot' => Appointment::SLOT_MORNING,
        ]);
    }

    $response = $this->actingAs($patient, 'patient')->post(route('patient.appointments.store'), [
        'appointment_date' => today()->toDateString(),
        'appointment_session' => 'morning',
        'appointment_number' => 1,
        'appointment_type' => 'new',
        'reason_for_visit' => 'Need a same-day review',
    ]);

    $response->assertSessionHasErrors('appointment_number');

    expect(Appointment::query()->whereBelongsTo($patient)->count())->toBe(0);
});

test('patient reschedule automatically assigns the next open token in the same group when requested token was just booked', function () {
    $this->travelTo(Carbon::parse('2026-07-10 09:15:00'));

    BookingSetting::query()->create([
        'morning_slot_capacity' => 10,
        'evening_slot_capacity' => 10,
        'morning_opening_time' => '10:00:00',
        'evening_opening_time' => '17:00:00',
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    $patient = Patient::factory()->create();

    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => '2026-07-10',
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    // Someone else already took Evening token 1
    Appointment::factory()->create([
        'appointment_date' => '2026-07-10',
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_EVENING,
        'status' => 'pending',
    ]);

    $this->actingAs($patient, 'patient')
        ->patch(route('patient.appointments.update', $appointment), [
            'appointment_date' => '2026-07-10',
            'appointment_session' => 'evening',
            'appointment_number' => 1,
            'reason_for_visit' => 'Moving to evening',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $fresh = $appointment->fresh();

    expect($fresh->slot)->toBe(Appointment::SLOT_EVENING)
        ->and($fresh->appointment_number)->toBe('2')
        ->and((int) $fresh->appointment_order)->toBe(2);
});

test('patient booking is blocked for closed clinic slots', function () {
    $patient = Patient::factory()->create();
    $closedDate = today()->addDay()->toDateString();

    BookingSetting::query()->create([
        'booking_enabled' => true,
        'booking_open_days' => 3,
        'clinic_closures' => [
            ['date' => $closedDate, 'slot' => ['Morning']],
        ],
    ]);

    $response = $this->actingAs($patient, 'patient')->post(route('patient.appointments.store'), [
        'appointment_date' => $closedDate,
        'appointment_session' => 'morning',
        'appointment_number' => 1,
        'appointment_type' => 'follow_up',
        'reason_for_visit' => 'Review previous prescription',
    ]);

    $response->assertSessionHasErrors('appointment_session');

    expect(Appointment::query()->whereBelongsTo($patient)->count())->toBe(0);
});

test('bookingEnabled and noticeEnabled settings are passed to booking and dashboard pages', function () {
    $patient = Patient::factory()->create();

    BookingSetting::query()->create([
        'booking_enabled' => false,
        'notice_enabled' => true,
        'notice_text' => 'Some notice',
        'booking_open_days' => 2,
    ]);

    $response = $this->actingAs($patient, 'patient')->get(route('patient.appointments.create'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/Booking')
            ->where('bookingEnabled', false)
            ->where('noticeEnabled', true)
            ->where('noticeText', 'Some notice'));

    $dashboardResponse = $this->actingAs($patient, 'patient')->get(route('patient.dashboard'));
    $dashboardResponse->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/Dashboard')
            ->where('bookingEnabled', false)
            ->has('appointments')
            ->has('pastAppointments')
            ->missing('latestPrescription')
            ->has('clinicStaff')
            ->has('billingInfo'));
});

test('dates with all sessions closed are marked as disabled in dateOptions', function () {
    $patient = Patient::factory()->create();
    $closedDate = today()->addDay()->toDateString();

    BookingSetting::query()->create([
        'booking_enabled' => true,
        'booking_open_days' => 2,
        'clinic_closures' => [
            ['date' => $closedDate, 'slot' => ['Morning', 'Evening']],
        ],
    ]);

    $response = $this->actingAs($patient, 'patient')->get(route('patient.appointments.create'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/Booking')
            ->where('dateOptions.0.disabled', false)
            ->where('dateOptions.1.value', $closedDate)
            ->where('dateOptions.1.disabled', true));
});

test('patient booking is blocked when online booking is disabled globally', function () {
    $patient = Patient::factory()->create();

    BookingSetting::query()->create([
        'booking_enabled' => false,
        'booking_open_days' => 2,
    ]);

    $response = $this->actingAs($patient, 'patient')->post(route('patient.appointments.store'), [
        'appointment_date' => today()->toDateString(),
        'appointment_session' => 'morning',
        'appointment_number' => 1,
        'appointment_type' => 'new',
        'reason_for_visit' => 'Checkup',
    ]);

    $response->assertSessionHasErrors('appointment_date');
    expect(Appointment::query()->whereBelongsTo($patient)->count())->toBe(0);
});

test('patient booking is blocked when selected token exceeds capacity or session is full', function () {
    $patient = Patient::factory()->create();

    BookingSetting::query()->create([
        'morning_slot_capacity' => 1,
        'booking_enabled' => true,
        'booking_open_days' => 2,
    ]);

    // Token 2 is outside of morning slot capacity (which is 1)
    $responseExceedToken = $this->actingAs($patient, 'patient')->post(route('patient.appointments.store'), [
        'appointment_date' => today()->toDateString(),
        'appointment_session' => 'morning',
        'appointment_number' => 2,
        'appointment_type' => 'new',
        'reason_for_visit' => 'Checkup',
    ]);

    $responseExceedToken->assertSessionHasErrors('appointment_number');

    // Now book token 1
    $responseValid = $this->actingAs($patient, 'patient')->post(route('patient.appointments.store'), [
        'appointment_date' => today()->toDateString(),
        'appointment_session' => 'morning',
        'appointment_number' => 1,
        'appointment_type' => 'new',
        'reason_for_visit' => 'Checkup',
    ]);

    $responseValid->assertRedirect();
    expect(Appointment::query()->count())->toBe(1);

    // Try booking another appointment when capacity (1) is already full
    $anotherPatient = Patient::factory()->create();
    $responseFull = $this->actingAs($anotherPatient, 'patient')->post(route('patient.appointments.store'), [
        'appointment_date' => today()->toDateString(),
        'appointment_session' => 'morning',
        'appointment_number' => 1,
        'appointment_type' => 'new',
        'reason_for_visit' => 'Checkup',
    ]);

    $responseFull->assertSessionHasErrors('appointment_session');
});

test('dates falling on weekly closed days are marked as disabled in dateOptions', function () {
    $patient = Patient::factory()->create();

    BookingSetting::query()->create([
        'booking_enabled' => true,
        'booking_open_days' => 8,
        'closed_days' => [0], // Sunday is closed
    ]);

    $response = $this->actingAs($patient, 'patient')->get(route('patient.appointments.create'));

    $response->assertOk();

    $dateOptions = $response->original->getData()['page']['props']['dateOptions'];

    // Find the Sunday option
    $sundayOption = collect($dateOptions)->first(function ($option) {
        return Carbon::parse($option['value'])->isSunday();
    });

    expect($sundayOption)->not->toBeNull()
        ->and($sundayOption['disabled'])->toBeTrue();

    // Also verify that attempting to store an appointment on Sunday fails validation
    $responseStore = $this->actingAs($patient, 'patient')->post(route('patient.appointments.store'), [
        'appointment_date' => $sundayOption['value'],
        'appointment_session' => 'morning',
        'appointment_number' => 1,
        'appointment_type' => 'new',
        'reason_for_visit' => 'Checkup',
    ]);

    $responseStore->assertSessionHasErrors('appointment_session');
});

test('booking page includes bookable family members in props', function () {
    $parent = Patient::factory()->create(['name' => 'Parent Name']);
    $dependent = Patient::factory()->create([
        'parent_id' => $parent->id,
        'name' => 'Child Dependent',
    ]);

    BookingSetting::query()->create([
        'booking_enabled' => true,
        'booking_open_days' => 1,
    ]);

    // Parent sees themselves and their child
    $responseParent = $this->actingAs($parent, 'patient')->get(route('patient.appointments.create'));
    $responseParent->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/Booking')
            ->has('bookablePatients', 2)
            ->where('bookablePatients.0.name', 'Child Dependent')
            ->where('bookablePatients.1.name', 'Parent Name (Self)')
        );

    // Dependent sees ONLY themselves (isolated from parent/siblings)
    $responseChild = $this->actingAs($dependent, 'patient')->get(route('patient.appointments.create'));
    $responseChild->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/Booking')
            ->has('bookablePatients', 1)
            ->where('bookablePatients.0.id', $dependent->id)
            ->where('bookablePatients.0.name', 'Child Dependent (Self)')
        );
});

test('patient can book an appointment for their dependent', function () {
    $parent = Patient::factory()->create();
    $dependent = Patient::factory()->create([
        'parent_id' => $parent->id,
        'name' => 'Child Name',
    ]);

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    $response = $this->actingAs($parent, 'patient')->post(route('patient.appointments.store'), [
        'patient_id' => $dependent->id,
        'appointment_date' => today()->toDateString(),
        'appointment_session' => 'morning',
        'appointment_number' => 1,
        'appointment_type' => 'new',
        'reason_for_visit' => 'Checkup for child',
    ]);

    $response->assertRedirect();
    $response->assertSessionHasNoErrors();

    // Verify appointment was created for the dependent
    $appointment = Appointment::query()
        ->where('patient_id', $dependent->id)
        ->first();

    expect($appointment)->not->toBeNull()
        ->and($appointment->patient_id)->toBe($dependent->id)
        ->and($appointment->purpose_of_appointment)->toBe('Checkup for child');
});

test('patient cannot book an appointment for an unrelated patient account', function () {
    $parent = Patient::factory()->create();
    $unrelatedPatient = Patient::factory()->create();

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    $response = $this->actingAs($parent, 'patient')->post(route('patient.appointments.store'), [
        'patient_id' => $unrelatedPatient->id,
        'appointment_date' => today()->toDateString(),
        'appointment_session' => 'morning',
        'appointment_number' => 1,
        'appointment_type' => 'new',
    ]);

    $response->assertSessionHasErrors('patient_id');
    expect(Appointment::query()->count())->toBe(0);
});

test('patient can cancel an upcoming appointment before clinic session opening time and rebook', function () {
    Event::fake([
        QueueUpdated::class,
    ]);

    $this->travelTo(Carbon::parse('2026-07-10 08:30:00'));

    BookingSetting::query()->create([
        'morning_opening_time' => '09:30:00',
        'morning_closing_time' => '13:30:00',
        'evening_opening_time' => '17:00:00',
        'evening_closing_time' => '20:30:00',
        'booking_enabled' => true,
    ]);

    $patient = Patient::factory()->create();

    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => '2026-07-10',
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    $this->actingAs($patient, 'patient')
        ->get(route('patient.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('appointments.0.id', $appointment->id)
            ->where('appointments.0.canCancel', true)
        );

    $this->actingAs($patient, 'patient')
        ->delete(route('patient.appointments.destroy', ['appointment' => $appointment->id, 'rebook' => 1]))
        ->assertRedirect(route('patient.appointments.create'));

    expect(Appointment::query()->whereKey($appointment->id)->exists())->toBeFalse();
});

test('patient cannot cancel an appointment once clinic session has started', function () {
    $this->travelTo(Carbon::parse('2026-07-10 09:30:00'));

    BookingSetting::query()->create([
        'morning_opening_time' => '09:30:00',
        'morning_closing_time' => '13:30:00',
        'evening_opening_time' => '17:00:00',
        'evening_closing_time' => '20:30:00',
        'booking_enabled' => true,
    ]);

    $patient = Patient::factory()->create();

    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => '2026-07-10',
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    $this->actingAs($patient, 'patient')
        ->get(route('patient.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('appointments.0.id', $appointment->id)
            ->where('appointments.0.canCancel', false)
        );

    $this->actingAs($patient, 'patient')
        ->delete(route('patient.appointments.destroy', $appointment))
        ->assertSessionHasErrors('appointment');

    expect(Appointment::query()->whereKey($appointment->id)->exists())->toBeTrue();
});

test('patient cannot cancel another unrelated patient appointment', function () {
    $this->travelTo(Carbon::parse('2026-07-10 08:00:00'));

    BookingSetting::query()->create([
        'morning_opening_time' => '09:30:00',
        'evening_opening_time' => '17:00:00',
    ]);

    $patientA = Patient::factory()->create();
    $patientB = Patient::factory()->create();

    $appointment = Appointment::factory()->create([
        'patient_id' => $patientB->id,
        'appointment_date' => '2026-07-10',
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    $this->actingAs($patientA, 'patient')
        ->delete(route('patient.appointments.destroy', $appointment))
        ->assertForbidden();

    expect(Appointment::query()->whereKey($appointment->id)->exists())->toBeTrue();
});

test('patient can view my appointments page with upcoming and past visits', function () {
    $this->travelTo(Carbon::parse('2026-07-10 08:30:00'));

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'evening_slot_capacity' => 5,
        'morning_opening_time' => '10:00:00',
        'evening_opening_time' => '17:00:00',
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    $parent = Patient::factory()->create(['name' => 'Parent Holder']);
    $dependent = Patient::factory()->create(['name' => 'Child Member', 'parent_id' => $parent->id]);

    $olderUpcoming = Appointment::factory()->create([
        'patient_id' => $parent->id,
        'appointment_date' => '2026-07-11',
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
        'created_at' => Carbon::parse('2026-07-09 09:00:00'),
    ]);

    $upcoming = Appointment::factory()->create([
        'patient_id' => $dependent->id,
        'appointment_date' => '2026-07-10',
        'appointment_number' => '2',
        'appointment_order' => 2,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
        'created_at' => Carbon::parse('2026-07-10 08:00:00'),
    ]);

    Appointment::factory()->create([
        'patient_id' => $parent->id,
        'appointment_date' => '2026-07-05',
        'slot' => Appointment::SLOT_EVENING,
        'status' => 'complete',
        'appointment_type' => 'Follow Up',
        'purpose_of_appointment' => 'Mild sneezing since morning',
        'diagnosis' => 'Seasonal Allergy',
        'treatment' => 'Homeopathic drops',
    ]);

    $this->actingAs($parent, 'patient')
        ->get(route('patient.appointments.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/Appointments')
            ->has('upcomingAppointments', 2)
            ->where('upcomingAppointments.0.id', $upcoming->id)
            ->where('upcomingAppointments.0.patientName', 'Child Member')
            ->where('upcomingAppointments.0.canModify', true)
            ->where('upcomingAppointments.1.id', $olderUpcoming->id)
            ->has('pastAppointments', 1)
            ->where('pastAppointments.0.reason', 'Mild sneezing since morning')
            ->missing('pastAppointments.0.diagnosis')
            ->missing('pastAppointments.0.treatment')
            ->missing('pastAppointments.0.medicines')
        );
});

test('patient can edit and reschedule an appointment before clinic session opening time', function () {
    Event::fake([QueueUpdated::class]);

    $this->travelTo(Carbon::parse('2026-07-10 09:15:00'));

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'evening_slot_capacity' => 5,
        'morning_opening_time' => '10:00:00',
        'evening_opening_time' => '17:00:00',
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    $patient = Patient::factory()->create();

    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => '2026-07-10',
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_type' => 'New',
        'purpose_of_appointment' => 'Initial note',
        'status' => 'pending',
    ]);

    $this->actingAs($patient, 'patient')
        ->patch(route('patient.appointments.update', $appointment), [
            'appointment_date' => '2026-07-10',
            'appointment_session' => 'evening',
            'appointment_number' => 3,
            'appointment_type' => 'follow_up',
            'reason_for_visit' => 'Updated evening visit',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $fresh = $appointment->fresh();

    expect($fresh->slot)->toBe(Appointment::SLOT_EVENING)
        ->and($fresh->appointment_number)->toBe('3')
        ->and($fresh->appointment_order)->toBe(3)
        ->and($fresh->appointment_type)->toBe('Follow Up')
        ->and($fresh->purpose_of_appointment)->toBe('Updated evening visit');
});

test('patient cannot edit an appointment once its clinic session has started', function () {
    $this->travelTo(Carbon::parse('2026-07-10 10:00:00'));

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'evening_slot_capacity' => 5,
        'morning_opening_time' => '10:00:00',
        'evening_opening_time' => '17:00:00',
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    $patient = Patient::factory()->create();

    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => '2026-07-10',
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    $this->actingAs($patient, 'patient')
        ->patch(route('patient.appointments.update', $appointment), [
            'appointment_date' => '2026-07-10',
            'appointment_session' => 'evening',
            'appointment_number' => 2,
            'appointment_type' => 'new',
            'reason_for_visit' => 'Late edit attempt',
        ])
        ->assertSessionHasErrors('appointment');

    expect($appointment->fresh()->slot)->toBe(Appointment::SLOT_MORNING);
});

test('patient booking is blocked 15 minutes before morning session ends while evening remains open for today', function () {
    Carbon::setTestNow(Carbon::parse('2026-07-10 13:45:00'));

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'evening_slot_capacity' => 5,
        'morning_opening_time' => '09:00:00',
        'morning_closing_time' => '14:00:00',
        'evening_opening_time' => '16:00:00',
        'evening_closing_time' => '21:00:00',
        'booking_enabled' => true,
        'booking_open_days' => 2,
    ]);

    $patient = Patient::factory()->create();

    $this->actingAs($patient, 'patient')
        ->get(route('patient.appointments.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dateOptions.0.value', '2026-07-10')
            ->where('dateOptions.0.disabled', false)
            ->where('dateOptions.0.sessions.0.value', 'morning')
            ->where('dateOptions.0.sessions.0.disabled', true)
            ->where('dateOptions.0.sessions.1.value', 'evening')
            ->where('dateOptions.0.sessions.1.disabled', false)
        );

    $this->actingAs($patient, 'patient')
        ->post(route('patient.appointments.store'), [
            'appointment_date' => '2026-07-10',
            'appointment_session' => 'morning',
            'appointment_number' => 1,
        ])
        ->assertSessionHasErrors('appointment_session');

    $this->actingAs($patient, 'patient')
        ->post(route('patient.appointments.store'), [
            'appointment_date' => '2026-07-10',
            'appointment_session' => 'evening',
            'appointment_number' => 1,
        ])
        ->assertRedirect(route('patient.dashboard', absolute: false));

    expect(Appointment::query()->whereBelongsTo($patient)->count())->toBe(1);
});

test('patient booking is blocked for today 15 minutes before evening session ends while tomorrow remains open', function () {
    Carbon::setTestNow(Carbon::parse('2026-07-10 20:45:00'));

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'evening_slot_capacity' => 5,
        'morning_opening_time' => '09:00:00',
        'morning_closing_time' => '14:00:00',
        'evening_opening_time' => '16:00:00',
        'evening_closing_time' => '21:00:00',
        'booking_enabled' => true,
        'booking_open_days' => 2,
    ]);

    $patient = Patient::factory()->create();

    $this->actingAs($patient, 'patient')
        ->get(route('patient.appointments.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dateOptions.0.value', '2026-07-10')
            ->where('dateOptions.0.disabled', true)
            ->where('dateOptions.1.value', '2026-07-11')
            ->where('dateOptions.1.disabled', false)
        );

    $this->actingAs($patient, 'patient')
        ->post(route('patient.appointments.store'), [
            'appointment_date' => '2026-07-10',
            'appointment_session' => 'evening',
            'appointment_number' => 1,
        ])
        ->assertSessionHasErrors('appointment_session');

    $this->actingAs($patient, 'patient')
        ->post(route('patient.appointments.store'), [
            'appointment_date' => '2026-07-11',
            'appointment_session' => 'morning',
            'appointment_number' => 1,
        ])
        ->assertRedirect(route('patient.dashboard', absolute: false));

    expect(Appointment::query()->whereBelongsTo($patient)->count())->toBe(1);
});

test('patient can book the last available token in a session even when admin booked an extra token above capacity', function () {
    Carbon::setTestNow(Carbon::parse('2026-07-10 10:00:00'));

    BookingSetting::query()->create([
        'morning_slot_capacity' => 3,
        'evening_slot_capacity' => 3,
        'morning_opening_time' => '09:00:00',
        'morning_closing_time' => '14:00:00',
        'evening_opening_time' => '16:00:00',
        'evening_closing_time' => '21:00:00',
        'booking_enabled' => true,
        'booking_open_days' => 2,
    ]);

    // Tokens 1 and 2 are booked, plus an admin-booked overflow token 4 — token 3 is still available
    foreach ([1, 2, 4] as $token) {
        Appointment::factory()->create([
            'appointment_date' => '2026-07-10',
            'appointment_number' => (string) $token,
            'appointment_order' => $token,
            'slot' => Appointment::SLOT_MORNING,
        ]);
    }

    $patient = Patient::factory()->create();

    $this->actingAs($patient, 'patient')
        ->post(route('patient.appointments.store'), [
            'appointment_date' => '2026-07-10',
            'appointment_session' => 'morning',
            'appointment_number' => 3,
        ])
        ->assertRedirect(route('patient.dashboard', absolute: false));

    expect(Appointment::query()->whereBelongsTo($patient)->first()?->appointment_order)->toBe(3);
});

test('patient can edit reason while keeping their current token even when the slot is full', function () {
    Carbon::setTestNow(Carbon::parse('2026-07-10 08:00:00'));

    BookingSetting::query()->create([
        'morning_slot_capacity' => 2,
        'evening_slot_capacity' => 2,
        'morning_opening_time' => '10:00:00',
        'morning_closing_time' => '14:00:00',
        'evening_opening_time' => '16:00:00',
        'evening_closing_time' => '21:00:00',
        'booking_enabled' => true,
        'booking_open_days' => 2,
    ]);

    Appointment::factory()->create([
        'appointment_date' => '2026-07-10',
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
    ]);

    $patient = Patient::factory()->create();
    $ownAppointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => '2026-07-10',
        'appointment_number' => '2',
        'appointment_order' => 2,
        'slot' => Appointment::SLOT_MORNING,
        'purpose_of_appointment' => 'Initial note',
    ]);

    $this->actingAs($patient, 'patient')
        ->from(route('patient.appointments.index'))
        ->patch(route('patient.appointments.update', $ownAppointment), [
            'appointment_date' => '2026-07-10',
            'appointment_session' => 'morning',
            'appointment_number' => 2,
            'reason_for_visit' => 'Updated symptom note',
        ])
        ->assertRedirect(route('patient.appointments.index', absolute: false));

    expect($ownAppointment->fresh()->purpose_of_appointment)->toBe('Updated symptom note')
        ->and((int) $ownAppointment->fresh()->appointment_order)->toBe(2);
});

test('patient with an active upcoming appointment cannot book another for tomorrow until completed, while parent can still book for a dependent', function () {
    Carbon::setTestNow(Carbon::parse('2026-07-10 08:00:00'));

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'evening_slot_capacity' => 5,
        'morning_opening_time' => '10:00:00',
        'morning_closing_time' => '14:00:00',
        'evening_opening_time' => '16:00:00',
        'evening_closing_time' => '21:00:00',
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    $parent = Patient::factory()->create();
    $dependent = Patient::factory()->create(['parent_id' => $parent->id]);

    $todayAppointment = Appointment::factory()->create([
        'patient_id' => $parent->id,
        'appointment_date' => '2026-07-10',
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    // Parent cannot book another appointment for tomorrow while today's is still pending
    $this->actingAs($parent, 'patient')
        ->post(route('patient.appointments.store'), [
            'patient_id' => $parent->id,
            'appointment_date' => '2026-07-11',
            'appointment_session' => 'morning',
            'appointment_number' => 1,
        ])
        ->assertSessionHasErrors('appointment_number');

    // Parent CAN still book for their dependent
    $this->actingAs($parent, 'patient')
        ->post(route('patient.appointments.store'), [
            'patient_id' => $dependent->id,
            'appointment_date' => '2026-07-11',
            'appointment_session' => 'morning',
            'appointment_number' => 1,
        ])
        ->assertRedirect(route('patient.dashboard', absolute: false));

    // Once today's appointment is completed, parent CAN book for tomorrow
    $todayAppointment->update(['status' => 'complete']);

    $this->actingAs($parent, 'patient')
        ->post(route('patient.appointments.store'), [
            'patient_id' => $parent->id,
            'appointment_date' => '2026-07-11',
            'appointment_session' => 'evening',
            'appointment_number' => 1,
        ])
        ->assertRedirect(route('patient.dashboard', absolute: false));

    expect(Appointment::query()->where('patient_id', $parent->id)->count())->toBe(2)
        ->and(Appointment::query()->where('patient_id', $dependent->id)->count())->toBe(1);
});

test('past-date pending appointments are excluded from patient upcoming visits and dashboard', function () {
    $this->travelTo(Carbon::parse('2026-07-10 09:00:00'));

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'evening_slot_capacity' => 5,
        'morning_opening_time' => '10:00:00',
        'evening_opening_time' => '17:00:00',
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    $patient = Patient::factory()->create(['name' => 'Ramesh Joshi']);

    // Stale pending appointment from yesterday should NOT show under Upcoming
    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => '2026-07-09',
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    // Today's pending appointment SHOULD show under Upcoming
    $todayPending = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => '2026-07-10',
        'appointment_number' => '2',
        'appointment_order' => 2,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    $this->actingAs($patient, 'patient')
        ->get(route('patient.appointments.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/Appointments')
            ->has('upcomingAppointments', 1)
            ->where('upcomingAppointments.0.id', $todayPending->id)
        );

    $this->actingAs($patient, 'patient')
        ->get(route('patient.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/Dashboard')
            ->has('appointments', 1)
            ->where('appointments.0.id', $todayPending->id)
        );
});

test('clinic closing cutoff always uses Indian Standard Time even when server timezone is UTC', function () {
    config(['app.timezone' => 'UTC']);
    date_default_timezone_set('UTC');

    // 16:00 UTC = 21:30 IST (clinic closed at 21:00 IST, even though UTC thinks it is 4:00 PM)
    $this->travelTo(Carbon::parse('2026-12-02 16:00:00', 'UTC'));

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'evening_slot_capacity' => 5,
        'morning_opening_time' => '07:00:00',
        'morning_closing_time' => '14:00:00',
        'evening_opening_time' => '16:00:00',
        'evening_closing_time' => '21:00:00',
        'booking_enabled' => true,
        'booking_open_days' => 2,
    ]);

    $patient = Patient::factory()->create();

    $this->actingAs($patient, 'patient')
        ->get(route('patient.appointments.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/Booking')
            ->where('dateOptions.0.value', '2026-12-02')
            ->where('dateOptions.0.disabled', true)
            ->where('dateOptions.0.sessions.0.closed', true)
            ->where('dateOptions.0.sessions.1.closed', true)
            ->where('dateOptions.0.sessions.1.closingTime', '21:00:00')
            ->where('dateOptions.0.sessions.1.cutoffAt', '2026-12-02T20:45:00+05:30')
            ->where('dateOptions.1.value', '2026-12-03')
            ->where('dateOptions.1.disabled', false)
        );

    $this->actingAs($patient, 'patient')
        ->post(route('patient.appointments.store'), [
            'patient_id' => $patient->id,
            'appointment_date' => '2026-12-02',
            'appointment_session' => 'evening',
            'appointment_number' => 1,
        ])
        ->assertSessionHasErrors('appointment_session');

    // Restore default timezone for subsequent tests
    config(['app.timezone' => 'Asia/Kolkata']);
    date_default_timezone_set('Asia/Kolkata');
});

test('morning booking closes 15 minutes before morning session end while today evening remains open', function () {
    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'evening_slot_capacity' => 5,
        'morning_opening_time' => '07:00:00',
        'morning_closing_time' => '14:00:00',
        'evening_opening_time' => '16:00:00',
        'evening_closing_time' => '21:00:00',
        'booking_enabled' => true,
        'booking_open_days' => 1,
    ]);

    $patient = Patient::factory()->create();

    // 16 minutes before morning closing (13:44 IST): morning is still open
    $this->travelTo(Carbon::parse('2026-12-02 13:44:00', 'Asia/Kolkata'));

    $this->actingAs($patient, 'patient')
        ->get(route('patient.appointments.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dateOptions', 1)
            ->where('dateOptions.0.value', '2026-12-02')
            ->where('dateOptions.0.disabled', false)
            ->where('dateOptions.0.sessions.0.closed', false)
            ->where('dateOptions.0.sessions.1.closed', false)
        );

    // 15 minutes before morning closing (13:45 IST): morning closes, evening remains open
    $this->travelTo(Carbon::parse('2026-12-02 13:45:00', 'Asia/Kolkata'));

    $this->actingAs($patient, 'patient')
        ->get(route('patient.appointments.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dateOptions', 1)
            ->where('dateOptions.0.value', '2026-12-02')
            ->where('dateOptions.0.disabled', false)
            ->where('dateOptions.0.sessions.0.value', 'morning')
            ->where('dateOptions.0.sessions.0.closed', true)
            ->where('dateOptions.0.sessions.0.disabled', true)
            ->where('dateOptions.0.sessions.1.value', 'evening')
            ->where('dateOptions.0.sessions.1.closed', false)
            ->where('dateOptions.0.sessions.1.disabled', false)
        );

    // Morning booking is rejected at 13:45 IST
    $this->actingAs($patient, 'patient')
        ->post(route('patient.appointments.store'), [
            'patient_id' => $patient->id,
            'appointment_date' => '2026-12-02',
            'appointment_session' => 'morning',
            'appointment_number' => 1,
        ])
        ->assertSessionHasErrors('appointment_session');

    // Evening booking for today succeeds at 13:45 IST
    $this->actingAs($patient, 'patient')
        ->post(route('patient.appointments.store'), [
            'patient_id' => $patient->id,
            'appointment_date' => '2026-12-02',
            'appointment_session' => 'evening',
            'appointment_number' => 1,
        ])
        ->assertRedirect(route('patient.dashboard', absolute: false));
});

test('evening booking closes 15 minutes before evening session end and unlocks tomorrow even when booking_open_days is 1', function () {
    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'evening_slot_capacity' => 5,
        'morning_opening_time' => '07:00:00',
        'morning_closing_time' => '14:00:00',
        'evening_opening_time' => '16:00:00',
        'evening_closing_time' => '21:00:00',
        'booking_enabled' => true,
        'booking_open_days' => 1,
    ]);

    $patient = Patient::factory()->create();

    // 15 minutes before evening closing (20:45 IST): today is closed, tomorrow unlocks
    $this->travelTo(Carbon::parse('2026-12-02 20:45:00', 'Asia/Kolkata'));

    $this->actingAs($patient, 'patient')
        ->get(route('patient.appointments.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dateOptions', 2)
            ->where('dateOptions.0.value', '2026-12-02')
            ->where('dateOptions.0.disabled', true)
            ->where('dateOptions.0.sessions.0.closed', true)
            ->where('dateOptions.0.sessions.1.closed', true)
            ->where('dateOptions.1.value', '2026-12-03')
            ->where('dateOptions.1.disabled', false)
            ->where('dateOptions.1.sessions.0.closed', false)
            ->where('dateOptions.1.sessions.1.closed', false)
        );

    // Booking for today evening is rejected at 20:45 IST
    $this->actingAs($patient, 'patient')
        ->post(route('patient.appointments.store'), [
            'patient_id' => $patient->id,
            'appointment_date' => '2026-12-02',
            'appointment_session' => 'evening',
            'appointment_number' => 1,
        ])
        ->assertSessionHasErrors('appointment_session');

    // Booking for tomorrow morning succeeds at 20:45 IST
    $this->actingAs($patient, 'patient')
        ->post(route('patient.appointments.store'), [
            'patient_id' => $patient->id,
            'appointment_date' => '2026-12-03',
            'appointment_session' => 'morning',
            'appointment_number' => 1,
        ])
        ->assertRedirect(route('patient.dashboard', absolute: false));

    expect(Appointment::query()->whereBelongsTo($patient)->first()?->appointment_date?->toDateString())
        ->toBe('2026-12-03');
});

test('dependent cannot view, book, update, or cancel parent or sibling appointments', function () {
    $this->travelTo(Carbon::parse('2026-07-10 08:00:00', 'Asia/Kolkata'));

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'evening_slot_capacity' => 5,
        'morning_opening_time' => '10:00:00',
        'morning_closing_time' => '14:00:00',
        'evening_opening_time' => '17:00:00',
        'evening_closing_time' => '21:00:00',
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    $parent = Patient::factory()->create(['name' => 'Parent Account']);
    $dependent = Patient::factory()->create([
        'name' => 'Dependent One',
        'parent_id' => $parent->id,
    ]);
    $sibling = Patient::factory()->create([
        'name' => 'Dependent Two',
        'parent_id' => $parent->id,
    ]);

    $parentAppointment = Appointment::factory()->create([
        'patient_id' => $parent->id,
        'appointment_date' => '2026-07-10',
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    $siblingAppointment = Appointment::factory()->create([
        'patient_id' => $sibling->id,
        'appointment_date' => '2026-07-10',
        'appointment_number' => '2',
        'appointment_order' => 2,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    $ownAppointment = Appointment::factory()->create([
        'patient_id' => $dependent->id,
        'appointment_date' => '2026-07-11',
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    // Dependent only sees themselves on booking page and only their own appointment on appointments page
    $this->actingAs($dependent, 'patient')
        ->get(route('patient.appointments.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/Booking')
            ->has('bookablePatients', 1)
            ->where('bookablePatients.0.id', $dependent->id)
        );

    $this->actingAs($dependent, 'patient')
        ->get(route('patient.appointments.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/Appointments')
            ->has('upcomingAppointments', 1)
            ->where('upcomingAppointments.0.id', $ownAppointment->id)
            ->has('familyMembers', 0)
        );

    // Dependent cannot book for parent or sibling
    $this->actingAs($dependent, 'patient')
        ->post(route('patient.appointments.store'), [
            'patient_id' => $parent->id,
            'appointment_date' => '2026-07-11',
            'appointment_session' => 'evening',
            'appointment_number' => 1,
        ])
        ->assertSessionHasErrors('patient_id');

    $this->actingAs($dependent, 'patient')
        ->post(route('patient.appointments.store'), [
            'patient_id' => $sibling->id,
            'appointment_date' => '2026-07-11',
            'appointment_session' => 'evening',
            'appointment_number' => 2,
        ])
        ->assertSessionHasErrors('patient_id');

    // Dependent cannot edit or cancel parent or sibling appointments
    $this->actingAs($dependent, 'patient')
        ->patch(route('patient.appointments.update', $parentAppointment), [
            'appointment_date' => '2026-07-10',
            'appointment_session' => 'evening',
            'appointment_number' => 3,
        ])
        ->assertForbidden();

    $this->actingAs($dependent, 'patient')
        ->patch(route('patient.appointments.update', $siblingAppointment), [
            'appointment_date' => '2026-07-10',
            'appointment_session' => 'evening',
            'appointment_number' => 3,
        ])
        ->assertForbidden();

    $this->actingAs($dependent, 'patient')
        ->delete(route('patient.appointments.destroy', $parentAppointment))
        ->assertForbidden();

    $this->actingAs($dependent, 'patient')
        ->delete(route('patient.appointments.destroy', $siblingAppointment))
        ->assertForbidden();

    expect(Appointment::query()->whereKey($parentAppointment->id)->exists())->toBeTrue()
        ->and(Appointment::query()->whereKey($siblingAppointment->id)->exists())->toBeTrue();
});

test('patient appointment create and update reject non-Y-m-d date formats and overly long reasons', function (string $invalidDate) {
    $this->travelTo(Carbon::parse('2026-07-10 08:00:00', 'Asia/Kolkata'));

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'evening_slot_capacity' => 5,
        'morning_opening_time' => '10:00:00',
        'morning_closing_time' => '14:00:00',
        'evening_opening_time' => '17:00:00',
        'evening_closing_time' => '21:00:00',
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    $patient = Patient::factory()->create();

    $this->actingAs($patient, 'patient')
        ->post(route('patient.appointments.store'), [
            'patient_id' => $patient->id,
            'appointment_date' => $invalidDate,
            'appointment_session' => 'morning',
            'appointment_number' => 1,
        ])
        ->assertSessionHasErrors('appointment_date');

    $existing = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => '2026-07-10',
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    $this->actingAs($patient, 'patient')
        ->patch(route('patient.appointments.update', $existing), [
            'appointment_date' => $invalidDate,
            'appointment_session' => 'evening',
            'appointment_number' => 2,
        ])
        ->assertSessionHasErrors('appointment_date');
})->with([
    'datetime string' => '2026-07-10 12:00:00',
    'iso8601 timestamp' => '2026-07-10T09:00:00Z',
    'relative phrase' => 'tomorrow',
    'slashed format' => '2026/07/10',
]);

test('patient appointment create rejects reason_for_visit longer than 1000 characters', function () {
    $this->travelTo(Carbon::parse('2026-07-10 08:00:00', 'Asia/Kolkata'));

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'booking_enabled' => true,
        'booking_open_days' => 2,
    ]);

    $patient = Patient::factory()->create();

    $this->actingAs($patient, 'patient')
        ->post(route('patient.appointments.store'), [
            'patient_id' => $patient->id,
            'appointment_date' => '2026-07-10',
            'appointment_session' => 'morning',
            'appointment_number' => 1,
            'reason_for_visit' => str_repeat('a', 1001),
        ])
        ->assertSessionHasErrors('reason_for_visit');
});

test('dateOptions excludes booked tokens on the last open day and when booking_open_days is 1', function () {
    $this->travelTo(Carbon::parse('2026-07-10 08:00:00', 'Asia/Kolkata'));

    $settings = BookingSetting::query()->create([
        'morning_slot_capacity' => 3,
        'evening_slot_capacity' => 3,
        'morning_opening_time' => '09:00:00',
        'morning_closing_time' => '14:00:00',
        'evening_opening_time' => '16:00:00',
        'evening_closing_time' => '21:00:00',
        'booking_enabled' => true,
        'booking_open_days' => 1,
    ]);

    Appointment::factory()->create([
        'appointment_date' => '2026-07-10',
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
    ]);

    $patient = Patient::factory()->create();

    // When booking_open_days is 1, today is both startDate and lastDate
    $this->actingAs($patient, 'patient')
        ->get(route('patient.appointments.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dateOptions', 1)
            ->where('dateOptions.0.value', '2026-07-10')
            ->where('dateOptions.0.sessions.0.availableTokens', [2, 3])
            ->where('dateOptions.0.sessions.0.remaining', 2)
        );

    // When booking_open_days is 2, token booked on lastDate (2026-07-11) must also be excluded
    $settings->update(['booking_open_days' => 2]);

    Appointment::factory()->create([
        'appointment_date' => '2026-07-11',
        'appointment_number' => '2',
        'appointment_order' => 2,
        'slot' => Appointment::SLOT_EVENING,
    ]);

    $this->actingAs($patient, 'patient')
        ->get(route('patient.appointments.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('dateOptions', 2)
            ->where('dateOptions.1.value', '2026-07-11')
            ->where('dateOptions.1.sessions.1.availableTokens', [1, 3])
            ->where('dateOptions.1.sessions.1.remaining', 2)
        );
});

test('locked appointment cancel refuses completed appointments', function () {
    $this->travelTo(Carbon::parse('2026-07-10 08:00:00', 'Asia/Kolkata'));

    BookingSetting::query()->create([
        'morning_opening_time' => '10:00:00',
        'evening_opening_time' => '17:00:00',
    ]);

    $patient = Patient::factory()->create();

    $completed = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => '2026-07-10',
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'complete',
    ]);

    $this->actingAs($patient, 'patient')
        ->delete(route('patient.appointments.destroy', $completed))
        ->assertSessionHasErrors('appointment');

    expect(Appointment::query()->whereKey($completed->id)->exists())->toBeTrue();
});

test('patient booking still succeeds when reverb broadcast server is offline or unreachable', function () {
    $failingBroadcaster = new class extends NullBroadcaster
    {
        public function broadcast(array $channels, $event, array $payload = []): void
        {
            throw new BroadcastException(
                'Pusher error: cURL error 7: Failed to connect to 127.0.0.1:8080 after 0 ms: Could not connect to server.'
            );
        }
    };

    Broadcast::extend('failing-reverb', fn () => $failingBroadcaster);
    config([
        'broadcasting.default' => 'failing-reverb',
        'broadcasting.connections.failing-reverb' => ['driver' => 'failing-reverb'],
    ]);
    Broadcast::forgetDrivers();

    $patient = Patient::factory()->create();

    BookingSetting::query()->create([
        'morning_slot_capacity' => 5,
        'evening_slot_capacity' => 5,
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    $response = $this->actingAs($patient, 'patient')->postJson(route('patient.appointments.store'), [
        'appointment_date' => today()->toDateString(),
        'appointment_session' => 'morning',
        'appointment_number' => 1,
    ]);

    $response->assertSuccessful()
        ->assertJsonPath('toast.type', 'success');

    expect(Appointment::query()->whereBelongsTo($patient)->count())->toBe(1);

    foreach ([
        QueueUpdated::class,
        MedicineBookingUpdated::class,
        IntercomMessageSent::class,
        IntercomMessageAcknowledged::class,
    ] as $eventClass) {
        expect(is_subclass_of($eventClass, ShouldRescue::class))->toBeTrue();
    }
});
