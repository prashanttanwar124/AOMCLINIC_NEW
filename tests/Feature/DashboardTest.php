<?php

use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\CourierParcel;
use App\Models\MedicineBooking;
use App\Models\MissedAppointment;
use App\Models\Patient;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Dashboard')
            ->has('referenceDate')
            ->has('referenceDateLabel')
            ->has('isReferenceToday')
            ->has('stats')
            ->has('referenceSessionSplit')
            ->has('operationsPulse')
            ->has('chartData')
            ->has('analyticsSummary')
            ->has('sessionSplit')
            ->has('visitTypeSplit')
            ->has('paymentBreakdown')
            ->has('queueBreakdown')
            ->has('lowStockMedicines')
            ->has('recentAppointments')
        );
});

test('dashboard exposes live operations pulse metrics for clinical staff', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['booking_blocked' => true]);
    $today = BookingSetting::clinicToday()->toDateString();

    MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_PENDING,
        'follow_up_date' => $today,
        'follow_up_message_sent' => false,
        'follow_up_reminder_blocked' => false,
    ]);

    MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_READY,
    ]);

    CourierParcel::query()->create([
        'patient_id' => $patient->id,
        'parcel_status' => 'packed',
        'parcel_date' => $today,
        'amount' => 300,
        'payment_status' => 'unpaid',
    ]);

    MissedAppointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
    ]);

    $this->actingAs($staff)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Dashboard')
            ->where('operationsPulse.pendingMedicineRequests', 1)
            ->where('operationsPulse.readyForPharmacy', 1)
            ->where('operationsPulse.activeCourierParcels', 1)
            ->where('operationsPulse.pendingFollowUpsToday', 1)
            ->where('operationsPulse.missedLast7Days', 1)
            ->where('operationsPulse.blockedAccounts', 1)
        );
});

test('dashboard collected revenue includes medicine bookings and ignores records not yet submitted in medicine tracking', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();
    $today = BookingSetting::clinicToday()->toDateString();

    // 1. Unsubmitted Appointment (doctor set amount in Booking Desk, NOT submitted in Medicine Tracking) => ₹0 collected
    $unsubmittedApt = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 1,
        'status' => 'complete',
        'medicine_status' => false,
        'amount' => '450',
        'paid_amount' => null,
        'payment_type' => 'Cash',
        'payment_status' => 'unpaid',
    ]);

    expect($unsubmittedApt->collectedAmount())->toBe(0.0)
        ->and($unsubmittedApt->effectivePaymentStatus())->toBe('unpaid');

    // 2. Unsubmitted Medicine Booking (ready in Medicine Tracking, NOT submitted yet) => ₹0 collected
    $unsubmittedBooking = MedicineBooking::factory()->ready()->create([
        'patient_id' => $patient->id,
        'amount' => '350.00',
        'paid_amount' => null,
        'payment_type' => null,
        'payment_status' => MedicineBooking::PAYMENT_STATUS_UNPAID,
    ]);

    expect($unsubmittedBooking->collectedAmount())->toBe(0.0);

    // Neither unsubmitted record should count toward collected revenue
    $this->actingAs($staff)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Dashboard')
            ->where('stats.referenceDateRevenue', 0)
            ->where('stats.referenceDateAppointmentRevenue', 0)
            ->where('stats.referenceDateMedicineBookingRevenue', 0)
            ->where('analyticsSummary.weeklyRevenueTotal', 0)
            ->where('paymentBreakdown', [])
        );

    // 3. Submitted Appointment in Medicine Tracking (Cash ₹500)
    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 2,
        'status' => 'complete',
        'medicine_status' => true,
        'amount' => '500',
        'paid_amount' => 500,
        'payment_type' => 'Cash',
        'payment_status' => 'paid',
    ]);

    // 4. Submitted Pickup Medicine Booking in Medicine Tracking (UPI ₹300)
    MedicineBooking::factory()->completed()->create([
        'patient_id' => $patient->id,
        'amount' => '300.00',
        'paid_amount' => 300,
        'payment_type' => 'UPI',
        'payment_status' => MedicineBooking::PAYMENT_STATUS_PAID,
        'fulfilled_at' => BookingSetting::clinicNow(),
    ]);

    // 5. Submitted Courier Medicine Booking with Partial Balance (paid ₹150 Cash, ₹250 due)
    MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'fulfillment_type' => MedicineBooking::FULFILLMENT_COURIER,
        'status' => MedicineBooking::STATUS_DISPATCHED,
        'amount' => '400.00',
        'paid_amount' => 150,
        'payment_type' => 'Balance',
        'payment_status' => MedicineBooking::PAYMENT_STATUS_PARTIAL,
        'fulfilled_at' => BookingSetting::clinicNow(),
    ]);

    // Collected revenue = 500 (Appointment) + 300 (Completed Medicine) + 150 (Dispatched Partial Medicine) = 950
    // Unsubmitted Appointment (450) and Ready Medicine Booking (350) are excluded!
    $this->actingAs($staff)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Dashboard')
            ->where('stats.referenceDateRevenue', 950)
            ->where('stats.referenceDateAppointmentRevenue', 500)
            ->where('stats.referenceDateMedicineBookingRevenue', 450)
            ->where('analyticsSummary.weeklyRevenueTotal', 950)
            ->where('stats.pendingBalanceTotal', 250)
            ->where('stats.pendingBalanceCount', 1)
        );
});
