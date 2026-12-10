<?php

use App\Events\MedicineBookingUpdated;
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
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

test('guest users are redirected to login from admin medicine bookings routes', function () {
    $this->get(route('admin.medicine-bookings'))->assertRedirect(route('login'));
    $this->post(route('admin.medicine-bookings.store'), [])->assertRedirect(route('login'));
});

test('admin medicine bookings workspace loads patient clinical history with appointments, complaints, past bookings, and parcels', function () {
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
        'complaints' => 'Repeat course for acidity',
        'medicines' => [
            ['id' => 'NUX VOMICA | 30C | 2 dram', 'label' => 'NUX VOMICA | 30C | 2 dram', 'name' => 'NUX VOMICA', 'category' => '30C', 'size' => '2 dram', 'quantity' => 1],
        ],
    ]);

    $activeBooking = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_PENDING,
        'complaints' => 'Back, Neck, Shoulder, Hand, Hip, Leg & Foot Pain',
    ]);

    $this->actingAs($staff)
        ->get(route('admin.medicine-bookings', ['selected' => $activeBooking->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/MedicineBookings')
            ->where('selectedBooking.id', $activeBooking->id)
            ->where('selectedBooking.patientName', 'Suresh Deshmukh')
            ->has('patientHistory', 3)
            ->where('summary.pending', 1)
        );
});

test('admin can create a walk-in or phone medicine booking', function () {
    Event::fake([MedicineBookingUpdated::class]);

    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Kavita Rao']);
    $today = BookingSetting::clinicToday()->toDateString();

    $this->actingAs($staff)
        ->post(route('admin.medicine-bookings.store'), [
            'patient_id' => $patient->id,
            'request_type' => 'repeat',
            'fulfillment_type' => 'pickup',
            'preferred_date' => $today,
            'preferred_session' => 'evening',
            'requested_days' => 15,
            'complaints' => 'Phone refill request',
        ])
        ->assertRedirect();

    $booking = MedicineBooking::where('patient_id', $patient->id)->first();
    expect($booking)->not->toBeNull()
        ->and($booking->booked_by_user_id)->toBe($staff->id)
        ->and($booking->complaints)->toBe('Phone refill request')
        ->and($booking->status)->toBe(MedicineBooking::STATUS_PENDING);

    Event::assertDispatched(MedicineBookingUpdated::class);
});

test('admin dispensing medicines atomically deducts MedicineStock, computes edit deltas, rejects insufficient stock, and restores on cancel or delete', function () {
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

    // 1. Mark Ready with quantity 3 -> stock drops from 10 to 7
    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $booking), [
            'status' => MedicineBooking::STATUS_READY,
            'medicines' => [
                ['name' => 'ARNICA', 'category' => '200C', 'size' => '2 dram', 'quantity' => 3],
            ],
            'days_prescription' => 15,
            'medication_instructions' => '4 pills twice a day',
            'amount' => 350,
            'payment_type' => 'UPI',
            'payment_status' => 'paid',
        ])
        ->assertRedirect();

    expect($stock->fresh()->quantity)->toBe(7)
        ->and($booking->fresh()->stock_deducted)->toBeTrue()
        ->and($booking->fresh()->status)->toBe(MedicineBooking::STATUS_READY)
        ->and($booking->fresh()->fulfilled_by_user_id)->toBe($staff->id);

    // 2. Edit quantity from 3 to 5 and mark completed -> delta is +2 -> stock drops from 7 to 5
    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $booking), [
            'status' => MedicineBooking::STATUS_COMPLETED,
            'medicines' => [
                ['name' => 'ARNICA', 'category' => '200C', 'size' => '2 dram', 'quantity' => 5],
            ],
            'days_prescription' => 30,
            'amount' => 500,
            'payment_type' => 'UPI',
            'payment_status' => 'paid',
        ])
        ->assertRedirect();

    expect($stock->fresh()->quantity)->toBe(5);

    // 3. Try exceeding remaining stock (requesting 20 when only 5 left + 5 held = 10 max) -> rejected
    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $booking), [
            'status' => MedicineBooking::STATUS_COMPLETED,
            'medicines' => [
                ['name' => 'ARNICA', 'category' => '200C', 'size' => '2 dram', 'quantity' => 20],
            ],
            'payment_status' => 'paid',
        ])
        ->assertSessionHasErrors('medicines');

    expect($stock->fresh()->quantity)->toBe(5);

    // 4. Cancel booking -> restores all 5 back to 10
    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $booking), [
            'status' => MedicineBooking::STATUS_CANCELLED,
            'medicines' => [
                ['name' => 'ARNICA', 'category' => '200C', 'size' => '2 dram', 'quantity' => 5],
            ],
            'payment_status' => 'unpaid',
        ])
        ->assertRedirect();

    expect($stock->fresh()->quantity)->toBe(10)
        ->and($booking->fresh()->stock_deducted)->toBeFalse();

    // 5. Re-dispense 2 and delete booking -> stock drops to 8 then restores back to 10 on delete
    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $booking), [
            'status' => MedicineBooking::STATUS_READY,
            'medicines' => [
                ['name' => 'ARNICA', 'category' => '200C', 'size' => '2 dram', 'quantity' => 2],
            ],
            'payment_status' => 'paid',
        ])
        ->assertRedirect();

    expect($stock->fresh()->quantity)->toBe(8);

    $this->actingAs($staff)
        ->delete(route('admin.medicine-bookings.destroy', $booking))
        ->assertRedirect(route('admin.medicine-bookings'));

    expect(MedicineBooking::find($booking->id))->toBeNull()
        ->and($stock->fresh()->quantity)->toBe(10);
});

test('admin can send a courier medicine booking to Courier Parcels idempotently', function () {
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
        ->assertRedirect(route('admin.medicine-bookings', ['selected' => $booking->id]));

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
});

test('admin can render printable receipt for a medicine booking and unified patient medicine history includes completed bookings', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Deepa Nair']);

    $booking = MedicineBooking::factory()->completed()->create([
        'patient_id' => $patient->id,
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

test('admin medicine booking supports Net Banking, Not Applicable, and marks Balance as unpaid', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();

    $booking = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_PENDING,
    ]);

    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $booking), [
            'status' => MedicineBooking::STATUS_READY,
            'medicines' => [],
            'amount' => 300,
            'payment_type' => 'Balance',
            'payment_status' => 'paid',
        ])
        ->assertRedirect();

    $booking->refresh();
    expect($booking->payment_type)->toBe('Balance')
        ->and($booking->payment_status)->toBe('unpaid');

    $this->actingAs($staff)
        ->patch(route('admin.medicine-bookings.update', $booking), [
            'status' => MedicineBooking::STATUS_COMPLETED,
            'medicines' => [],
            'amount' => 300,
            'payment_type' => 'Net Banking',
            'payment_status' => 'paid',
        ])
        ->assertRedirect();

    $booking->refresh();
    expect($booking->payment_type)->toBe('Net Banking')
        ->and($booking->payment_status)->toBe('paid');
});
