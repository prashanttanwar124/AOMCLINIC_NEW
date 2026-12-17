<?php

use App\Events\MedicineBookingUpdated;
use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\Category;
use App\Models\CourierParcel;
use App\Models\Medicine;
use App\Models\MedicineBooking;
use App\Models\MedicineStock;
use App\Models\MissedAppointment;
use App\Models\Patient;
use App\Models\Size;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

test('guest users are redirected to login from medicine tracking', function () {
    $this->get(route('admin.medicine-tracking'))->assertRedirect(route('login'));
});

test('authenticated staff can view today medicine tracking workspace', function () {
    $user = User::factory()->create();
    $today = today()->toDateString();

    $patient1 = Patient::factory()->create(['name' => 'John Doe']);
    $patient2 = Patient::factory()->create(['name' => 'Jane Smith']);

    $apt1 = Appointment::factory()->create([
        'patient_id' => $patient1->id,
        'appointment_date' => $today,
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'complete',
        'medicine_status' => false,
        'days_prescription' => 15,
        'payment_type' => 'Card',
    ]);

    $apt2 = Appointment::factory()->create([
        'patient_id' => $patient2->id,
        'appointment_date' => $today,
        'appointment_order' => 2,
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'complete',
        'medicine_status' => true,
        'amount' => '400',
        'payment_type' => 'Card',
    ]);

    $response = $this->actingAs($user)->get(route('admin.medicine-tracking'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/MedicineTracking')
            ->where('activeQueueTab', 'appointments')
            ->has('appointments', 1)
            ->where('appointments.0.patientName', 'John Doe')
            ->where('appointments.0.medicineStatus', false)
            ->where('appointments.0.daysPrescription', 15)
            ->where('appointments.0.paymentType', 'Card')
            ->where('selectedId', $apt1->id)
            ->where('selectedAppointment.daysPrescription', 15)
            ->where('selectedAppointment.paymentType', 'Card')
            ->has('medicineBookings', 0)
        );
});

test('authenticated staff can view patient previous medicines history', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create();

    // Previous complete appointment with medicines
    $pastApt = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => today()->subDays(5)->toDateString(),
        'status' => 'complete',
        'days_prescription' => 10,
        'amount' => '750',
        'payment_type' => 'Cheque',
        'medicines' => [
            ['name' => 'Arnica Montana', 'potency' => '200C', 'size' => '30ml', 'quantity' => 1],
        ],
    ]);

    // Today's appointment
    $todayApt = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => today()->toDateString(),
        'status' => 'complete',
        'medicine_status' => false,
    ]);

    $response = $this->actingAs($user)->get(route('admin.medicine-tracking', ['selected' => $todayApt->id]));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/MedicineTracking')
            ->where('selectedId', $todayApt->id)
            ->has('previousMedicines', 1)
            ->where('previousMedicines.0.id', $pastApt->id)
            ->where('previousMedicines.0.daysPrescription', 10)
            ->where('previousMedicines.0.paymentType', 'Cheque')
            ->where('previousMedicines.0.medicines.0.name', 'Arnica Montana')
        );
});

test('authenticated staff can update medicine tracking and payment details', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create();
    $category = Category::factory()->create(['name' => '30C']);
    $size = Size::factory()->create(['name' => '2 dram']);

    $medicine = Medicine::factory()->create([
        'name' => 'Sulphur',
    ]);

    $stock = MedicineStock::factory()->create([
        'medicine_id' => $medicine->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => 10,
    ]);

    $apt = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => today()->toDateString(),
        'status' => 'complete',
        'medicine_status' => false,
    ]);

    $medicinesPayload = [
        ['name' => 'Sulphur', 'category' => '30C', 'size' => '2 dram', 'quantity' => 2],
    ];

    $response = $this->actingAs($user)->patch(route('admin.medicine-tracking.update', $apt), [
        'medicines' => $medicinesPayload,
        'amount' => 350.50,
        'payment_type' => 'UPI',
    ]);

    $response->assertRedirect(route('admin.medicine-tracking'));

    $freshApt = $apt->fresh();
    expect($freshApt->medicine_status)->toBeTrue()
        ->and($freshApt->amount)->toBe('350.5') // stored as string
        ->and($freshApt->payment_type)->toBe('UPI')
        ->and($freshApt->medicines)->toHaveCount(1)
        ->and($freshApt->medicines[0]['id'])->toBe("{$medicine->id} | {$stock->category_id} | {$stock->size_id}")
        ->and($freshApt->medicines[0]['quantity'])->toBe(2);
});

test('updating medicine tracking reduces inventory stock and handles edits/restorations correctly', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create();

    $category = Category::firstOrCreate(['name' => '30C']);
    $size = Size::firstOrCreate(['name' => '2 dram']);
    $medicine = Medicine::firstOrCreate([
        'name' => 'Sulphur',
    ]);
    $stock = MedicineStock::updateOrCreate(
        [
            'medicine_id' => $medicine->id,
            'category_id' => $category->id,
            'size_id' => $size->id,
        ],
        [
            'quantity' => 10,
        ]
    );

    $apt = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => today()->toDateString(),
        'status' => 'complete',
        'medicine_status' => false,
    ]);

    // Dispatch 2 units
    $this->actingAs($user)->patch(route('admin.medicine-tracking.update', $apt), [
        'medicines' => [
            ['name' => 'Sulphur', 'category' => '30C', 'size' => '2 dram', 'quantity' => 2],
        ],
        'amount' => 350.50,
        'payment_type' => 'UPI',
    ]);

    // Inventory stock should be reduced to 8
    expect($stock->fresh()->quantity)->toBe(8);

    // Update prescription to 3 units (diff of 1)
    $this->actingAs($user)->patch(route('admin.medicine-tracking.update', $apt), [
        'medicines' => [
            ['name' => 'Sulphur', 'category' => '30C', 'size' => '2 dram', 'quantity' => 3],
        ],
        'amount' => 350.50,
        'payment_type' => 'UPI',
    ]);

    // Inventory stock should be reduced to 7
    expect($stock->fresh()->quantity)->toBe(7);

    // Remove medicine completely (restore stock to 10)
    $this->actingAs($user)->patch(route('admin.medicine-tracking.update', $apt), [
        'medicines' => [],
        'amount' => 350.50,
        'payment_type' => 'UPI',
    ]);

    expect($stock->fresh()->quantity)->toBe(10);
});

test('medicine tracking Medicine Bookings tab lists only doctor-prescribed ready bookings and dispenses pickup orders with stock deduction and billing', function () {
    Event::fake([MedicineBookingUpdated::class]);

    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Ramesh Verma']);

    $medicine = Medicine::create(['name' => 'NUX VOMICA']);
    $category = Category::create(['name' => '30C']);
    $size = Size::create(['name' => '2 dram']);
    $stock = MedicineStock::create([
        'medicine_id' => $medicine->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => 10,
    ]);

    // Pending (not prescribed yet) should NOT appear in Medicine Tracking
    MedicineBooking::factory()->create([
        'patient_id' => Patient::factory()->create()->id,
        'status' => MedicineBooking::STATUS_PENDING,
    ]);

    // Ready (prescribed by doctor) SHOULD appear in Medicine Tracking
    $readyBooking = MedicineBooking::factory()->ready()->create([
        'patient_id' => $patient->id,
        'fulfillment_type' => MedicineBooking::FULFILLMENT_PICKUP,
        'improvement_percentage' => 70,
        'medicines' => [
            ['id' => "{$medicine->id} | {$category->id} | {$size->id}", 'label' => 'NUX VOMICA | 30C | 2 dram', 'name' => 'NUX VOMICA', 'category' => '30C', 'size' => '2 dram', 'quantity' => 2],
        ],
        'days_prescription' => 15,
    ]);

    $this->actingAs($staff)
        ->get(route('admin.medicine-tracking', ['tab' => 'bookings']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/MedicineTracking')
            ->where('activeQueueTab', 'bookings')
            ->has('medicineBookings', 1)
            ->where('medicineBookings.0.id', $readyBooking->id)
            ->where('medicineBookings.0.patientName', 'Ramesh Verma')
            ->where('medicineBookings.0.improvementPercentage', 70)
            ->where('selectedBookingId', $readyBooking->id)
            ->where('selectedMedicineBooking.id', $readyBooking->id)
            ->has('selectedMedicineBooking.medicines', 1)
        );

    // Dispense with Balance (marks unpaid) and deduct stock
    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.bookings.update', $readyBooking), [
            'medicines' => [
                ['name' => 'NUX VOMICA', 'category' => '30C', 'size' => '2 dram', 'quantity' => 2],
            ],
            'amount' => 450,
            'payment_type' => 'Balance',
        ])
        ->assertRedirect(route('admin.medicine-tracking', ['tab' => 'bookings']));

    $fresh = $readyBooking->fresh();
    expect($fresh->status)->toBe(MedicineBooking::STATUS_COMPLETED)
        ->and($fresh->stock_deducted)->toBeTrue()
        ->and($fresh->amount)->toBe('450.00')
        ->and($fresh->payment_type)->toBe('Balance')
        ->and($fresh->payment_status)->toBe('unpaid')
        ->and($fresh->fulfilled_by_user_id)->toBe($staff->id)
        ->and($stock->fresh()->quantity)->toBe(8);

    // Once dispensed, passing its old ?booking= ID does not ghost-select the completed booking
    $this->actingAs($staff)
        ->get(route('admin.medicine-tracking', ['tab' => 'bookings', 'booking' => $readyBooking->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('medicineBookings', 0)
            ->where('selectedMedicineBooking', null)
        );

    Event::assertDispatched(MedicineBookingUpdated::class);
});

test('dispensing a courier medicine booking from Medicine Tracking marks it dispatched and automatically creates a linked CourierParcel', function () {
    Event::fake([MedicineBookingUpdated::class]);

    $staff = User::factory()->create();
    $patient = Patient::factory()->create([
        'name' => 'Sneha Patil',
        'address' => '15 Lotus Enclave',
        'city' => 'Mumbai',
    ]);

    $medicine = Medicine::create(['name' => 'BELLADONNA']);
    $category = Category::create(['name' => '200C']);
    $size = Size::create(['name' => '2 dram']);
    $stock = MedicineStock::create([
        'medicine_id' => $medicine->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => 12,
    ]);

    $courierBooking = MedicineBooking::factory()->courier('15 Lotus Enclave, Mumbai')->ready()->create([
        'patient_id' => $patient->id,
        'improvement_percentage' => 40,
        'medicines' => [
            ['id' => "{$medicine->id} | {$category->id} | {$size->id}", 'label' => 'BELLADONNA | 200C | 2 dram', 'name' => 'BELLADONNA', 'category' => '200C', 'size' => '2 dram', 'quantity' => 3],
        ],
        'days_prescription' => 30,
        'medication_instructions' => 'Take 4 pills morning & evening',
    ]);

    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.bookings.update', $courierBooking), [
            'medicines' => [
                ['name' => 'BELLADONNA', 'category' => '200C', 'size' => '2 dram', 'quantity' => 3],
            ],
            'amount' => 600,
            'payment_type' => 'Net Banking',
            'delivery_address' => '15 Lotus Enclave, Andheri West, Mumbai',
        ])
        ->assertRedirect(route('admin.medicine-tracking', ['tab' => 'bookings']));

    $fresh = $courierBooking->fresh();
    expect($fresh->status)->toBe(MedicineBooking::STATUS_DISPATCHED)
        ->and($fresh->stock_deducted)->toBeTrue()
        ->and($fresh->amount)->toBe('600.00')
        ->and($fresh->payment_type)->toBe('Net Banking')
        ->and($fresh->payment_status)->toBe('paid')
        ->and($fresh->courier_parcel_id)->not->toBeNull()
        ->and($stock->fresh()->quantity)->toBe(9);

    $parcel = CourierParcel::find($fresh->courier_parcel_id);
    expect($parcel)->not->toBeNull()
        ->and($parcel->patient_id)->toBe($patient->id)
        ->and($parcel->parcel_status)->toBe('dispatched')
        ->and($parcel->payment_status)->toBe('paid')
        ->and((float) $parcel->amount)->toBe(600.0)
        ->and($parcel->address)->toBe('15 Lotus Enclave, Andheri West, Mumbai')
        ->and($parcel->medicines)->toBe(['BELLADONNA | 200C | 2 dram'])
        ->and($parcel->instruction_note)->toBe('Take 4 pills morning & evening');

    Event::assertDispatched(MedicineBookingUpdated::class);
});

test('first dispense deducts full stock and never phantom-restores when doctor pre-filled medicines via repeat rx', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create();

    $category = Category::firstOrCreate(['name' => '30C']);
    $size = Size::firstOrCreate(['name' => '2 dram']);

    $med1 = Medicine::firstOrCreate(['name' => 'Arsenicum Album']);
    $stock1 = MedicineStock::create([
        'medicine_id' => $med1->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => 10,
    ]);

    $med2 = Medicine::firstOrCreate(['name' => 'Pulsatilla']);
    $stock2 = MedicineStock::create([
        'medicine_id' => $med2->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => 10,
    ]);

    // Doctor pre-filled medicines (e.g. Repeat Rx) while medicine_status is still false (undispensed)
    $apt = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => today()->toDateString(),
        'status' => 'complete',
        'medicine_status' => false,
        'medicines' => [
            [
                'id' => "{$med1->id} | {$category->id} | {$size->id}",
                'label' => 'ARSENICUM ALBUM | 30C | 2 dram',
                'quantity' => 2,
            ],
            [
                'id' => "{$med2->id} | {$category->id} | {$size->id}",
                'label' => 'PULSATILLA | 30C | 2 dram',
                'quantity' => 3,
            ],
        ],
    ]);

    // Pharmacy dispenses only med1 (qty 2) and removes med2 on first dispense
    $this->actingAs($user)
        ->patch(route('admin.medicine-tracking.update', $apt), [
            'medicines' => [
                ['name' => 'Arsenicum Album', 'category' => '30C', 'size' => '2 dram', 'quantity' => 2],
            ],
            'amount' => 300,
            'payment_type' => 'Cash',
        ])
        ->assertRedirect(route('admin.medicine-tracking'));

    // med1 MUST drop from 10 -> 8 (not stay at 10!), and med2 MUST stay at 10 (not inflate to 13!)
    expect($stock1->fresh()->quantity)->toBe(8)
        ->and($stock2->fresh()->quantity)->toBe(10)
        ->and($apt->fresh()->medicine_status)->toBeTrue();
});

test('deleting a dispensed appointment restores deducted stock while deleting an undispensed appointment does not inflate stock', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create();

    $category = Category::firstOrCreate(['name' => '200C']);
    $size = Size::firstOrCreate(['name' => '2 dram']);
    $medicine = Medicine::firstOrCreate(['name' => 'Lycopodium']);
    $stock = MedicineStock::create([
        'medicine_id' => $medicine->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => 10,
    ]);

    // 1. Undispensed appointment with pre-filled medicines -> delete should NOT add stock
    $undispensed = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => today()->toDateString(),
        'status' => 'complete',
        'medicine_status' => false,
        'medicines' => [
            [
                'id' => "{$medicine->id} | {$category->id} | {$size->id}",
                'label' => 'LYCOPODIUM | 200C | 2 dram',
                'quantity' => 4,
            ],
        ],
    ]);

    $deletePin = BookingSetting::ensureTodayDeletePin()->completed_appointment_delete_pin;

    $this->actingAs($user)
        ->deleteJson(route('admin.appointments.destroy', $undispensed), [
            'delete_pin' => $deletePin,
        ])
        ->assertSuccessful();

    expect($stock->fresh()->quantity)->toBe(10)
        ->and(MissedAppointment::query()->where('original_appointment_id', $undispensed->id)->exists())->toBeFalse();

    // 2. Dispensed appointment -> dispense drops 10 -> 7, then delete restores 7 -> 10
    $dispensed = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => today()->toDateString(),
        'status' => 'complete',
        'medicine_status' => false,
    ]);

    $this->actingAs($user)
        ->patch(route('admin.medicine-tracking.update', $dispensed), [
            'medicines' => [
                ['name' => 'Lycopodium', 'category' => '200C', 'size' => '2 dram', 'quantity' => 3],
            ],
            'amount' => 400,
            'payment_type' => 'UPI',
        ])
        ->assertRedirect(route('admin.medicine-tracking'));

    expect($stock->fresh()->quantity)->toBe(7);

    $this->actingAs($user)
        ->deleteJson(route('admin.appointments.destroy', $dispensed), [
            'delete_pin' => $deletePin,
        ])
        ->assertSuccessful();

    expect($stock->fresh()->quantity)->toBe(10)
        ->and(MissedAppointment::query()->where('original_appointment_id', $dispensed->id)->exists())->toBeFalse();
});

test('dispensing from medicine tracking rejects cancelled and already completed medicine bookings', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();

    $medicine = Medicine::create(['name' => 'BRYONIA']);
    $category = Category::create(['name' => '30C']);
    $size = Size::create(['name' => '2 dram']);
    $stock = MedicineStock::create([
        'medicine_id' => $medicine->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => 10,
    ]);

    $cancelledBooking = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_CANCELLED,
    ]);

    $completedBooking = MedicineBooking::factory()->completed()->create([
        'patient_id' => $patient->id,
        'stock_deducted' => true,
        'medicines' => [
            ['id' => "{$medicine->id} | {$category->id} | {$size->id}", 'label' => 'BRYONIA | 30C | 2 dram', 'name' => 'BRYONIA', 'category' => '30C', 'size' => '2 dram', 'quantity' => 2],
        ],
    ]);

    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.bookings.update', $cancelledBooking), [
            'medicines' => [
                ['name' => 'BRYONIA', 'category' => '30C', 'size' => '2 dram', 'quantity' => 2],
            ],
            'amount' => 300,
            'payment_type' => 'Cash',
        ])
        ->assertSessionHasErrors('status');

    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.bookings.update', $completedBooking), [
            'medicines' => [
                ['name' => 'BRYONIA', 'category' => '30C', 'size' => '2 dram', 'quantity' => 2],
            ],
            'amount' => 300,
            'payment_type' => 'Cash',
        ])
        ->assertSessionHasErrors('status');

    expect($stock->fresh()->quantity)->toBe(10)
        ->and($cancelledBooking->fresh()->status)->toBe(MedicineBooking::STATUS_CANCELLED)
        ->and($completedBooking->fresh()->status)->toBe(MedicineBooking::STATUS_COMPLETED);
});

test('medicine tracking allows dispensing into negative stock for appointments and medicine bookings', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();

    $medicine = Medicine::create(['name' => 'SL FOR 30 DAYS']);
    $category = Category::create(['name' => '0']);
    $size = Size::create(['name' => '30 days']);
    $stock = MedicineStock::create([
        'medicine_id' => $medicine->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => 0,
    ]);

    $firstAppointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => today()->toDateString(),
        'status' => 'complete',
        'medicine_status' => false,
    ]);

    $secondAppointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => today()->toDateString(),
        'status' => 'complete',
        'medicine_status' => false,
    ]);

    // 0 -> -1 on first appointment dispense
    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.update', $firstAppointment), [
            'medicines' => [
                ['name' => 'SL FOR 30 DAYS', 'category' => '0', 'size' => '30 days', 'quantity' => 1],
            ],
            'amount' => 300,
            'payment_type' => 'Cash',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.medicine-tracking'));

    expect($stock->fresh()->quantity)->toBe(-1)
        ->and($firstAppointment->fresh()->medicine_status)->toBeTrue();

    // -1 -> -2 on second appointment dispense
    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.update', $secondAppointment), [
            'medicines' => [
                ['name' => 'SL FOR 30 DAYS', 'category' => '0', 'size' => '30 days', 'quantity' => 1],
            ],
            'amount' => 300,
            'payment_type' => 'Cash',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.medicine-tracking'));

    expect($stock->fresh()->quantity)->toBe(-2)
        ->and($secondAppointment->fresh()->medicine_status)->toBeTrue();

    // -2 -> -3 on medicine booking dispense
    $readyBooking = MedicineBooking::factory()->ready()->create([
        'patient_id' => $patient->id,
        'fulfillment_type' => MedicineBooking::FULFILLMENT_PICKUP,
        'medicines' => [
            ['id' => "{$medicine->id} | {$category->id} | {$size->id}", 'label' => 'SL FOR 30 DAYS | 0 | 30 days', 'name' => 'SL FOR 30 DAYS', 'category' => '0', 'size' => '30 days', 'quantity' => 1],
        ],
    ]);

    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.bookings.update', $readyBooking), [
            'medicines' => [
                ['name' => 'SL FOR 30 DAYS', 'category' => '0', 'size' => '30 days', 'quantity' => 1],
            ],
            'amount' => 300,
            'payment_type' => 'Cash',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.medicine-tracking', ['tab' => 'bookings']));

    expect($stock->fresh()->quantity)->toBe(-3)
        ->and($readyBooking->fresh()->status)->toBe(MedicineBooking::STATUS_COMPLETED)
        ->and($readyBooking->fresh()->stock_deducted)->toBeTrue();
});

test('doctor staff note saved on an appointment is visible in medicine tracking with medication instructions', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Aarti Kulkarni']);

    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => today()->toDateString(),
        'slot' => Appointment::SLOT_MORNING,
        'status' => 'pending',
        'medicine_status' => false,
    ]);

    $this->actingAs($staff)
        ->patchJson(route('booking.update', $appointment), [
            'chief_complaint' => 'Migraine',
            'present_complaint' => 'Headache since morning',
            'medication_instructions' => '4 pills 3 times a day',
            'staff_notes' => 'Pack separate glass dropper bottle and confirm address',
            'treatment' => 'Rubric chart details here',
            'medicines' => [
                ['id' => '1 | 1 | 1', 'label' => 'BELLADONNA | 30C | 2 dram', 'quantity' => 1],
            ],
            'amount' => '350.00',
            'complete' => true,
        ])
        ->assertOk();

    expect($appointment->fresh()->staff_notes)
        ->toBe('Pack separate glass dropper bottle and confirm address');

    $this->actingAs($staff)
        ->get(route('admin.medicine-tracking', ['selected' => $appointment->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/MedicineTracking')
            ->where('selectedAppointment.id', $appointment->id)
            ->where('selectedAppointment.medicationInstructions', '4 pills 3 times a day')
            ->where('selectedAppointment.staffNotes', 'Pack separate glass dropper bottle and confirm address')
            ->where('appointments.0.staffNotes', 'Pack separate glass dropper bottle and confirm address')
        );

    $this->actingAs($patient, 'patient')
        ->get(route('patient.appointments.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->missing('appointments.0.staffNotes')
            ->missing('appointments.0.staff_notes')
        );
});

test('medicine tracking allows dispensing appointment medicines without size or category', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Sunil Joshi']);

    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => today()->toDateString(),
        'status' => 'complete',
        'medicine_status' => false,
    ]);

    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.update', $appointment), [
            'medicines' => [
                ['name' => 'PULS', 'category' => '200', 'size' => '', 'quantity' => 1],
                ['name' => 'SL FOR 15 DAYS', 'category' => null, 'size' => null, 'quantity' => 1],
            ],
            'amount' => 300,
            'payment_type' => 'Cash',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.medicine-tracking'));

    $fresh = $appointment->fresh();
    expect($fresh->medicine_status)->toBeTrue()
        ->and((float) $fresh->amount)->toBe(300.0)
        ->and($fresh->payment_type)->toBe('Cash')
        ->and($fresh->medicines)->toHaveCount(2)
        ->and($fresh->medicines[0]['label'])->toBe('PULS | 200')
        ->and($fresh->medicines[1]['label'])->toBe('SL FOR 15 DAYS');
});
