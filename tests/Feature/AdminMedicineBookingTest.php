<?php

use App\Events\MedicineBookingUpdated;
use App\Models\Appointment;
use App\Models\Category;
use App\Models\CourierParcel;
use App\Models\Medicine;
use App\Models\MedicineBooking;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Size;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

test('guest users are redirected to login from admin medicine bookings routes', function () {
    $this->get(route('admin.medicine-bookings.all'))->assertRedirect(route('login'));
    $this->get(route('booking', ['tab' => 'medicines']))->assertRedirect(route('login'));
});

test('removed standalone GET and POST /medicine-bookings endpoints return not found', function () {
    $staff = User::factory()->create();

    $this->actingAs($staff)
        ->get('/medicine-bookings')
        ->assertNotFound();

    $this->actingAs($staff)
        ->post('/medicine-bookings', [])
        ->assertNotFound();
});

test('booking desk medicine requests tab and details endpoint load patient clinical history with appointments, complaints, improvement %, past bookings, and parcels', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Suresh Deshmukh']);

    Appointment::factory()->withVitals([
        'temperature' => '99.1',
        'blood_pressure' => '130/85',
        'medical_history' => ['Hypertension', 'Thyroid'],
    ])->create([
        'patient_id' => $patient->id,
        'appointment_date' => now()->subDays(10)->toDateString(),
        'status' => 'complete',
        'chief_complaint' => 'Severe neck pain and morning stiffness',
        'diagnosis' => 'Cervical spondylosis',
        'treatment' => 'Homeopathic course 15 days',
        'medicines' => ['RHUS TOX | 200C | 2 dram'],
        'days_prescription' => 15,
    ]);

    CourierParcel::query()->create([
        'patient_id' => $patient->id,
        'parcel_status' => 'delivered',
        'parcel_date' => now()->subDays(5)->toDateString(),
        'amount' => 450,
        'payment_status' => 'paid',
        'medicines' => ['BRYONIA | 30C | 2 dram'],
        'complaints' => 'Knee ache follow-up parcel',
        'days_prescription' => 15,
    ]);

    MedicineBooking::factory()->completed()->create([
        'patient_id' => $patient->id,
        'improvement_percentage' => 70,
        'complaints' => 'Repeat course for acidity',
        'medicines' => [
            ['id' => 'NUX VOMICA | 30C | 2 dram', 'label' => 'NUX VOMICA | 30C | 2 dram', 'name' => 'NUX VOMICA', 'category' => '30C', 'size' => '2 dram', 'quantity' => 1],
        ],
    ]);

    $activeBooking = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_PENDING,
        'improvement_percentage' => 80,
        'complaints' => 'Back, Neck, Shoulder, Hand, Hip, Leg & Foot Pain',
    ]);

    $this->actingAs($staff)
        ->get(route('booking', ['tab' => 'medicines']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Booking')
            ->where('initialTab', 'medicines')
            ->where('pendingMedicineBookingsCount', 1)
            ->where('medicineBookings.0.id', $activeBooking->id)
            ->where('medicineBookings.0.patientName', 'Suresh Deshmukh')
            ->where('medicineBookings.0.improvementPercentage', 80)
        );

    $this->actingAs($staff)
        ->getJson(route('admin.medicine-bookings.details', $activeBooking))
        ->assertOk()
        ->assertJsonPath('booking.id', $activeBooking->id)
        ->assertJsonPath('booking.patientName', 'Suresh Deshmukh')
        ->assertJsonPath('booking.improvementPercentage', 80)
        ->assertJsonCount(3, 'patientHistory');
});

test('doctor prescribing medicines and sending to Medicine Tracking saves prescription without deducting stock until counter dispenses, and cancel or delete restores deducted stock', function () {
    Event::fake([MedicineBookingUpdated::class]);

    $staff = User::factory()->create();
    $patient = Patient::factory()->create();

    $medicine = Medicine::create(['name' => 'ARNICA']);
    $category = Category::create(['name' => '200C']);
    $size = Size::create(['name' => '2 dram']);
    $stock = MedicineStock::create([
        'medicine_id' => $medicine->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => 10,
    ]);

    $booking = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_PENDING,
    ]);

    // 0. Cannot send to Medicine Tracking with empty medicines
    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $booking), [
            'status' => MedicineBooking::STATUS_READY,
            'medicines' => [],
        ])
        ->assertSessionHasErrors('medicines');

    // 1. Doctor adds medicines + amount and sends to Medicine Tracking (status = ready) -> stock is NOT deducted yet, amount is saved, and booking leaves the live pending queue!
    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $booking), [
            'status' => MedicineBooking::STATUS_READY,
            'medicines' => [
                ['name' => 'ARNICA', 'category' => '200C', 'size' => '2 dram', 'quantity' => 3],
            ],
            'days_prescription' => 15,
            'follow_up_date' => '2026-12-27',
            'follow_up_reminder_blocked' => true,
            'amount' => 450,
            'medication_instructions' => '4 pills twice a day',
        ])
        ->assertRedirect(route('booking', ['tab' => 'medicines']));

    expect($stock->fresh()->quantity)->toBe(10)
        ->and($booking->fresh()->stock_deducted)->toBeFalse()
        ->and($booking->fresh()->status)->toBe(MedicineBooking::STATUS_READY)
        ->and($booking->fresh()->amount)->toBe('450.00')
        ->and($booking->fresh()->payment_status)->toBe('unpaid')
        ->and($booking->fresh()->follow_up_date?->toDateString())->toBe('2026-12-27')
        ->and($booking->fresh()->follow_up_reminder_blocked)->toBeTrue()
        ->and($booking->fresh()->medicines)->toHaveCount(1);

    // Live pending queue in Booking Desk should no longer show the submitted booking
    $this->actingAs($staff)
        ->get(route('booking', ['tab' => 'medicines']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Booking')
            ->has('medicineBookings', 0)
            ->where('pendingMedicineBookingsCount', 0)
        );

    // 2. Counter staff dispenses in Medicine Tracking (5 units) -> stock drops from 10 to 5
    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.bookings.update', $booking), [
            'medicines' => [
                ['name' => 'ARNICA', 'category' => '200C', 'size' => '2 dram', 'quantity' => 5],
            ],
            'amount' => 500,
            'payment_type' => 'UPI',
        ])
        ->assertRedirect(route('admin.medicine-tracking', ['tab' => 'bookings']));

    expect($stock->fresh()->quantity)->toBe(5)
        ->and($booking->fresh()->stock_deducted)->toBeTrue()
        ->and($booking->fresh()->status)->toBe(MedicineBooking::STATUS_COMPLETED)
        ->and($booking->fresh()->amount)->toBe('500.00')
        ->and($booking->fresh()->payment_type)->toBe('UPI')
        ->and($booking->fresh()->payment_status)->toBe('paid');

    // 3. Doctor editing notes on completed booking preserves counter payment fields
    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $booking), [
            'status' => MedicineBooking::STATUS_COMPLETED,
            'medicines' => [
                ['name' => 'ARNICA', 'category' => '200C', 'size' => '2 dram', 'quantity' => 5],
            ],
            'staff_notes' => 'Follow up next month',
        ])
        ->assertRedirect();

    expect($booking->fresh()->amount)->toBe('500.00')
        ->and($booking->fresh()->payment_type)->toBe('UPI')
        ->and($booking->fresh()->staff_notes)->toBe('Follow up next month');

    // 4. Cancel booking -> restores all 5 back to 10
    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $booking), [
            'status' => MedicineBooking::STATUS_CANCELLED,
            'medicines' => [
                ['name' => 'ARNICA', 'category' => '200C', 'size' => '2 dram', 'quantity' => 5],
            ],
        ])
        ->assertRedirect();

    expect($stock->fresh()->quantity)->toBe(10)
        ->and($booking->fresh()->stock_deducted)->toBeFalse();

    // 5. Dispensing a cancelled booking directly is rejected; re-opening to ready then dispensing 2 and deleting restores stock
    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.bookings.update', $booking), [
            'medicines' => [
                ['name' => 'ARNICA', 'category' => '200C', 'size' => '2 dram', 'quantity' => 2],
            ],
            'amount' => 250,
            'payment_type' => 'Cash',
        ])
        ->assertSessionHasErrors('status');

    expect($stock->fresh()->quantity)->toBe(10);

    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $booking), [
            'status' => MedicineBooking::STATUS_READY,
            'medicines' => [
                ['name' => 'ARNICA', 'category' => '200C', 'size' => '2 dram', 'quantity' => 2],
            ],
        ])
        ->assertRedirect();

    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.bookings.update', $booking), [
            'medicines' => [
                ['name' => 'ARNICA', 'category' => '200C', 'size' => '2 dram', 'quantity' => 2],
            ],
            'amount' => 250,
            'payment_type' => 'Cash',
        ])
        ->assertRedirect();

    expect($stock->fresh()->quantity)->toBe(8);

    $this->actingAs($staff)
        ->delete(route('admin.medicine-bookings.destroy', $booking))
        ->assertRedirect(route('booking', ['tab' => 'medicines']));

    expect(MedicineBooking::find($booking->id))->toBeNull()
        ->and($stock->fresh()->quantity)->toBe(10);
});

test('admin can send a courier medicine booking to Courier Parcels idempotently and delivering the parcel completes the linked booking', function () {
    Event::fake([MedicineBookingUpdated::class]);

    $staff = User::factory()->create();
    $patient = Patient::factory()->create([
        'name' => 'Nitin Pawar',
        'address' => '77 Station Road',
        'city' => 'Thane',
    ]);

    $booking = MedicineBooking::factory()->dispatched()->create([
        'patient_id' => $patient->id,
        'delivery_address' => '77 Station Road, Thane',
        'complaints' => 'Chronic gastric issue',
        'medicines' => [
            ['id' => 'LYCOPODIUM | 200C | 2 dram', 'label' => 'LYCOPODIUM | 200C | 2 dram', 'name' => 'LYCOPODIUM', 'category' => '200C', 'size' => '2 dram', 'quantity' => 1],
        ],
        'days_prescription' => 15,
        'amount' => 450,
        'payment_status' => 'paid',
    ]);

    $this->actingAs($staff)
        ->post(route('admin.medicine-bookings.send-to-courier', $booking))
        ->assertRedirect(route('booking', ['tab' => 'medicines']));

    $booking->refresh();
    expect($booking->courier_parcel_id)->not->toBeNull();

    $parcel = CourierParcel::find($booking->courier_parcel_id);
    expect($parcel)->not->toBeNull()
        ->and($parcel->patient_id)->toBe($patient->id)
        ->and($parcel->parcel_status)->toBe('dispatched')
        ->and($parcel->address)->toBe('77 Station Road, Thane')
        ->and($parcel->medicines)->toBe(['LYCOPODIUM | 200C | 2 dram']);

    // Calling again is idempotent and does not create a duplicate parcel
    $this->actingAs($staff)
        ->post(route('admin.medicine-bookings.send-to-courier', $booking))
        ->assertRedirect();

    expect(CourierParcel::count())->toBe(1);

    // Marking the parcel delivered automatically completes the linked medicine booking
    $this->actingAs($staff)
        ->patch(route('admin.courier-parcels.update', $parcel), [
            'patient_id' => $patient->id,
            'parcel_status' => 'delivered',
            'parcel_date' => now()->toDateString(),
            'amount' => 450,
            'payment_status' => 'paid',
            'medicines' => ['LYCOPODIUM | 200C | 2 dram'],
            'address' => '77 Station Road, Thane',
        ])
        ->assertRedirect(route('admin.courier-parcels'));

    expect($booking->fresh()->status)->toBe(MedicineBooking::STATUS_COMPLETED);
    Event::assertDispatched(MedicineBookingUpdated::class);
});

test('admin can render printable receipt for a medicine booking and unified patient medicine history includes completed bookings', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Deepa Nair']);

    $booking = MedicineBooking::factory()->completed()->create([
        'patient_id' => $patient->id,
        'improvement_percentage' => 85,
        'medicines' => [
            ['id' => 'PULSATILLA | 30C | 2 dram', 'label' => 'PULSATILLA | 30C | 2 dram', 'name' => 'PULSATILLA', 'category' => '30C', 'size' => '2 dram', 'quantity' => 2],
        ],
        'days_prescription' => 15,
        'medication_instructions' => 'Take 4 pills morning and night',
        'amount' => 400,
        'payment_type' => 'Cash',
        'payment_status' => 'paid',
    ]);

    $this->actingAs($staff)
        ->get(route('admin.medicine-bookings.receipt', $booking))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/medicine-bookings/Receipt')
            ->where('booking.id', $booking->id)
            ->where('booking.patient_name', 'Deepa Nair')
            ->where('booking.improvement_percentage', 85)
            ->has('booking.medicines', 1)
        );

    $this->actingAs($staff)
        ->getJson(route('admin.patients.medicine-history', $patient))
        ->assertOk()
        ->assertJsonPath('totalCount', 1)
        ->assertJsonPath('entries.0.source', 'medicine_booking')
        ->assertJsonPath('entries.0.sourceId', $booking->id)
        ->assertJsonPath('entries.0.medicines.0.label', 'PULSATILLA | 30C | 2 dram');
});

test('admin All Medicine Bookings page displays all booking statuses with summary counts, revenue, and filters', function () {
    $staff = User::factory()->create();
    $staff->assignRole(Role::findOrCreate('admin', 'web'));
    $patient1 = Patient::factory()->create(['name' => 'Anita Sharma']);
    $patient2 = Patient::factory()->create(['name' => 'Vikram Joshi']);

    MedicineBooking::factory()->create([
        'patient_id' => $patient1->id,
        'status' => MedicineBooking::STATUS_PENDING,
        'fulfillment_type' => MedicineBooking::FULFILLMENT_PICKUP,
    ]);

    $readyBooking = MedicineBooking::factory()->ready()->create([
        'patient_id' => $patient2->id,
        'fulfillment_type' => MedicineBooking::FULFILLMENT_COURIER,
        'delivery_address' => '44 Park Street, Pune',
    ]);

    MedicineBooking::factory()->completed()->create([
        'patient_id' => $patient1->id,
        'amount' => 600,
        'payment_type' => 'UPI',
        'payment_status' => 'paid',
    ]);

    $this->actingAs($staff)
        ->get(route('admin.medicine-bookings.all'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/AllMedicineBookings')
            ->has('bookings.data', 3)
            ->where('summary.total', 3)
            ->where('summary.pending', 1)
            ->where('summary.in_tracking', 1)
            ->where('summary.completed', 1)
            ->where('summary.revenue', 600)
        );

    // Filter by status=in_tracking & fulfillment=courier
    $this->actingAs($staff)
        ->get(route('admin.medicine-bookings.all', [
            'status' => 'in_tracking',
            'fulfillment' => 'courier',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/AllMedicineBookings')
            ->has('bookings.data', 1)
            ->where('bookings.data.0.id', $readyBooking->id)
        );
});

test('IST evening medicine bookings are counted in today summaries and malformed date filters do not crash', function () {
    $this->travelTo(Carbon::parse('2026-12-11 21:00:00', 'Asia/Kolkata'));

    $staff = User::factory()->create();
    $patient = Patient::factory()->create();

    MedicineBooking::factory()->completed()->create([
        'patient_id' => $patient->id,
        'created_at' => Carbon::parse('2026-12-11 20:45:00', 'Asia/Kolkata'),
        'fulfilled_at' => Carbon::parse('2026-12-11 20:55:00', 'Asia/Kolkata'),
    ]);

    $this->actingAs($staff)
        ->get(route('admin.medicine-bookings.all', [
            'date_from' => '2026-12-11',
            'date_to' => '2026-12-11',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.today', 1)
            ->has('bookings.data', 1)
        );

    // Malformed date_from / date_to must be ignored gracefully (HTTP 200, not 500)
    $this->actingAs($staff)
        ->get(route('admin.medicine-bookings.all', [
            'date_from' => 'not-a-valid-date',
            'date_to' => '2026-02-31',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.total', 1)
            ->has('bookings.data', 1)
        );
});

test('medicine booking fulfill preserves omitted medicines, prevents reactivating cancelled booking over active one, and sendToCourier rejects pickup or cancelled bookings', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();

    $medicine = Medicine::create(['name' => 'RHUS TOX']);
    $category = Category::create(['name' => '200C']);
    $size = Size::create(['name' => '2 dram']);
    $stock = MedicineStock::create([
        'medicine_id' => $medicine->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => 10,
    ]);

    $pickupBooking = MedicineBooking::factory()->ready()->create([
        'patient_id' => $patient->id,
        'fulfillment_type' => MedicineBooking::FULFILLMENT_PICKUP,
        'medicines' => [
            ['id' => "{$medicine->id} | {$category->id} | {$size->id}", 'label' => 'RHUS TOX | 200C | 2 dram', 'name' => 'RHUS TOX', 'category' => '200C', 'size' => '2 dram', 'quantity' => 2],
        ],
    ]);

    // 1. Dispense pickup booking (stock 10 -> 8)
    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.bookings.update', $pickupBooking), [
            'medicines' => [
                ['name' => 'RHUS TOX', 'category' => '200C', 'size' => '2 dram', 'quantity' => 2],
            ],
            'amount' => 400,
            'payment_type' => 'Cash',
        ])
        ->assertRedirect();

    expect($stock->fresh()->quantity)->toBe(8);

    // 2. Partial update omitting `medicines` must preserve existing medicines and NOT restore stock
    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $pickupBooking), [
            'status' => MedicineBooking::STATUS_COMPLETED,
            'staff_notes' => 'Checked follow up note only',
        ])
        ->assertRedirect();

    expect($stock->fresh()->quantity)->toBe(8)
        ->and($pickupBooking->fresh()->medicines)->toHaveCount(1)
        ->and($pickupBooking->fresh()->stock_deducted)->toBeTrue()
        ->and($pickupBooking->fresh()->staff_notes)->toBe('Checked follow up note only');

    // 3. sendToCourier rejects pickup bookings and cancelled courier bookings
    $this->actingAs($staff)
        ->post(route('admin.medicine-bookings.send-to-courier', $pickupBooking))
        ->assertSessionHasErrors('fulfillment_type');

    $cancelledCourier = MedicineBooking::factory()->courier()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_CANCELLED,
    ]);

    $this->actingAs($staff)
        ->post(route('admin.medicine-bookings.send-to-courier', $cancelledCourier))
        ->assertSessionHasErrors('status');

    expect(CourierParcel::count())->toBe(0);

    // 4. Cannot reactivate a cancelled booking when patient already has another active booking
    MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_PENDING,
    ]);

    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $cancelledCourier), [
            'status' => MedicineBooking::STATUS_PENDING,
        ])
        ->assertSessionHasErrors('status');

    expect($cancelledCourier->fresh()->status)->toBe(MedicineBooking::STATUS_CANCELLED);
});

test('medicine booking details endpoint returns detailed booking and clinical history for booking desk popup', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Ramesh Kulkarni']);

    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => now()->subDays(14)->toDateString(),
        'status' => 'complete',
        'chief_complaint' => 'Chronic sinus congestion',
        'medicines' => ['KALI BICH | 200C | 2 dram'],
        'days_prescription' => 15,
    ]);

    $booking = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_PENDING,
        'improvement_percentage' => 75,
        'complaints' => 'Mild morning sneezing',
        'medication_instructions' => '4 pills twice daily',
    ]);

    $this->getJson(route('admin.medicine-bookings.details', $booking))
        ->assertUnauthorized();

    $this->actingAs($staff)
        ->getJson(route('admin.medicine-bookings.details', $booking))
        ->assertOk()
        ->assertJsonPath('booking.id', $booking->id)
        ->assertJsonPath('booking.patientName', 'Ramesh Kulkarni')
        ->assertJsonPath('booking.improvementPercentage', 75)
        ->assertJsonPath('booking.medicationInstructions', '4 pills twice daily')
        ->assertJsonCount(1, 'patientHistory')
        ->assertJsonStructure(['booking', 'patientHistory', 'clinicToday']);
});

test('medicine booking update and destroy redirect back to booking desk medicines tab', function () {
    Event::fake([MedicineBookingUpdated::class]);

    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Meera Joshi']);

    $booking = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'fulfillment_type' => MedicineBooking::FULFILLMENT_PICKUP,
        'status' => MedicineBooking::STATUS_PENDING,
        'improvement_percentage' => 70,
        'requested_days' => 15,
        'complaints' => 'Refill request',
    ]);

    // Update (send to Medicine Tracking) from Booking Desk
    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $booking), [
            'status' => MedicineBooking::STATUS_READY,
            'medicines' => [
                ['name' => 'ARNICA', 'category' => '200C', 'size' => '30ml', 'quantity' => 1],
            ],
            'days_prescription' => 15,
            'amount' => 350,
            'medication_instructions' => 'Twice daily',
        ])
        ->assertRedirect(route('booking', ['tab' => 'medicines']));

    expect($booking->fresh()->status)->toBe(MedicineBooking::STATUS_READY)
        ->and((float) $booking->fresh()->amount)->toBe(350.0);

    // Destroy from Booking Desk
    $this->actingAs($staff)
        ->delete(route('admin.medicine-bookings.destroy', $booking))
        ->assertRedirect(route('booking', ['tab' => 'medicines']));

    expect(MedicineBooking::find($booking->id))->toBeNull();
});

test('admin book medicine page loads and stores clinic pickup or courier requests, blocking duplicate active bookings', function () {
    Event::fake([MedicineBookingUpdated::class]);

    $this->get(route('admin.medicine-bookings.book'))->assertRedirect(route('login'));

    $staff = User::factory()->create();
    $patient = Patient::factory()->create([
        'name' => 'Kavita Rao',
        'address' => '18 Civil Lines',
        'city' => 'Nagpur',
    ]);
    $dependent = Patient::factory()->create([
        'name' => 'Aarav Rao',
        'parent_id' => $patient->id,
    ]);

    $this->actingAs($staff)
        ->get(route('admin.medicine-bookings.book'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/BookMedicine')
            ->has('today')
        );

    // Courier request requires delivery address and patient relief percentage
    $this->actingAs($staff)
        ->post(route('admin.medicine-bookings.book.store'), [
            'patient_id' => $patient->id,
            'fulfillment_type' => 'courier',
            'requested_days' => 15,
            'delivery_address' => '',
        ])
        ->assertSessionHasErrors(['delivery_address', 'improvement_percentage']);

    // Out-of-range relief percentage is rejected
    $this->actingAs($staff)
        ->post(route('admin.medicine-bookings.book.store'), [
            'patient_id' => $patient->id,
            'fulfillment_type' => 'pickup',
            'improvement_percentage' => 110,
            'requested_days' => 15,
        ])
        ->assertSessionHasErrors('improvement_percentage');

    // Valid booking succeeds, broadcasts, and redirects to Booking Desk Medicine Requests tab
    $this->actingAs($staff)
        ->post(route('admin.medicine-bookings.book.store'), [
            'patient_id' => $patient->id,
            'fulfillment_type' => 'courier',
            'improvement_percentage' => 80,
            'requested_days' => 15,
            'delivery_address' => '18 Civil Lines, Nagpur',
            'complaints' => 'Phone refill request',
        ])
        ->assertRedirect(route('booking', ['tab' => 'medicines']));

    $booking = MedicineBooking::where('patient_id', $patient->id)->firstOrFail();
    expect($booking->booked_by_user_id)->toBe($staff->id)
        ->and($booking->fulfillment_type)->toBe(MedicineBooking::FULFILLMENT_COURIER)
        ->and($booking->improvement_percentage)->toBe(80)
        ->and($booking->requested_days)->toBe(15)
        ->and($booking->delivery_address)->toBe('18 Civil Lines, Nagpur')
        ->and($booking->status)->toBe(MedicineBooking::STATUS_PENDING);

    Event::assertDispatched(MedicineBookingUpdated::class);

    // Patient search returns active_medicine_booking for parent and null for dependent
    $searchResponse = $this->actingAs($staff)
        ->getJson(route('admin.patients.search', ['query' => 'Kavita Rao']))
        ->assertOk();

    $kavitaRow = collect($searchResponse->json())->firstWhere('id', $patient->id);
    expect($kavitaRow)->not->toBeNull()
        ->and($kavitaRow['active_medicine_booking']['id'] ?? null)->toBe($booking->id)
        ->and($kavitaRow['children'][0]['id'] ?? null)->toBe($dependent->id)
        ->and($kavitaRow['children'][0]['active_medicine_booking'] ?? null)->toBeNull();

    // Duplicate active booking for same patient is rejected
    $this->actingAs($staff)
        ->post(route('admin.medicine-bookings.book.store'), [
            'patient_id' => $patient->id,
            'fulfillment_type' => 'pickup',
            'improvement_percentage' => 50,
            'requested_days' => 4,
        ])
        ->assertSessionHasErrors('patient_id');

    expect(MedicineBooking::where('patient_id', $patient->id)->count())->toBe(1);
});

test('medicine booking details expose patient date of birth and patient history timeline includes medicine bookings', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create([
        'name' => 'Rohan Kulkarni',
        'date_of_birth' => '1991-05-14',
    ]);

    $booking = MedicineBooking::create([
        'patient_id' => $patient->id,
        'fulfillment_type' => MedicineBooking::FULFILLMENT_COURIER,
        'improvement_percentage' => 75,
        'status' => MedicineBooking::STATUS_READY,
        'requested_days' => 15,
        'days_prescription' => 15,
        'complaints' => 'Mild dry cough at night',
        'delivery_address' => '42 FC Road, Pune',
        'medication_instructions' => '4 pills twice daily',
        'medicines' => [
            [
                'id' => 'ARSENIC ALB | 200C | 30ML',
                'label' => 'ARSENIC ALB | 200C | 30ML',
                'name' => 'Arsenic Alb',
                'category' => '200C',
                'size' => '30ml',
                'quantity' => 1,
            ],
        ],
        'amount' => 450,
        'payment_status' => 'unpaid',
    ]);

    $this->actingAs($staff)
        ->getJson(route('admin.medicine-bookings.details', $booking))
        ->assertOk()
        ->assertJsonPath('booking.dateOfBirth', '1991-05-14');

    $historyResponse = $this->actingAs($staff)
        ->getJson(route('admin.patients.history', $patient))
        ->assertOk();

    $timeline = collect($historyResponse->json('timeline'));
    $medicineEntry = $timeline->firstWhere('type', 'medicine_booking');

    expect($timeline)->not->toBeEmpty();
    expect($medicineEntry)->not->toBeNull()
        ->and($medicineEntry['id'])->toBe($booking->id)
        ->and($medicineEntry['fulfillment_label'])->toBe('Courier Delivery')
        ->and($medicineEntry['improvement_percentage'])->toBe(75)
        ->and($medicineEntry['complaints'])->toBe('Mild dry cough at night')
        ->and($medicineEntry['medication_instructions'])->toBe('4 pills twice daily')
        ->and($medicineEntry['medicines'])->toHaveCount(1);
});

test('medicine booking details update requires amount for saving or sending to tracking but allows zero amount and cancellation without amount', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();

    $booking = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_PENDING,
        'amount' => null,
    ]);

    // 1. Sending to Medicine Tracking without amount & medicines reports both validation errors
    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $booking), [
            'status' => MedicineBooking::STATUS_READY,
            'medicines' => [],
            'amount' => null,
        ])
        ->assertSessionHasErrors(['amount', 'medicines']);

    // 2. Saving draft with empty amount fails validation
    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $booking), [
            'status' => MedicineBooking::STATUS_PENDING,
            'medicines' => [],
            'amount' => null,
        ])
        ->assertSessionHasErrors('amount');

    // 3. Sending to Medicine Tracking with medicines and zero amount succeeds
    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $booking), [
            'status' => MedicineBooking::STATUS_READY,
            'medicines' => [
                ['name' => 'ARNICA', 'category' => '200C', 'size' => '2 dram', 'quantity' => 1],
            ],
            'amount' => 0,
        ])
        ->assertRedirect(route('booking', ['tab' => 'medicines']));

    expect($booking->fresh()->amount)->toBe('0.00')
        ->and($booking->fresh()->status)->toBe(MedicineBooking::STATUS_READY);

    // 4. Cancelling a pending booking without an amount is allowed
    $pendingWithoutAmount = MedicineBooking::factory()->create([
        'patient_id' => Patient::factory()->create()->id,
        'status' => MedicineBooking::STATUS_PENDING,
        'amount' => null,
    ]);

    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $pendingWithoutAmount), [
            'status' => MedicineBooking::STATUS_CANCELLED,
            'medicines' => [],
            'amount' => null,
        ])
        ->assertRedirect();

    expect($pendingWithoutAmount->fresh()->status)->toBe(MedicineBooking::STATUS_CANCELLED);
});

test('admin medicine booking saves, updates, searches, and exposes chief complaint across booking desk, registry, receipt, and history', function () {
    Event::fake([MedicineBookingUpdated::class]);

    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Meera Joshi']);

    // 1. Admin creates a medicine booking with chief_complaint and 0% relief from Book Medicine
    $this->actingAs($staff)
        ->post(route('admin.medicine-bookings.book.store'), [
            'patient_id' => $patient->id,
            'fulfillment_type' => MedicineBooking::FULFILLMENT_PICKUP,
            'improvement_percentage' => 0,
            'requested_days' => 15,
            'chief_complaint' => '  Chronic migraine with right temporal throbbing  ',
            'complaints' => 'Mild eye strain',
        ])
        ->assertRedirect(route('booking', ['tab' => 'medicines']));

    /** @var MedicineBooking $booking */
    $booking = MedicineBooking::query()->where('patient_id', $patient->id)->firstOrFail();

    expect($booking->chief_complaint)->toBe('Chronic migraine with right temporal throbbing')
        ->and($booking->complaints)->toBe('Mild eye strain')
        ->and($booking->improvement_percentage)->toBe(0);

    // 2. Booking Desk details endpoint returns chiefComplaint
    $this->actingAs($staff)
        ->getJson(route('admin.medicine-bookings.details', $booking))
        ->assertOk()
        ->assertJsonPath('booking.chiefComplaint', 'Chronic migraine with right temporal throbbing')
        ->assertJsonPath('booking.complaints', 'Mild eye strain');

    // 3. Doctor updates chief_complaint and sends to Medicine Tracking
    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $booking), [
            'status' => MedicineBooking::STATUS_READY,
            'chief_complaint' => 'Cervical spondylosis with radiating shoulder pain',
            'medicines' => [
                ['name' => 'RHUS TOX', 'category' => '200C', 'size' => '2 dram', 'quantity' => 1],
            ],
            'days_prescription' => 15,
            'amount' => 400,
        ])
        ->assertRedirect(route('booking', ['tab' => 'medicines']));

    expect($booking->fresh()->chief_complaint)->toBe('Cervical spondylosis with radiating shoulder pain');

    // 4. Counter dispenses from Medicine Tracking without sending chief_complaint -> preserves existing chief_complaint
    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.bookings.update', $booking), [
            'medicines' => [
                ['name' => 'RHUS TOX', 'category' => '200C', 'size' => '2 dram', 'quantity' => 1],
            ],
            'amount' => 400,
            'payment_type' => 'Cash',
        ])
        ->assertRedirect(route('admin.medicine-tracking', ['tab' => 'bookings']));

    expect($booking->fresh()->chief_complaint)->toBe('Cervical spondylosis with radiating shoulder pain')
        ->and($booking->fresh()->status)->toBe(MedicineBooking::STATUS_COMPLETED);

    // 5. All Medicine Bookings search matches chief_complaint and exposes chiefComplaint
    $this->actingAs($staff)
        ->get(route('admin.medicine-bookings.all', ['search' => 'Cervical spondylosis']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/AllMedicineBookings')
            ->has('bookings.data', 1)
            ->where('bookings.data.0.id', $booking->id)
            ->where('bookings.data.0.chiefComplaint', 'Cervical spondylosis with radiating shoulder pain')
        );

    // 6. Receipt includes chief_complaint
    $this->actingAs($staff)
        ->get(route('admin.medicine-bookings.receipt', $booking))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/medicine-bookings/Receipt')
            ->where('booking.chief_complaint', 'Cervical spondylosis with radiating shoulder pain')
        );

    // 7. Patient history sidebar & medicine-history endpoints expose chief complaint
    $this->actingAs($staff)
        ->getJson(route('admin.patients.history', $patient))
        ->assertOk()
        ->assertJsonPath('timeline.0.type', 'medicine_booking')
        ->assertJsonPath('timeline.0.chief_complaint', 'Cervical spondylosis with radiating shoulder pain');

    $this->actingAs($staff)
        ->getJson(route('admin.patients.medicine-history', $patient))
        ->assertOk()
        ->assertJsonPath('entries.0.source', 'medicine_booking')
        ->assertJsonPath('entries.0.chiefComplaint', 'Cervical spondylosis with radiating shoulder pain');

    // 8. Subsequent medicine booking's clinical history sidebar includes Chief Complaint from past booking
    $followUpBooking = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_PENDING,
    ]);

    $this->actingAs($staff)
        ->getJson(route('admin.medicine-bookings.details', $followUpBooking))
        ->assertOk()
        ->assertJsonPath('patientHistory.0.source', 'medicine_booking')
        ->assertJsonPath('patientHistory.0.complaints.0.label', 'Chief Complaint')
        ->assertJsonPath('patientHistory.0.complaints.0.text', 'Cervical spondylosis with radiating shoulder pain');
});
