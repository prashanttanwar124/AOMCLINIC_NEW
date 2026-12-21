<?php

use App\Events\QueueUpdated;
use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\Category;
use App\Models\Medicine;
use App\Models\MedicineBooking;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Size;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;

test('authenticated users can view today current appointments with queue summary', function () {
    $user = User::factory()->create();
    $today = today()->toDateString();

    $runningPatient = Patient::factory()->create([
        'name' => 'Asha Gupta',
        'phone' => '9876543210',
        'country_calling_code' => '91',
    ]);

    $holdPatient = Patient::factory()->create([
        'name' => 'Ravi Patel',
        'phone' => '9991112233',
        'country_calling_code' => '91',
    ]);

    $runningAppointment = Appointment::factory()->create([
        'patient_id' => $runningPatient->id,
        'appointment_date' => $today,
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
        'on_hold' => false,
        'purpose_of_appointment' => 'Migraine review',
    ]);

    Appointment::factory()->create([
        'patient_id' => $holdPatient->id,
        'appointment_date' => $today,
        'appointment_number' => '2',
        'appointment_order' => 2,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
        'on_hold' => true,
        'hold_order' => 1,
        'purpose_of_appointment' => 'Detailed checkup',
    ]);

    Appointment::factory()->create([
        'appointment_date' => today()->addDay()->toDateString(),
        'appointment_number' => '7',
        'appointment_order' => 7,
        'slot' => Appointment::SLOT_EVENING,
        'status' => 'pending',
    ]);

    $response = $this->actingAs($user)->get(route('booking'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Booking')
            ->where('summary.total', 2)
            ->where('summary.running', 1)
            ->where('summary.onHold', 1)
            ->where('currentAppointmentIds.Morning', $runningAppointment->id)
            ->has('appointments', 2)
            ->where('appointments.0.patientName', 'Asha Gupta')
            ->where('appointments.0.queueStatus', 'running')
            ->where('appointments.1.queueStatus', 'on_hold'));
});

test('admin booking desk honors valid date query parameter and returns that date appointments', function () {
    $user = User::factory()->create();
    $today = today()->toDateString();
    $tomorrow = today()->addDay()->toDateString();

    $todayPatient = Patient::factory()->create(['name' => 'Today Patient']);

    Appointment::factory()->create([
        'patient_id' => $todayPatient->id,
        'appointment_date' => $today,
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    $tomorrowPatient = Patient::factory()->create(['name' => 'Future Patient']);

    Appointment::factory()->create([
        'patient_id' => $tomorrowPatient->id,
        'appointment_date' => $tomorrow,
        'appointment_number' => '2',
        'appointment_order' => 2,
        'slot' => Appointment::SLOT_EVENING,
        'status' => 'pending',
    ]);

    $response = $this->actingAs($user)->get(route('booking', ['date' => $tomorrow]));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Booking')
            ->where('appointmentDate', $tomorrow)
            ->where('today', $today)
            ->has('appointments', 1)
            ->where('appointments.0.patientName', 'Future Patient')
            ->missing('availableDates'));
});

test('invalid date falls back to today', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('booking', ['date' => 'not-a-date']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('appointmentDate', today()->toDateString()));

    $this->actingAs($user)
        ->get(route('booking', ['date' => '2026-02-31']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('appointmentDate', today()->toDateString()));
});

test('admin can save edited clinical details without completing', function () {
    Event::fake([
        QueueUpdated::class,
    ]);

    $user = User::factory()->create();
    $appointmentDate = today()->toDateString();
    $appointment = Appointment::factory()->create([
        'appointment_date' => $appointmentDate,
        'appointment_number' => '5',
        'appointment_order' => 5,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    $response = $this->actingAs($user)->patch(route('booking.update', $appointment), [
        'chief_complaint' => 'Severe migraine since Monday',
        'present_complaint' => 'Throbbing pain',
        'treatment' => 'Mind - anxiety; Head - pain temples',
        'medication_instructions' => 'Take twice daily',
        'medicines' => [
            ['id' => '1473 | 5 | 3', 'label' => 'SL FOR 15 DAYS | 0'],
        ],
        'diagnosis' => 'Tension headache',
        'days_prescription' => 7,
        'amount' => '450.00',
    ]);

    $response->assertRedirect(route('booking', ['date' => $appointmentDate], absolute: false));

    expect($appointment->fresh())
        ->chief_complaint->toBe('Severe migraine since Monday')
        ->present_complaint->toBe('Throbbing pain')
        ->medication_instructions->toBe('Take twice daily')
        ->diagnosis->toBe('Tension headache')
        ->days_prescription->toBe(7)
        ->amount->toBe('450.00')
        ->status->toBe('pending');

    Event::assertDispatched(QueueUpdated::class, function ($event) {
        return $event->session === 'Morning';
    });
});

test('admin can mark an appointment complete which removes it from the queue', function () {
    Event::fake([
        QueueUpdated::class,
    ]);

    $user = User::factory()->create();
    $appointmentDate = today()->toDateString();
    $appointment = Appointment::factory()->create([
        'appointment_date' => $appointmentDate,
        'appointment_number' => '6',
        'appointment_order' => 6,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
        'on_hold' => true,
        'hold_order' => 1,
    ]);

    $response = $this->actingAs($user)->patch(route('booking.update', $appointment), [
        'chief_complaint' => 'Severe headache',
        'present_complaint' => 'Throbbing pain',
        'medication_instructions' => 'Take with warm water',
        'medicines' => [
            ['id' => '1473 | 5 | 3', 'label' => 'SL FOR 15 DAYS | 0'],
        ],
        'amount' => '300.00',
        'treatment' => 'Rest and hydration',
        'complete' => true,
    ]);

    $response->assertRedirect(route('booking', ['date' => $appointmentDate], absolute: false));

    expect($appointment->fresh())
        ->status->toBe('complete')
        ->on_hold->toBeFalse()
        ->hold_order->toBeNull()
        ->treatment->toBe('Rest and hydration')
        ->chief_complaint->toBe('Severe headache')
        ->present_complaint->toBe('Throbbing pain')
        ->medication_instructions->toBe('Take with warm water')
        ->amount->toBe('300.00');

    Event::assertDispatched(QueueUpdated::class, function ($event) {
        return $event->session === 'Morning';
    });
});

test('admin can put an appointment on hold from the current queue', function () {
    Event::fake([
        QueueUpdated::class,
    ]);

    $user = User::factory()->create();
    $appointmentDate = today()->toDateString();
    $appointment = Appointment::factory()->create([
        'appointment_date' => $appointmentDate,
        'appointment_number' => '5',
        'appointment_order' => 5,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
        'on_hold' => false,
    ]);

    $response = $this->actingAs($user)->patch(route('booking.hold.toggle', $appointment), [
        'on_hold' => true,
    ]);

    $response->assertRedirect(route('booking', ['date' => $appointmentDate], absolute: false));

    expect($appointment->fresh())->on_hold->toBeTrue()
        ->and($appointment->fresh()->hold_order)->toBe(1);

    Event::assertDispatched(QueueUpdated::class, function ($event) {
        return $event->session === 'Morning';
    });
});

test('admin can save edited clinical details with medicines array', function () {
    $user = User::factory()->create();
    $appointmentDate = today()->toDateString();
    $appointment = Appointment::factory()->create([
        'appointment_date' => $appointmentDate,
        'appointment_number' => '5',
        'appointment_order' => 5,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    $response = $this->actingAs($user)->patch(route('booking.update', $appointment), [
        'chief_complaint' => 'Severe migraine since Monday',
        'present_complaint' => 'Throbbing pain',
        'treatment' => 'Head - pain migraine right side',
        'medication_instructions' => 'Take twice daily',
        'diagnosis' => 'Tension headache',
        'days_prescription' => 7,
        'amount' => '450.00',
        'medicines' => [
            ['id' => '1473 | 5 | 3', 'label' => 'SL FOR 15 DAYS | 0'],
            ['id' => '1474 | 6 | 4', 'label' => 'Nux Vomica 200C 2 dram | 1'],
        ],
    ]);

    $response->assertRedirect(route('booking', ['date' => $appointmentDate], absolute: false));

    $fresh = $appointment->fresh();
    expect($fresh->medicines)->toBeArray()
        ->toHaveCount(2)
        ->and($fresh->medicines[0]['id'])->toBe('1473 | 5 | 3')
        ->and($fresh->medicines[1]['id'])->toBe('1474 | 6 | 4');
});

test('validation fails when required fields are missing on update', function () {
    $user = User::factory()->create();
    $appointment = Appointment::factory()->create([
        'appointment_date' => today()->toDateString(),
        'status' => 'pending',
    ]);

    $response = $this->actingAs($user)->patch(route('booking.update', $appointment), []);

    $response->assertSessionHasErrors([
        'chief_complaint',
        'present_complaint',
        'treatment',
        'medication_instructions',
        'medicines',
        'amount',
    ]);
});

test('validation fails when required fields are missing on update via json request', function () {
    $user = User::factory()->create();
    $appointment = Appointment::factory()->create([
        'appointment_date' => today()->toDateString(),
        'status' => 'pending',
    ]);

    $response = $this->actingAs($user)->patchJson(route('booking.update', $appointment), []);

    $response->assertStatus(422)
        ->assertJsonValidationErrors([
            'chief_complaint',
            'present_complaint',
            'treatment',
            'medication_instructions',
            'medicines',
            'amount',
        ])
        ->assertJsonPath('errors.treatment.0', 'The rubric chart data field is required.');
});

test('booking desk marks first-time patients as new and returning patients as not new', function () {
    $user = User::factory()->create();
    $today = today()->toDateString();

    $firstTimePatient = Patient::factory()->create(['name' => 'First Visit Patient']);
    $returningPatient = Patient::factory()->create(['name' => 'Returning Patient']);

    // Returning patient has a prior visit
    Appointment::factory()->create([
        'patient_id' => $returningPatient->id,
        'appointment_date' => today()->subDays(5)->toDateString(),
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'complete',
    ]);

    Appointment::factory()->create([
        'patient_id' => $firstTimePatient->id,
        'appointment_date' => $today,
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    Appointment::factory()->create([
        'patient_id' => $returningPatient->id,
        'appointment_date' => $today,
        'appointment_number' => '2',
        'appointment_order' => 2,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
    ]);

    // First-time patient also books an evening appointment later the same day:
    // their first booking (morning) is new, their second booking (evening) is not new.
    Appointment::factory()->create([
        'patient_id' => $firstTimePatient->id,
        'appointment_date' => $today,
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_EVENING,
        'status' => 'pending',
    ]);

    $this->actingAs($user)
        ->get(route('booking'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Booking')
            ->has('appointments', 3)
            ->where('appointments.0.patientName', 'First Visit Patient')
            ->where('appointments.0.isNewPatient', true)
            ->where('appointments.1.patientName', 'Returning Patient')
            ->where('appointments.1.isNewPatient', false)
            ->where('appointments.2.patientName', 'First Visit Patient')
            ->where('appointments.2.isNewPatient', false)
        );
});

test('holding an account holder also holds all active same-session dependents without affecting completed, other-session, or unrelated appointments', function () {
    Event::fake([
        QueueUpdated::class,
    ]);

    $user = User::factory()->create();
    $today = today()->toDateString();

    $parent = Patient::factory()->create(['name' => 'Parent Member']);
    $dependent1 = Patient::factory()->create(['name' => 'Child One', 'parent_id' => $parent->id]);
    $dependent2 = Patient::factory()->create(['name' => 'Child Two', 'parent_id' => $parent->id]);
    $dependentCompleted = Patient::factory()->create(['name' => 'Child Done', 'parent_id' => $parent->id]);
    $dependentEvening = Patient::factory()->create(['name' => 'Child Evening', 'parent_id' => $parent->id]);
    $unrelated = Patient::factory()->create(['name' => 'Unrelated Patient']);

    $parentApt = Appointment::factory()->create([
        'patient_id' => $parent->id,
        'appointment_date' => $today,
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
        'on_hold' => false,
    ]);

    $dep1Apt = Appointment::factory()->create([
        'patient_id' => $dependent1->id,
        'appointment_date' => $today,
        'appointment_number' => '2',
        'appointment_order' => 2,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
        'on_hold' => false,
    ]);

    $dep2Apt = Appointment::factory()->create([
        'patient_id' => $dependent2->id,
        'appointment_date' => $today,
        'appointment_number' => '3',
        'appointment_order' => 3,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
        'on_hold' => false,
    ]);

    $depCompletedApt = Appointment::factory()->create([
        'patient_id' => $dependentCompleted->id,
        'appointment_date' => $today,
        'appointment_number' => '4',
        'appointment_order' => 4,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'complete',
        'on_hold' => false,
    ]);

    $depEveningApt = Appointment::factory()->create([
        'patient_id' => $dependentEvening->id,
        'appointment_date' => $today,
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_EVENING,
        'status' => 'pending',
        'on_hold' => false,
    ]);

    $unrelatedApt = Appointment::factory()->create([
        'patient_id' => $unrelated->id,
        'appointment_date' => $today,
        'appointment_number' => '5',
        'appointment_order' => 5,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
        'on_hold' => false,
    ]);

    $this->actingAs($user)
        ->patchJson(route('booking.hold.toggle', $parentApt), ['on_hold' => true])
        ->assertSuccessful()
        ->assertJsonPath('affectedIds', [$parentApt->id, $dep1Apt->id, $dep2Apt->id]);

    expect($parentApt->fresh()->on_hold)->toBeTrue()
        ->and($dep1Apt->fresh()->on_hold)->toBeTrue()
        ->and($dep2Apt->fresh()->on_hold)->toBeTrue()
        ->and($depCompletedApt->fresh()->on_hold)->toBeFalse()
        ->and($depEveningApt->fresh()->on_hold)->toBeFalse()
        ->and($unrelatedApt->fresh()->on_hold)->toBeFalse();

    // Unholding a dependent returns the entire held family group in that session to queue
    $this->actingAs($user)
        ->patchJson(route('booking.hold.toggle', $dep1Apt), ['on_hold' => false])
        ->assertSuccessful()
        ->assertJsonPath('affectedIds', [$dep1Apt->id, $parentApt->id, $dep2Apt->id]);

    expect($parentApt->fresh()->on_hold)->toBeFalse()
        ->and($dep1Apt->fresh()->on_hold)->toBeFalse()
        ->and($dep2Apt->fresh()->on_hold)->toBeFalse();
});

test('holding a dependent also holds the account holder and sibling dependents in the same session', function () {
    $user = User::factory()->create();
    $today = today()->toDateString();

    $parent = Patient::factory()->create(['name' => 'Account Holder']);
    $dependent1 = Patient::factory()->create(['name' => 'First Dependent', 'parent_id' => $parent->id]);
    $dependent2 = Patient::factory()->create(['name' => 'Second Dependent', 'parent_id' => $parent->id]);

    $parentApt = Appointment::factory()->create([
        'patient_id' => $parent->id,
        'appointment_date' => $today,
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
        'on_hold' => false,
    ]);

    $dep1Apt = Appointment::factory()->create([
        'patient_id' => $dependent1->id,
        'appointment_date' => $today,
        'appointment_number' => '2',
        'appointment_order' => 2,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
        'on_hold' => false,
    ]);

    $dep2Apt = Appointment::factory()->create([
        'patient_id' => $dependent2->id,
        'appointment_date' => $today,
        'appointment_number' => '3',
        'appointment_order' => 3,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
        'on_hold' => false,
    ]);

    $this->actingAs($user)
        ->patchJson(route('booking.hold.toggle', $dep2Apt), ['on_hold' => true])
        ->assertSuccessful()
        ->assertJsonPath('affectedIds', [$dep2Apt->id, $parentApt->id, $dep1Apt->id]);

    expect($dep2Apt->fresh()->on_hold)->toBeTrue()
        ->and($dep2Apt->fresh()->hold_order)->toBe(1)
        ->and($parentApt->fresh()->on_hold)->toBeTrue()
        ->and($parentApt->fresh()->hold_order)->toBe(2)
        ->and($dep1Apt->fresh()->on_hold)->toBeTrue()
        ->and($dep1Apt->fresh()->hold_order)->toBe(3);
});

test('partial vitals update preserves omitted nurse-recorded vitals and coalesces null days_prescription', function () {
    $user = User::factory()->create();
    $appointment = Appointment::factory()->withVitals([
        'temperature' => '98.4',
        'weight' => '72',
        'blood_pressure' => '120/80',
        'pulse_rate' => '76',
        'spo2' => '99',
        'medical_history' => ['Diabetes', 'Others'],
        'medical_history_other' => 'Dust allergy',
        'notes' => 'Nurse intake complete',
    ])->create([
        'appointment_date' => today()->toDateString(),
        'status' => 'pending',
    ]);

    // Doctor submits only temperature and notes (omitting weight, BP, pulse, spo2, medical_history) and null days_prescription
    $this->actingAs($user)
        ->patch(route('booking.update', $appointment), [
            'chief_complaint' => 'Persistent cough',
            'present_complaint' => 'Dry cough at night',
            'treatment' => 'Cough - dry - night',
            'medication_instructions' => 'Take 4 pills twice daily',
            'medicines' => [
                ['id' => '1473 | 5 | 3', 'label' => 'SL FOR 15 DAYS | 0'],
            ],
            'days_prescription' => null,
            'amount' => '350.00',
            'temperature' => '99.2',
            'notes' => 'Doctor follow-up note',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $vital = $appointment->fresh('vital')->vital;

    expect($appointment->fresh()->days_prescription)->toBe(0)
        ->and($vital->temperature)->toBe('99.2')
        ->and($vital->notes)->toBe('Doctor follow-up note')
        ->and($vital->weight)->toBe('72')
        ->and($vital->blood_pressure)->toBe('120/80')
        ->and($vital->pulse_rate)->toBe('76')
        ->and($vital->spo2)->toBe('99')
        ->and($vital->medical_history)->toBe(['Diabetes', 'Others'])
        ->and($vital->medical_history_other)->toBe('Dust allergy');
});

test('updating medicines on an already dispensed appointment reconciles medicine stock deltas atomically', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create(['name' => '30C']);
    $size = Size::factory()->create(['name' => '2 dram']);
    $medA = Medicine::factory()->create(['name' => 'ACONITE']);
    $medB = Medicine::factory()->create(['name' => 'BELLADONNA']);

    $stockA = MedicineStock::factory()->create([
        'medicine_id' => $medA->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => 8,
    ]);
    $stockB = MedicineStock::factory()->create([
        'medicine_id' => $medB->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => 10,
    ]);

    $idA = "{$medA->id} | {$category->id} | {$size->id}";
    $idB = "{$medB->id} | {$category->id} | {$size->id}";

    $appointment = Appointment::factory()->create([
        'appointment_date' => today()->toDateString(),
        'status' => 'complete',
        'medicine_status' => true,
        'medicines' => [
            ['id' => $idA, 'label' => 'ACONITE | 30C | 2 dram', 'quantity' => 2],
        ],
    ]);

    // Replace A (qty 2) with B (qty 3): A restores 8 -> 10, B deducts 10 -> 7
    $this->actingAs($user)
        ->patch(route('booking.update', $appointment), [
            'chief_complaint' => 'Fever',
            'present_complaint' => 'High fever',
            'treatment' => 'Fever - intense heat',
            'medication_instructions' => 'Take 4 pills thrice daily',
            'medicines' => [
                ['id' => $idB, 'label' => 'BELLADONNA | 30C | 2 dram', 'quantity' => 3],
            ],
            'amount' => '400.00',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($stockA->fresh()->quantity)->toBe(10)
        ->and($stockB->fresh()->quantity)->toBe(7);

    // Increasing B beyond available stock deducts cleanly into negative stock (7 - (50 - 3) = -40)
    $this->actingAs($user)
        ->patch(route('booking.update', $appointment), [
            'chief_complaint' => 'Fever',
            'present_complaint' => 'High fever',
            'treatment' => 'Fever - intense heat',
            'medication_instructions' => 'Take 4 pills thrice daily',
            'medicines' => [
                ['id' => $idB, 'label' => 'BELLADONNA | 30C | 2 dram', 'quantity' => 50],
            ],
            'amount' => '400.00',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($stockB->fresh()->quantity)->toBe(-40);
});

test('appointment update enforces 255 char max on varchar columns while allowing long text columns and requires manage patients permission', function () {
    $staff = User::factory()->create();
    $appointment = Appointment::factory()->create([
        'appointment_date' => today()->toDateString(),
        'status' => 'pending',
    ]);

    // VARCHAR(255) column > 255 chars fails validation
    $this->actingAs($staff)
        ->patchJson(route('booking.update', $appointment), [
            'chief_complaint' => str_repeat('a', 400),
            'present_complaint' => str_repeat('b', 400),
            'treatment' => str_repeat('t', 400),
            'medication_instructions' => str_repeat('c', 260),
            'past_history' => str_repeat('d', 260),
            'medicines' => [
                ['id' => '1473 | 5 | 3', 'label' => 'SL FOR 15 DAYS | 0'],
            ],
            'amount' => '300.00',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['medication_instructions', 'past_history'])
        ->assertJsonMissingValidationErrors(['chief_complaint', 'present_complaint', 'treatment']);

    // User without manage patients permission is forbidden
    $noManagePatients = User::factory()->withoutRoles()->create();
    $noManagePatients->givePermissionTo(Permission::findOrCreate('access admin panel', 'web'));

    $this->actingAs($noManagePatients)
        ->patchJson(route('booking.update', $appointment), [
            'chief_complaint' => 'Test',
            'present_complaint' => 'Test',
            'medication_instructions' => 'Test',
            'medicines' => [
                ['id' => '1473 | 5 | 3', 'label' => 'SL FOR 15 DAYS | 0'],
            ],
            'amount' => '100.00',
        ])
        ->assertForbidden();
});

test('booking desk exposes pending medicine requests across all dates, cross-queue patient ids, and eager props on tab=medicines', function () {
    $staff = User::factory()->create();
    $patientOld = Patient::factory()->create(['name' => 'Yesterday Requester']);
    $patientToday = Patient::factory()->create(['name' => 'Today Requester']);
    $patientCompleted = Patient::factory()->create(['name' => 'Completed Requester']);

    // Pending medicine booking created 2 days ago (must still appear — not day-by-day!)
    $oldPending = MedicineBooking::factory()->courier()->create([
        'patient_id' => $patientOld->id,
        'status' => MedicineBooking::STATUS_PENDING,
        'created_at' => now()->subHours(36),
        'updated_at' => now()->subHours(36),
    ]);

    // Pending medicine booking created today
    $todayPending = MedicineBooking::factory()->create([
        'patient_id' => $patientToday->id,
        'status' => MedicineBooking::STATUS_PENDING,
        'created_at' => now()->subHours(2),
        'updated_at' => now()->subHours(2),
    ]);

    // Non-pending booking must be excluded from the live pending queue
    MedicineBooking::factory()->completed()->create([
        'patient_id' => $patientCompleted->id,
    ]);

    // Default Booking Desk visit provides count + cross-queue IDs and defers medicineBookings
    $this->actingAs($staff)
        ->get(route('booking'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Booking')
            ->where('initialTab', null)
            ->where('pendingMedicineBookingsCount', 2)
            ->where('pendingMedicineBookingPatientIds', fn ($ids) => collect($ids)->sort()->values()->all() === collect([$patientOld->id, $patientToday->id])->sort()->values()->all())
            ->missing('medicineBookings')
        );

    // Direct visit to /booking?tab=medicines eagerly hydrates medicineBookings ordered oldest-first
    $this->actingAs($staff)
        ->get(route('booking', ['tab' => 'medicines']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Booking')
            ->where('initialTab', 'medicines')
            ->where('pendingMedicineBookingsCount', 2)
            ->has('medicineBookings', 2)
            ->where('medicineBookings.0.id', $oldPending->id)
            ->where('medicineBookings.0.isOverdue24h', true)
            ->where('medicineBookings.1.id', $todayPending->id)
            ->where('medicineBookings.1.isOverdue24h', false)
        );
});

test('list pages omit heavy clinical blobs and lazy-loaded details endpoint returns full appointment history up to 15 visits including target visit', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Lazy Loaded Patient']);
    $today = BookingSetting::clinicToday();

    // Create 17 past appointments + 1 today appointment
    $oldest = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today->subDays(40)->toDateString(),
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'complete',
        'chief_complaint' => 'Oldest visit complaint',
    ]);

    for ($i = 1; $i <= 16; $i++) {
        Appointment::factory()->create([
            'patient_id' => $patient->id,
            'appointment_date' => $today->subDays(20 - $i)->toDateString(),
            'appointment_number' => (string) ($i + 1),
            'appointment_order' => $i + 1,
            'slot' => Appointment::SLOT_MORNING,
            'status' => 'complete',
            'chief_complaint' => "Visit #{$i}",
        ]);
    }

    $todayAppointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today->toDateString(),
        'appointment_number' => '5',
        'appointment_order' => 5,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
        'chief_complaint' => 'Today headache',
        'diagnosis' => 'Migraine',
    ]);

    // 1. Guest cannot hit the lazy details endpoint
    $this->getJson(route('admin.appointments.details', $todayAppointment))
        ->assertUnauthorized();

    // 2. Booking Desk, All Appointments, and Patients omit heavy history/editable/details payloads
    $this->actingAs($staff)
        ->get(route('booking'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Booking')
            ->has('appointments', 1)
            ->where('appointments.0.id', $todayAppointment->id)
            ->where('appointments.0.isNewPatient', false)
            ->missing('appointments.0.history')
            ->missing('appointments.0.editable')
            ->missing('appointments.0.details')
        );

    $this->actingAs($staff)
        ->get(route('admin.appointments'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Appointments')
            ->where('appointments.data.0.id', $todayAppointment->id)
            ->missing('appointments.data.0.history')
            ->missing('appointments.data.0.editable')
            ->missing('appointments.data.0.details')
        );

    $this->actingAs($staff)
        ->get(route('admin.patients'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Patients')
            ->where('patients.data.0.id', $patient->id)
            ->missing('patients.data.0.appointments.0.history')
            ->missing('patients.data.0.appointments.0.editable')
            ->missing('patients.data.0.appointments.0.details')
        );

    // 3. Authorized staff fetches full details + up to 15 history entries on open
    $todayDetails = $this->actingAs($staff)
        ->getJson(route('admin.appointments.details', $todayAppointment))
        ->assertOk()
        ->assertJsonPath('appointment.id', $todayAppointment->id)
        ->assertJsonPath('appointment.editable.chief_complaint', 'Today headache')
        ->assertJsonPath('appointment.details.diagnosisNotes', 'Migraine')
        ->assertJsonCount(15, 'appointment.history');

    expect($todayDetails->json('appointment.history.0.id'))->toBe($todayAppointment->id);

    // 4. Opening an older visit outside the latest 15 still includes that target visit first in history
    $oldestDetails = $this->actingAs($staff)
        ->getJson(route('admin.appointments.details', $oldest))
        ->assertOk()
        ->assertJsonPath('appointment.id', $oldest->id)
        ->assertJsonPath('appointment.editable.chief_complaint', 'Oldest visit complaint')
        ->assertJsonCount(15, 'appointment.history');

    expect($oldestDetails->json('appointment.history.0.id'))->toBe($oldest->id);
});
