<?php

use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\Category;
use App\Models\CourierParcel;
use App\Models\Medicine;
use App\Models\MedicineBooking;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Size;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('staff can create primary and dependent patients with marital status via form and json quick-create', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('admin.patients.store'), [
            'name' => 'Rohan Deshmukh',
            'phone' => '9876511111',
            'gender' => 'male',
            'marital_status' => 'married',
            'city' => 'Pune',
            'address' => '14 MG Road',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $parent = Patient::where('phone', '9876511111')->firstOrFail();
    expect($parent->marital_status)->toBe('married');

    $jsonResponse = $this->actingAs($user)
        ->postJson(route('admin.patients.store'), [
            'name' => 'Aarav Deshmukh',
            'gender' => 'male',
            'marital_status' => 'single',
            'parent_id' => $parent->id,
        ])
        ->assertOk()
        ->assertJsonPath('patient.marital_status', 'unmarried')
        ->assertJsonPath('patient.parent_id', $parent->id);

    $dependent = Patient::findOrFail($jsonResponse->json('patient.id'));
    expect($dependent->marital_status)->toBe('unmarried')
        ->and($dependent->city)->toBe('Pune')
        ->and($dependent->address)->toBe('14 Mg Road');
});

test('marital status validation accepts clinical statuses, rejects unsupported values, and allows updating or clearing', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create([
        'phone' => '9876522222',
        'marital_status' => 'single',
        'city' => 'Mumbai',
        'address' => '21 Link Road',
    ]);

    $this->actingAs($user)
        ->post(route('admin.patients.store'), [
            'name' => 'Invalid Status Patient',
            'phone' => '9876533333',
            'marital_status' => 'complicated',
            'city' => 'Mumbai',
            'address' => '21 Link Road',
        ])
        ->assertSessionHasErrors('marital_status');

    foreach (['unmarried', 'married', 'divorced', 'widowed', 'separated'] as $status) {
        $this->actingAs($user)
            ->patch(route('admin.patients.update', $patient), [
                'name' => $patient->name,
                'phone' => '9876522222',
                'marital_status' => $status,
                'city' => 'Mumbai',
                'address' => '21 Link Road',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        expect($patient->fresh()->marital_status)->toBe($status);
    }

    // Legacy "single" records display cleanly as "Unmarried" in admin registry
    Patient::whereKey($patient->id)->update(['marital_status' => 'single']);

    $this->actingAs($user)
        ->get(route('admin.patients', ['id' => $patient->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Patients')
            ->where('patients.data.0.maritalStatus', 'Unmarried')
            ->where('patients.data.0.maritalStatusValue', 'unmarried')
        );

    $this->actingAs($user)
        ->patch(route('admin.patients.update', $patient), [
            'name' => $patient->name,
            'phone' => '9876522222',
            'marital_status' => null,
            'city' => 'Mumbai',
            'address' => '21 Link Road',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($patient->fresh()->marital_status)->toBeNull();
});

test('admin patients registry normalizes legacy capitalized gender values on load and edit', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create([
        'name' => 'Kavita Sharma',
        'phone' => '9876544444',
        'gender' => 'Female',
        'city' => 'Pune',
        'address' => '18 FC Road',
    ]);

    $this->actingAs($user)
        ->get(route('admin.patients', ['id' => $patient->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Patients')
            ->where('patients.data.0.id', $patient->id)
            ->where('patients.data.0.gender', 'Female')
            ->where('patients.data.0.genderValue', 'female')
        );

    $this->actingAs($user)
        ->patch(route('admin.patients.update', $patient), [
            'name' => 'Kavita Sharma',
            'phone' => '9876544444',
            'gender' => 'Female',
            'city' => 'Pune',
            'address' => '18 FC Road',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($patient->fresh()->gender)->toBe('female');
});

test('marital status is exposed in admin patients, booking desk, all appointments, and patient portal dashboard', function () {
    $user = User::factory()->create();
    $today = BookingSetting::clinicToday()->toDateString();

    $patient = Patient::factory()->create([
        'name' => 'Meera Joshi',
        'phone' => '9876544444',
        'gender' => 'female',
        'marital_status' => 'married',
        'city' => 'Nagpur',
        'address' => '8 Civil Lines',
    ]);

    $appointment = Appointment::create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'appointment_order' => 1,
        'appointment_number' => '1',
        'slot' => Appointment::SLOT_MORNING,
        'appointment_type' => 'Follow Up',
        'status' => 'pending',
    ]);

    $this->actingAs($user)
        ->get(route('admin.patients', ['id' => $patient->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Patients')
            ->where('patients.data.0.maritalStatus', 'Married')
            ->where('patients.data.0.maritalStatusValue', 'married')
            ->where('patients.data.0.appointments.0.maritalStatus', 'Married')
        );

    $this->actingAs($user)
        ->get(route('booking'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Booking')
            ->where('appointments.0.id', $appointment->id)
            ->where('appointments.0.maritalStatus', 'Married')
        );

    $this->actingAs($user)
        ->get(route('admin.appointments'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Appointments')
            ->where('appointments.data.0.id', $appointment->id)
            ->where('appointments.data.0.maritalStatus', 'Married')
        );

    $this->actingAs($patient, 'patient')
        ->get(route('patient.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/Dashboard')
            ->where('patientProfile.maritalStatus', 'Married')
            ->where('patientProfile.gender', 'Female')
            ->where('patientProfile.city', 'Nagpur')
        );
});

test('updating an account holder address and city automatically cascades to all linked dependents without altering historical courier parcels or unlinked patients', function () {
    $user = User::factory()->create();

    $parent = Patient::factory()->create([
        'name' => 'Suresh Kulkarni',
        'phone' => '9876555555',
        'city' => 'Pune',
        'address' => '101 Old Lane',
    ]);

    $dependentOne = Patient::factory()->create([
        'name' => 'Ananya Kulkarni',
        'parent_id' => $parent->id,
        'phone' => null,
        'city' => 'Pune',
        'address' => '101 Old Lane',
    ]);

    $dependentTwo = Patient::factory()->create([
        'name' => 'Vivaan Kulkarni',
        'parent_id' => $parent->id,
        'phone' => null,
        'city' => 'Satara',
        'address' => '99 Drifted Street',
    ]);

    $independentPatient = Patient::factory()->create([
        'name' => 'Kiran Patil',
        'parent_id' => null,
        'phone' => '9876566666',
        'city' => 'Kolhapur',
        'address' => '55 Independent Plaza',
    ]);

    $historicalParcel = CourierParcel::create([
        'patient_id' => $dependentOne->id,
        'parcel_status' => 'delivered',
        'parcel_date' => now()->subDays(10)->toDateString(),
        'amount' => 500,
        'payment_status' => 'paid',
        'medicines' => ['ARNICA | 200C | 30ML'],
        'address' => '101 Old Lane, Pune',
    ]);

    $this->actingAs($user)
        ->patch(route('admin.patients.update', $parent), [
            'name' => $parent->name,
            'phone' => '9876555555',
            'marital_status' => 'married',
            'city' => 'nashik',
            'address' => '42 green valley society',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'success'
            && str_contains($toast['message'], 'synced to 2 linked dependents')
        );

    expect($parent->fresh()->city)->toBe('Nashik')
        ->and($parent->fresh()->address)->toBe('42 Green Valley Society')
        ->and($dependentOne->fresh()->city)->toBe('Nashik')
        ->and($dependentOne->fresh()->address)->toBe('42 Green Valley Society')
        ->and($dependentTwo->fresh()->city)->toBe('Nashik')
        ->and($dependentTwo->fresh()->address)->toBe('42 Green Valley Society')
        ->and($independentPatient->fresh()->city)->toBe('Kolhapur')
        ->and($independentPatient->fresh()->address)->toBe('55 Independent Plaza')
        ->and($historicalParcel->fresh()->address)->toBe('101 Old Lane, Pune');
});

test('updating a dependent profile preserves the parent account holder address and city', function () {
    $user = User::factory()->create();

    $parent = Patient::factory()->create([
        'name' => 'Neha Verma',
        'phone' => '9876577777',
        'city' => 'Indore',
        'address' => '77 Vijay Nagar',
    ]);

    $dependent = Patient::factory()->create([
        'name' => 'Kabir Verma',
        'parent_id' => $parent->id,
        'phone' => null,
        'marital_status' => 'single',
        'city' => 'Old City',
        'address' => 'Old Address',
    ]);

    $this->actingAs($user)
        ->patch(route('admin.patients.update', $dependent), [
            'name' => 'Kabir Verma',
            'marital_status' => 'married',
            'city' => 'Old City',
            'address' => 'Old Address',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $freshDependent = $dependent->fresh();

    expect($freshDependent->marital_status)->toBe('married')
        ->and($freshDependent->city)->toBe('Indore')
        ->and($freshDependent->address)->toBe('77 Vijay Nagar');
});

test('medicine history endpoint returns all appointments and courier parcels chronologically without cap and resolves stock ids for repeat rx', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create();

    $medicine = Medicine::create(['name' => 'Arnica Montana']);
    $category = Category::create(['name' => '200C']);
    $size = Size::create(['name' => '30ml']);
    MedicineStock::create([
        'medicine_id' => $medicine->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => 25,
    ]);

    // Create 18 past appointments with medicines (> 15 cap) plus 1 empty appointment that should be excluded
    for ($i = 1; $i <= 18; $i++) {
        Appointment::create([
            'patient_id' => $patient->id,
            'appointment_date' => now()->subDays($i * 3)->toDateString(),
            'appointment_order' => 1,
            'appointment_number' => (string) $i,
            'slot' => Appointment::SLOT_MORNING,
            'appointment_type' => 'Follow Up',
            'status' => 'complete',
            'chief_complaint' => "Complaint #{$i}",
            'medication_instructions' => "Take drops #{$i}",
            'days_prescription' => 15,
            'medicines' => [
                [
                    'id' => "{$medicine->id} | {$category->id} | {$size->id}",
                    'label' => 'ARNICA MONTANA | 200C | 30ml',
                ],
            ],
        ]);
    }

    // Empty appointment (no medicines, instructions, treatment, or prescription days)
    Appointment::create([
        'patient_id' => $patient->id,
        'appointment_date' => now()->toDateString(),
        'appointment_order' => 2,
        'appointment_number' => '99',
        'slot' => Appointment::SLOT_EVENING,
        'appointment_type' => 'Follow Up',
        'status' => 'pending',
    ]);

    // Courier parcel more recent than all past appointments
    CourierParcel::create([
        'patient_id' => $patient->id,
        'parcel_status' => 'dispatched',
        'parcel_date' => now()->subDay()->toDateString(),
        'amount' => 750,
        'payment_status' => 'paid',
        'medicines' => [
            'ARNICA MONTANA | 200C | 30ML',
            'CUSTOM TONIC | 100ML',
        ],
        'days_prescription' => 30,
        'complaints' => 'Joint stiffness',
        'instruction_note' => '4 pills twice daily',
        'notes' => 'Dispatched via DTDC',
    ]);

    // Guest is blocked
    $this->get(route('admin.patients.medicine-history', $patient))
        ->assertRedirect(route('login'));

    $response = $this->actingAs($user)
        ->getJson(route('admin.patients.medicine-history', $patient))
        ->assertOk()
        ->assertJsonPath('patientId', $patient->id)
        ->assertJsonPath('totalCount', 19);

    $entries = $response->json('entries');

    expect($entries)->toHaveCount(19)
        ->and($entries[0]['source'])->toBe('parcel')
        ->and($entries[0]['daysPrescription'])->toBe(30)
        ->and($entries[0]['instructions'])->toBe('4 pills twice daily')
        ->and($entries[0]['medicines'][0])->toMatchArray([
            'id' => "{$medicine->id} | {$category->id} | {$size->id}",
            'medicine_id' => (string) $medicine->id,
            'category_id' => (string) $category->id,
            'size_id' => (string) $size->id,
        ])
        ->and($entries[0]['medicines'][1])->toMatchArray([
            'id' => 'CUSTOM TONIC | 100ML',
            'label' => 'CUSTOM TONIC | 100ML',
        ])
        ->and($entries[1]['source'])->toBe('appointment')
        ->and($entries[18]['source'])->toBe('appointment');

    // Verify repeated medicines from courier parcel pass appointment clinical update validation cleanly
    $todayAppointment = Appointment::where('patient_id', $patient->id)
        ->where('appointment_number', '99')
        ->firstOrFail();

    $this->actingAs($user)
        ->patchJson(route('booking.update', $todayAppointment), [
            'chief_complaint' => 'Follow up pain',
            'present_complaint' => 'Mild stiffness',
            'treatment' => 'Extremities - stiffness morning',
            'medication_instructions' => '4 pills twice daily',
            'amount' => '500',
            'days_prescription' => 30,
            'medicines' => $entries[0]['medicines'],
            'complete' => false,
        ])
        ->assertOk();

    expect($todayAppointment->fresh()->parsedMedicines())->toHaveCount(2);
});

test('medicine history and medicine booking clinical history prominently expose chief complaint everywhere', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create();

    $appointmentWithDiagnosisAndComplaint = Appointment::create([
        'patient_id' => $patient->id,
        'appointment_date' => now()->subDays(5)->toDateString(),
        'appointment_order' => 1,
        'appointment_number' => '1',
        'slot' => Appointment::SLOT_MORNING,
        'appointment_type' => 'Follow Up',
        'status' => 'complete',
        'purpose_of_appointment' => 'Routine follow-up',
        'chief_complaint' => 'Severe migraine on left side',
        'present_complaint' => 'Pain worse in afternoon',
        'diagnosis' => 'Chronic Migraine',
    ]);

    $complaintOnlyParcel = CourierParcel::create([
        'patient_id' => $patient->id,
        'parcel_status' => 'order_received',
        'parcel_date' => now()->subDays(3)->toDateString(),
        'amount' => 300,
        'payment_status' => 'pending',
        'complaints' => 'Knee pain flaring up',
    ]);

    $completedComplaintBooking = MedicineBooking::factory()->completed()->create([
        'patient_id' => $patient->id,
        'medicines' => [],
        'days_prescription' => null,
        'medication_instructions' => null,
        'staff_notes' => null,
        'complaints' => 'Acidity after dinner',
        'fulfilled_at' => now()->subDay(),
    ]);

    $activeBooking = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_PENDING,
        'complaints' => 'Follow up request',
    ]);

    $historyResponse = $this->actingAs($user)
        ->getJson(route('admin.patients.medicine-history', $patient))
        ->assertSuccessful();

    $entriesByKey = collect($historyResponse->json('entries'))->keyBy('key');

    expect($entriesByKey->has("appointment-{$appointmentWithDiagnosisAndComplaint->id}"))->toBeTrue()
        ->and($entriesByKey->get("appointment-{$appointmentWithDiagnosisAndComplaint->id}")['complaints'])->toBe('Severe migraine on left side')
        ->and($entriesByKey->get("appointment-{$appointmentWithDiagnosisAndComplaint->id}")['diagnosis'])->toBe('Chronic Migraine')
        ->and($entriesByKey->has("parcel-{$complaintOnlyParcel->id}"))->toBeTrue()
        ->and($entriesByKey->get("parcel-{$complaintOnlyParcel->id}")['complaints'])->toBe('Knee pain flaring up')
        ->and($entriesByKey->has("medicine-booking-{$completedComplaintBooking->id}"))->toBeTrue()
        ->and($entriesByKey->get("medicine-booking-{$completedComplaintBooking->id}")['complaints'])->toBe('Acidity after dinner');

    $detailsResponse = $this->actingAs($user)
        ->getJson(route('admin.medicine-bookings.details', $activeBooking))
        ->assertSuccessful();

    $clinicalByKey = collect($detailsResponse->json('patientHistory'))->keyBy('key');
    $appointmentHistory = $clinicalByKey->get("appointment-{$appointmentWithDiagnosisAndComplaint->id}");

    expect($appointmentHistory)->not->toBeNull()
        ->and($appointmentHistory['complaints'][0])->toMatchArray([
            'label' => 'Chief Complaint',
            'text' => 'Severe migraine on left side',
        ])
        ->and($appointmentHistory['complaints'][1])->toMatchArray([
            'label' => 'Reason',
            'text' => 'Routine follow-up',
        ]);
});
