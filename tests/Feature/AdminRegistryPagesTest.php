<?php

use App\Events\QueueUpdated;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

test('authenticated staff can view the patients registry with dependents and appointment history', function () {
    $user = User::factory()->create();

    $patient = Patient::factory()->create([
        'name' => 'Asha Gupta',
        'phone' => '9876543210',
        'country_calling_code' => '91',
    ]);

    $child = Patient::factory()->create([
        'name' => 'Ira Gupta',
        'parent_id' => $patient->id,
    ]);

    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => '2026-06-01',
        'appointment_number' => '12',
        'appointment_order' => 12,
        'appointment_type' => 'Follow Up',
    ]);

    $this->actingAs($user)
        ->get(route('admin.patients'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Patients')
            ->has('patients.data', 2)
            ->where('patients.data.0.name', 'Asha Gupta')
            ->where('patients.data.0.children.0.name', 'Ira Gupta')
            ->where('patients.data.0.appointments.0.appointmentNumber', '12')
            ->where('patients.data.0.appointments.0.appointmentType', 'Follow Up')
            ->where('filters.search', null));
});

test('authenticated staff can search the appointments ledger by patient name', function () {
    $user = User::factory()->create();

    $matchingPatient = Patient::factory()->create(['name' => 'Ravi Patel']);
    $otherPatient = Patient::factory()->create(['name' => 'Meera Shah']);

    Appointment::factory()->create([
        'patient_id' => $matchingPatient->id,
        'appointment_date' => '2026-06-03',
        'appointment_number' => '7',
        'appointment_order' => 7,
        'appointment_type' => 'New',
    ]);

    Appointment::factory()->create([
        'patient_id' => $otherPatient->id,
        'appointment_date' => '2026-06-02',
        'appointment_number' => '8',
        'appointment_order' => 8,
        'appointment_type' => 'Follow Up',
    ]);

    $this->actingAs($user)
        ->get(route('admin.appointments', ['search' => 'Ravi']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Appointments')
            ->has('appointments.data', 1)
            ->where('appointments.data.0.patientName', 'Ravi Patel')
            ->where('appointments.data.0.appointmentNumber', '7')
            ->where('filters.search', 'Ravi'));
});

test('authenticated staff can filter the appointments ledger by date range, date preset, status, session, visit type, payment mode, and pharmacy status', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('admin', 'web'));

    $patientA = Patient::factory()->create(['name' => 'Aarav Mehta']);
    $patientB = Patient::factory()->create(['name' => 'Nisha Kapoor']);
    $patientC = Patient::factory()->create(['name' => 'Suresh Iyer']);

    Appointment::factory()->create([
        'patient_id' => $patientA->id,
        'appointment_date' => today()->toDateString(),
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '1',
        'appointment_order' => 1,
        'appointment_type' => 'New',
        'status' => 'complete',
        'on_hold' => false,
        'amount' => 500,
        'payment_type' => 'UPI',
        'medicine_status' => true,
        'diagnosis' => 'Migraine',
    ]);

    Appointment::factory()->create([
        'patient_id' => $patientB->id,
        'appointment_date' => today()->subDays(5)->toDateString(),
        'slot' => Appointment::SLOT_EVENING,
        'appointment_number' => '2',
        'appointment_order' => 2,
        'appointment_type' => 'Follow Up',
        'status' => 'pending',
        'on_hold' => true,
        'amount' => 0,
        'medicine_status' => false,
    ]);

    Appointment::factory()->create([
        'patient_id' => $patientC->id,
        'appointment_date' => '2026-01-15',
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '3',
        'appointment_order' => 3,
        'appointment_type' => 'New',
        'status' => 'pending',
        'on_hold' => false,
        'amount' => 300,
        'payment_type' => 'Cash',
        'medicine_status' => false,
    ]);

    $this->actingAs($user)
        ->get(route('admin.appointments', [
            'date_preset' => 'today',
            'status' => 'complete',
            'session' => 'Morning',
            'appointment_type' => 'New',
            'payment_type' => 'UPI',
            'medicine_status' => 'dispatched',
        ]))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Appointments')
            ->has('appointments.data', 1)
            ->where('appointments.data.0.patientName', 'Aarav Mehta')
            ->where('appointments.data.0.paymentType', 'UPI')
            ->where('appointments.data.0.medicineStatus', true)
            ->where('appointments.data.0.diagnosis', 'Migraine')
            ->where('summary.total', 1)
            ->where('summary.complete', 1)
            ->where('summary.revenue', 500));

    $this->actingAs($user)
        ->get(route('admin.appointments', [
            'date_from' => '2026-01-01',
            'date_to' => '2026-01-31',
        ]))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Appointments')
            ->has('appointments.data', 1)
            ->where('appointments.data.0.patientName', 'Suresh Iyer')
            ->where('filters.date_from', '2026-01-01')
            ->where('filters.date_to', '2026-01-31'));

    $this->actingAs($user)
        ->get(route('admin.appointments', [
            'status' => 'on_hold',
            'payment_type' => 'unpaid',
            'medicine_status' => 'pending',
        ]))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Appointments')
            ->has('appointments.data', 1)
            ->where('appointments.data.0.patientName', 'Nisha Kapoor')
            ->where('summary.on_hold', 1));
});

test('authenticated staff can search patients by partial phone number, last name, or any mix of name and phone', function (string $searchQuery, string $expectedName) {
    $user = User::factory()->create();

    Patient::factory()->create([
        'name' => 'Prashant Kumar Tanwar',
        'phone' => '9876543210',
        'country_calling_code' => '91',
        'email' => 'prashant@example.com',
    ]);

    Patient::factory()->create([
        'name' => 'Rohan Tanwar',
        'phone' => '9123456789',
        'country_calling_code' => '91',
        'email' => 'rohan@example.com',
    ]);

    Patient::factory()->create([
        'name' => 'Meera Sharma',
        'phone' => '9988776655',
        'country_calling_code' => '91',
        'email' => 'meera@example.com',
    ]);

    $this->actingAs($user)
        ->get(route('admin.patients', ['search' => $searchQuery]))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Patients')
            ->has('patients.data', 1)
            ->where('patients.data.0.name', $expectedName));

    $this->actingAs($user)
        ->getJson(route('admin.patients.search', ['query' => $searchQuery]))
        ->assertSuccessful()
        ->assertJsonCount(1)
        ->assertJsonFragment(['name' => $expectedName]);
})->with([
    'partial phone start' => ['9876', 'Prashant Kumar Tanwar'],
    'partial phone end' => ['3210', 'Prashant Kumar Tanwar'],
    'first and last name skipping middle name' => ['Prashant Tanwar', 'Prashant Kumar Tanwar'],
    'reversed last and first name' => ['Tanwar Prashant', 'Prashant Kumar Tanwar'],
    'last name and partial phone' => ['Tanwar 3210', 'Prashant Kumar Tanwar'],
    'partial phone and first name' => ['9876 Prashant', 'Prashant Kumar Tanwar'],
    'other shared last name with partial phone' => ['Tanwar 6789', 'Rohan Tanwar'],
    'last name only unique' => ['Sharma', 'Meera Sharma'],
]);

test('completing an appointment from the booking desk broadcasts QueueUpdated and adds it to medicine tracking', function () {
    Event::fake([QueueUpdated::class]);

    $user = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Kiran Verma']);

    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => today()->toDateString(),
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '1',
        'appointment_order' => 1,
        'status' => 'pending',
        'medicine_status' => false,
    ]);

    $this->actingAs($user)
        ->patchJson(route('booking.update', $appointment), [
            'complete' => true,
            'chief_complaint' => 'Sneezing',
            'present_complaint' => 'Runny nose for 3 days',
            'diagnosis' => 'Seasonal allergy',
            'treatment' => 'Antihistamine course',
            'medicines' => [
                ['id' => 'CETIRIZINE | TABLET | 10MG', 'label' => 'CETIRIZINE | TABLET | 10MG'],
            ],
            'medication_instructions' => 'Take once daily at night',
            'amount' => '250',
        ])
        ->assertSuccessful();

    Event::assertDispatched(QueueUpdated::class, fn (QueueUpdated $event) => $event->session === 'Morning');

    $this->actingAs($user)
        ->get(route('admin.medicine-tracking'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/MedicineTracking')
            ->has('appointments', 1)
            ->where('appointments.0.id', $appointment->id)
            ->where('selectedAppointment.id', $appointment->id));

    Event::fake([QueueUpdated::class]);

    $this->actingAs($user)
        ->patch(route('admin.medicine-tracking.update', $appointment), [
            'medicines' => [],
            'amount' => 250,
            'payment_type' => 'Cash',
        ])
        ->assertRedirect(route('admin.medicine-tracking'));

    Event::assertDispatched(QueueUpdated::class, fn (QueueUpdated $event) => $event->session === 'Morning');
    expect($appointment->fresh()->medicine_status)->toBeTrue();
});

test('all appointments shows New only for a patient first visit and Follow Up for returning patients', function () {
    $user = User::factory()->create();
    $firstTimePatient = Patient::factory()->create(['name' => 'First Visit Patient']);
    $returningPatient = Patient::factory()->create(['name' => 'Returning Patient']);

    $firstVisit = Appointment::factory()->create([
        'patient_id' => $firstTimePatient->id,
        'appointment_date' => today()->toDateString(),
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '1',
        'appointment_order' => 1,
        'appointment_type' => 'New',
        'status' => 'pending',
    ]);

    Appointment::factory()->create([
        'patient_id' => $returningPatient->id,
        'appointment_date' => today()->subDays(10)->toDateString(),
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '1',
        'appointment_order' => 1,
        'appointment_type' => 'New',
        'status' => 'complete',
    ]);

    $returningSecondVisit = Appointment::factory()->create([
        'patient_id' => $returningPatient->id,
        'appointment_date' => today()->toDateString(),
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '2',
        'appointment_order' => 2,
        'appointment_type' => 'New',
        'status' => 'pending',
    ]);

    $this->actingAs($user)
        ->get(route('admin.appointments', ['date_preset' => 'today']))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Appointments')
            ->has('appointments.data', 2)
            ->where('appointments.data.0.id', $firstVisit->id)
            ->where('appointments.data.0.appointmentType', 'New')
            ->where('appointments.data.0.isNewPatient', true)
            ->where('appointments.data.1.id', $returningSecondVisit->id)
            ->where('appointments.data.1.appointmentType', 'Follow Up')
            ->where('appointments.data.1.isNewPatient', false));
});
