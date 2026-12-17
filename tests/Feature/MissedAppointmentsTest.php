<?php

use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\MedicineBooking;
use App\Models\MissedAppointment;
use App\Models\Patient;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('nightly cleanup archives pending and on-hold appointments into missed_appointments before deleting them', function () {
    $today = BookingSetting::clinicToday();
    $patientA = Patient::factory()->create(['name' => 'Rohan Kale', 'phone' => '9876501111']);
    $patientB = Patient::factory()->create(['name' => 'Meena Nair', 'phone' => '9876502222']);

    $pendingApt = Appointment::factory()->create([
        'patient_id' => $patientA->id,
        'appointment_date' => $today->toDateString(),
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 4,
        'appointment_number' => '4',
        'status' => 'pending',
        'on_hold' => false,
        'purpose_of_appointment' => 'Seasonal cold',
    ]);

    $holdApt = Appointment::factory()->create([
        'patient_id' => $patientB->id,
        'appointment_date' => $today->toDateString(),
        'slot' => Appointment::SLOT_EVENING,
        'appointment_order' => 7,
        'appointment_number' => '7',
        'status' => 'pending',
        'on_hold' => true,
    ]);

    $completedApt = Appointment::factory()->create([
        'patient_id' => $patientA->id,
        'appointment_date' => $today->toDateString(),
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 1,
        'appointment_number' => '1',
        'status' => 'complete',
        'on_hold' => false,
    ]);

    $futureApt = Appointment::factory()->create([
        'patient_id' => $patientB->id,
        'appointment_date' => $today->addDay()->toDateString(),
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 2,
        'appointment_number' => '2',
        'status' => 'pending',
        'on_hold' => false,
    ]);

    $this->artisan('appointments:cleanup-uncompleted')->assertSuccessful();

    expect(Appointment::query()->find($pendingApt->id))->toBeNull()
        ->and(Appointment::query()->find($holdApt->id))->toBeNull()
        ->and(Appointment::query()->find($completedApt->id))->not->toBeNull()
        ->and(Appointment::query()->find($futureApt->id))->not->toBeNull()
        ->and(MissedAppointment::query()->count())->toBe(2);

    $archivedPending = MissedAppointment::query()->where('original_appointment_id', $pendingApt->id)->firstOrFail();
    $archivedHold = MissedAppointment::query()->where('original_appointment_id', $holdApt->id)->firstOrFail();

    expect($archivedPending->patient_name)->toBe('Rohan Kale')
        ->and($archivedPending->last_status)->toBe(MissedAppointment::STATUS_PENDING)
        ->and($archivedPending->source)->toBe(MissedAppointment::SOURCE_NIGHTLY_CLEANUP)
        ->and($archivedPending->purpose_of_appointment)->toBe('Seasonal cold')
        ->and($archivedHold->patient_name)->toBe('Meena Nair')
        ->and($archivedHold->last_status)->toBe(MissedAppointment::STATUS_ON_HOLD)
        ->and($archivedHold->source)->toBe(MissedAppointment::SOURCE_NIGHTLY_CLEANUP);
});

test('staff deleting an appointment archives it into missed_appointments with staff audit info', function () {
    $staff = User::factory()->create(['name' => 'Reception Desk']);
    $patient = Patient::factory()->create(['name' => 'Deepak More', 'phone' => '9876503333']);
    $today = BookingSetting::clinicToday();

    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today->toDateString(),
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 5,
        'appointment_number' => '5',
        'status' => 'pending',
        'on_hold' => false,
    ]);

    $this->actingAs($staff)
        ->delete(route('admin.appointments.destroy', $appointment))
        ->assertRedirect();

    expect(Appointment::query()->find($appointment->id))->toBeNull();

    $archived = MissedAppointment::query()->where('original_appointment_id', $appointment->id)->firstOrFail();

    expect($archived->patient_id)->toBe($patient->id)
        ->and($archived->patient_name)->toBe('Deepak More')
        ->and($archived->source)->toBe(MissedAppointment::SOURCE_STAFF_DELETED)
        ->and($archived->deleted_by_user_id)->toBe($staff->id)
        ->and($archived->last_status)->toBe(MissedAppointment::STATUS_PENDING);
});

test('admin can view missed appointments page, toggle red badge and online booking block, and remove log entries', function () {
    $this->get(route('admin.missed-appointments'))
        ->assertRedirect(route('login'));

    $admin = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Anjali Shah', 'phone' => '9876504444']);
    $today = BookingSetting::clinicToday();

    $missedOne = MissedAppointment::factory()->create([
        'patient_id' => $patient->id,
        'patient_name' => $patient->name,
        'patient_phone' => $patient->effectivePhone(),
        'appointment_date' => $today->toDateString(),
        'slot' => Appointment::SLOT_MORNING,
        'last_status' => MissedAppointment::STATUS_PENDING,
        'source' => MissedAppointment::SOURCE_NIGHTLY_CLEANUP,
    ]);

    MissedAppointment::factory()->create([
        'patient_id' => $patient->id,
        'patient_name' => $patient->name,
        'patient_phone' => $patient->effectivePhone(),
        'appointment_date' => $today->subDay()->toDateString(),
        'slot' => Appointment::SLOT_EVENING,
        'last_status' => MissedAppointment::STATUS_ON_HOLD,
        'source' => MissedAppointment::SOURCE_STAFF_DELETED,
        'deleted_by_user_id' => $admin->id,
    ]);

    // Turn Red Badge ON and Online Booking Block ON
    $this->actingAs($admin)
        ->patch(route('admin.missed-appointments.patient-controls', $patient), [
            'no_show_flagged' => true,
            'booking_blocked' => true,
            'booking_blocked_reason' => 'Missed 2 visits without notice',
        ])
        ->assertRedirect();

    $fresh = $patient->fresh();
    expect($fresh->no_show_flagged)->toBeTrue()
        ->and($fresh->booking_blocked)->toBeTrue()
        ->and($fresh->booking_blocked_reason)->toBe('Missed 2 visits without notice')
        ->and($fresh->no_show_flagged_at)->not->toBeNull()
        ->and($fresh->booking_blocked_at)->not->toBeNull();

    // Missed Appointments page shows log & summary
    $this->actingAs($admin)
        ->get(route('admin.missed-appointments'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/MissedAppointments')
            ->where('summary.total', 2)
            ->where('summary.nightlyCleanup', 1)
            ->where('summary.staffDeleted', 1)
            ->where('summary.flaggedPatients', 1)
            ->where('summary.blockedPatients', 1)
            ->where('records.data.0.patientName', 'Anjali Shah')
            ->where('records.data.0.totalMissedCount', 2)
            ->where('records.data.0.noShowFlagged', true)
            ->where('records.data.0.bookingBlocked', true)
        );

    // Patients tab shows repeat count and active toggles
    $this->actingAs($admin)
        ->get(route('admin.missed-appointments', ['tab' => 'patients', 'patient_filter' => 'blocked']))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'patients')
            ->where('patients.data.0.id', $patient->id)
            ->where('patients.data.0.totalMissedCount', 2)
            ->where('patients.data.0.noShowFlagged', true)
            ->where('patients.data.0.bookingBlocked', true)
        );

    // Flags propagate to Booking Desk, All Appointments, and Patients Registry
    $todayApt = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today->toDateString(),
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 1,
        'appointment_number' => '1',
        'status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->get(route('booking'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('appointments.0.id', $todayApt->id)
            ->where('appointments.0.noShowFlagged', true)
            ->where('appointments.0.bookingBlocked', true)
            ->where('appointments.0.missedAppointmentsCount', 2)
        );

    $this->actingAs($admin)
        ->get(route('admin.appointments'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('appointments.data.0.noShowFlagged', true)
            ->where('appointments.data.0.bookingBlocked', true)
        );

    $this->actingAs($admin)
        ->get(route('admin.patients', ['id' => $patient->id]))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('patients.data.0.noShowFlagged', true)
            ->where('patients.data.0.bookingBlocked', true)
            ->where('patients.data.0.missedAppointmentsCount', 2)
        );

    // Turning OFF clears timestamps & block reason cleanly
    $this->actingAs($admin)
        ->patch(route('admin.missed-appointments.patient-controls', $patient), [
            'no_show_flagged' => false,
            'booking_blocked' => false,
        ])
        ->assertRedirect();

    $cleared = $patient->fresh();
    expect($cleared->no_show_flagged)->toBeFalse()
        ->and($cleared->booking_blocked)->toBeFalse()
        ->and($cleared->booking_blocked_reason)->toBeNull()
        ->and($cleared->no_show_flagged_at)->toBeNull()
        ->and($cleared->booking_blocked_at)->toBeNull();

    // Admin can delete a single log entry
    $this->actingAs($admin)
        ->delete(route('admin.missed-appointments.destroy', $missedOne))
        ->assertRedirect();

    expect(MissedAppointment::query()->find($missedOne->id))->toBeNull();
});

test('blocked patient cannot book online via patient portal until admin turns block off', function () {
    $admin = User::factory()->create();
    $patient = Patient::factory()->create([
        'name' => 'Blocked Patient',
        'phone' => '9876505555',
        'booking_blocked' => true,
        'booking_blocked_reason' => 'Please call clinic desk to book.',
    ]);

    BookingSetting::query()->updateOrCreate([], [
        'booking_enabled' => true,
        'max_days_advance' => 2,
        'morning_token_limit' => 30,
        'evening_token_limit' => 30,
    ]);

    $tomorrow = BookingSetting::clinicToday()->addDay()->toDateString();

    // Patient booking screen exposes blocked state
    $this->actingAs($patient, 'patient')
        ->get(route('patient.appointments.create'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('bookablePatients.0.id', $patient->id)
            ->where('bookablePatients.0.booking_blocked', true)
            ->where('bookablePatients.0.booking_blocked_reason', 'Please call clinic desk to book.')
        );

    // Server enforces block on store
    $this->actingAs($patient, 'patient')
        ->postJson(route('patient.appointments.store'), [
            'patient_id' => $patient->id,
            'appointment_date' => $tomorrow,
            'appointment_session' => 'morning',
            'appointment_number' => 1,
            'reason_for_visit' => 'Follow up',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['patient_id']);

    expect(Appointment::query()->where('patient_id', $patient->id)->count())->toBe(0);

    // Admin turns block OFF → patient can now book cleanly
    $this->actingAs($admin)
        ->patch(route('admin.missed-appointments.patient-controls', $patient), [
            'booking_blocked' => false,
        ])
        ->assertRedirect();

    $this->actingAs($patient, 'patient')
        ->postJson(route('patient.appointments.store'), [
            'patient_id' => $patient->id,
            'appointment_date' => $tomorrow,
            'appointment_session' => 'morning',
            'appointment_number' => 1,
            'reason_for_visit' => 'Follow up',
        ])
        ->assertSuccessful();

    expect(Appointment::query()->where('patient_id', $patient->id)->count())->toBe(1);
});

test('blocking any family member restricts the entire family account across all dependents for both appointments and medicine bookings', function () {
    $admin = User::factory()->create();

    $parent = Patient::factory()->create([
        'name' => 'Rajesh Verma',
        'phone' => '9876506666',
    ]);

    $dependentOne = Patient::factory()->create([
        'name' => 'Priya Verma',
        'parent_id' => $parent->id,
        'phone' => null,
    ]);

    $dependentTwo = Patient::factory()->create([
        'name' => 'Aarav Verma',
        'parent_id' => $parent->id,
        'phone' => null,
    ]);

    BookingSetting::query()->updateOrCreate([], [
        'booking_enabled' => true,
        'max_days_advance' => 2,
        'morning_token_limit' => 30,
        'evening_token_limit' => 30,
    ]);

    $tomorrow = BookingSetting::clinicToday()->addDay()->toDateString();

    // Admin blocks via a dependent — cascades to primary holder and all sibling dependents
    $this->actingAs($admin)
        ->patch(route('admin.missed-appointments.patient-controls', $dependentOne), [
            'booking_blocked' => true,
            'booking_blocked_reason' => 'Repeated no-shows on this family account.',
        ])
        ->assertRedirect();

    expect($parent->fresh()->booking_blocked)->toBeTrue()
        ->and($dependentOne->fresh()->booking_blocked)->toBeTrue()
        ->and($dependentTwo->fresh()->booking_blocked)->toBeTrue();

    // Even a newly added dependent under the blocked parent is automatically restricted
    $newDependent = Patient::factory()->create([
        'name' => 'Diya Verma',
        'parent_id' => $parent->id,
        'phone' => null,
        'booking_blocked' => false,
    ]);

    expect($newDependent->isFamilyBookingBlocked())->toBeTrue();

    // Admin patient search (used by admin Book Appointment & Book Medicine) exposes family block & red flag info
    $this->actingAs($admin)
        ->getJson(route('admin.patients.search', ['query' => '#'.$parent->id]))
        ->assertSuccessful()
        ->assertJsonPath('0.id', $parent->id)
        ->assertJsonPath('0.booking_blocked', true)
        ->assertJsonPath('0.booking_blocked_reason', 'Repeated no-shows on this family account.')
        ->assertJsonPath('0.children.0.booking_blocked', true);

    // Dashboard, Book Appointment, and Book Medicine all expose accountBookingBlocked = true
    $this->actingAs($parent, 'patient')
        ->get(route('patient.dashboard'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('accountBookingBlocked', true)
            ->where('accountBookingBlockedReason', 'Repeated no-shows on this family account.')
        );

    $this->actingAs($parent, 'patient')
        ->get(route('patient.appointments.create'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('accountBookingBlocked', true)
        );

    $this->actingAs($parent, 'patient')
        ->get(route('patient.medicines.index'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('accountBookingBlocked', true)
        );

    // Primary account holder cannot book appointment using a dependent (including newly added dependent)
    $this->actingAs($parent, 'patient')
        ->postJson(route('patient.appointments.store'), [
            'patient_id' => $newDependent->id,
            'appointment_date' => $tomorrow,
            'appointment_session' => 'morning',
            'appointment_number' => 1,
            'reason_for_visit' => 'Follow up',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['patient_id']);

    // Primary account holder cannot book medicine for self or any dependent
    $this->actingAs($parent, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $parent->id,
            'fulfillment_type' => MedicineBooking::FULFILLMENT_PICKUP,
            'improvement_percentage' => 50,
            'requested_days' => 15,
            'complaints' => 'Refill',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['patient_id']);

    $this->actingAs($parent, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $dependentTwo->id,
            'fulfillment_type' => MedicineBooking::FULFILLMENT_PICKUP,
            'improvement_percentage' => 60,
            'requested_days' => 15,
            'complaints' => 'Refill for child',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['patient_id']);

    expect(Appointment::query()->whereIn('patient_id', $parent->familyMemberIds())->count())->toBe(0)
        ->and(MedicineBooking::query()->whereIn('patient_id', $parent->familyMemberIds())->count())->toBe(0);

    // Unblocking the primary holder unblocks the entire family for both appointments and medicines
    $this->actingAs($admin)
        ->patch(route('admin.missed-appointments.patient-controls', $parent), [
            'booking_blocked' => false,
        ])
        ->assertRedirect();

    expect($parent->fresh()->booking_blocked)->toBeFalse()
        ->and($dependentOne->fresh()->booking_blocked)->toBeFalse()
        ->and($dependentTwo->fresh()->booking_blocked)->toBeFalse();

    $this->actingAs($parent, 'patient')
        ->postJson(route('patient.appointments.store'), [
            'patient_id' => $dependentTwo->id,
            'appointment_date' => $tomorrow,
            'appointment_session' => 'morning',
            'appointment_number' => 1,
            'reason_for_visit' => 'Follow up',
        ])
        ->assertSuccessful();

    $this->actingAs($parent, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $dependentOne->id,
            'fulfillment_type' => MedicineBooking::FULFILLMENT_PICKUP,
            'improvement_percentage' => 70,
            'requested_days' => 15,
            'complaints' => 'Repeat medicine',
        ])
        ->assertSuccessful();

    expect(Appointment::query()->where('patient_id', $dependentTwo->id)->count())->toBe(1)
        ->and(MedicineBooking::query()->where('patient_id', $dependentOne->id)->count())->toBe(1);
});

test('completed appointments require today daily 4-digit admin PIN to delete and are skipped from missed appointments', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Durvesh Suru']);

    $settings = BookingSetting::ensureTodayDeletePin();
    $validPin = (string) $settings->completed_appointment_delete_pin;
    $wrongPin = $validPin === '9999' ? '1111' : '9999';

    $completed = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => BookingSetting::clinicToday()->toDateString(),
        'appointment_number' => '57',
        'appointment_order' => 57,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'complete',
        'on_hold' => false,
    ]);

    // Missing PIN is blocked
    $this->actingAs($staff)
        ->deleteJson(route('admin.appointments.destroy', $completed))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['delete_pin']);

    expect(Appointment::query()->find($completed->id))->not->toBeNull();

    // Incorrect PIN is blocked
    $this->actingAs($staff)
        ->deleteJson(route('admin.appointments.destroy', $completed), [
            'delete_pin' => $wrongPin,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['delete_pin']);

    expect(Appointment::query()->find($completed->id))->not->toBeNull();

    // Valid PIN deletes completed appointment WITHOUT archiving into missed_appointments
    $this->actingAs($staff)
        ->deleteJson(route('admin.appointments.destroy', $completed), [
            'delete_pin' => $validPin,
        ])
        ->assertSuccessful();

    expect(Appointment::query()->find($completed->id))->toBeNull()
        ->and(MissedAppointment::query()->where('original_appointment_id', $completed->id)->exists())->toBeFalse();

    // Pending / On Hold appointments still delete without PIN and archive into missed_appointments
    $onHold = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => BookingSetting::clinicToday()->toDateString(),
        'appointment_number' => '58',
        'appointment_order' => 58,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
        'on_hold' => true,
    ]);

    $this->actingAs($staff)
        ->deleteJson(route('admin.appointments.destroy', $onHold))
        ->assertSuccessful();

    $archived = MissedAppointment::query()->where('original_appointment_id', $onHold->id)->first();
    expect($archived)->not->toBeNull()
        ->and($archived->last_status)->toBe(MissedAppointment::STATUS_ON_HOLD)
        ->and($archived->source)->toBe(MissedAppointment::SOURCE_STAFF_DELETED);
});
