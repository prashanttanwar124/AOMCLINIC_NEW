<?php

use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\CourierParcel;
use App\Models\MedicineBooking;
use App\Models\Patient;
use App\Models\PaymentTransaction;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

test('medicine tracking appointment supports full balance and upfront partial payment with validation', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();
    $today = BookingSetting::clinicToday()->toDateString();

    $fullBalanceApt = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 1,
        'status' => 'complete',
        'medicine_status' => false,
        'amount' => '500',
    ]);

    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.update', $fullBalanceApt), [
            'medicines' => [['name' => 'Arnica', 'category' => '200C', 'size' => '2 dram', 'quantity' => 1]],
            'amount' => 500,
            'payment_type' => 'Balance',
        ])
        ->assertRedirect(route('admin.medicine-tracking'));

    $fullBalanceApt->refresh();
    expect((float) $fullBalanceApt->paid_amount)->toBe(0.0)
        ->and($fullBalanceApt->payment_status)->toBe('unpaid')
        ->and($fullBalanceApt->balanceDue())->toBe(500.0)
        ->and($fullBalanceApt->paymentTransactions()->count())->toBe(0);

    $partialApt = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 2,
        'status' => 'complete',
        'medicine_status' => false,
        'amount' => '500',
    ]);

    // Validation: partial amount requires payment method
    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.update', $partialApt), [
            'medicines' => [['name' => 'Arnica', 'category' => '200C', 'size' => '2 dram', 'quantity' => 1]],
            'amount' => 500,
            'payment_type' => 'Balance',
            'paid_amount' => 200,
        ])
        ->assertSessionHasErrors('paid_payment_method');

    // Validation: partial amount cannot equal or exceed total bill
    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.update', $partialApt), [
            'medicines' => [['name' => 'Arnica', 'category' => '200C', 'size' => '2 dram', 'quantity' => 1]],
            'amount' => 500,
            'payment_type' => 'Balance',
            'paid_amount' => 500,
            'paid_payment_method' => 'Cash',
        ])
        ->assertSessionHasErrors('paid_amount');

    // Valid upfront partial payment
    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.update', $partialApt), [
            'medicines' => [['name' => 'Arnica', 'category' => '200C', 'size' => '2 dram', 'quantity' => 1]],
            'amount' => 500,
            'payment_type' => 'Balance',
            'paid_amount' => 200,
            'paid_payment_method' => 'Cash',
        ])
        ->assertRedirect(route('admin.medicine-tracking'));

    $partialApt->refresh();
    expect((float) $partialApt->paid_amount)->toBe(200.0)
        ->and($partialApt->payment_status)->toBe('partial')
        ->and($partialApt->balanceDue())->toBe(300.0)
        ->and($partialApt->payment_settled_at)->toBeNull();

    $txn = $partialApt->paymentTransactions()->first();
    expect($txn)->not->toBeNull()
        ->and((float) $txn->amount)->toBe(200.0)
        ->and($txn->payment_method)->toBe('Cash')
        ->and($txn->kind)->toBe(PaymentTransaction::KIND_INITIAL)
        ->and($txn->collected_by_user_id)->toBe($staff->id);
});

test('medicine tracking booking supports upfront partial payment and validation', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();

    $booking = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'fulfillment_type' => MedicineBooking::FULFILLMENT_PICKUP,
        'status' => MedicineBooking::STATUS_READY,
        'amount' => '600.00',
        'medicines' => [['name' => 'Sulphur', 'category' => '30C', 'size' => '2 dram', 'quantity' => 1]],
    ]);

    // Missing paid_payment_method rejected
    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.bookings.update', $booking), [
            'medicines' => [['name' => 'Sulphur', 'category' => '30C', 'size' => '2 dram', 'quantity' => 1]],
            'amount' => 600,
            'payment_type' => 'Balance',
            'paid_amount' => 250,
        ])
        ->assertSessionHasErrors('paid_payment_method');

    // paid_amount >= amount rejected
    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.bookings.update', $booking), [
            'medicines' => [['name' => 'Sulphur', 'category' => '30C', 'size' => '2 dram', 'quantity' => 1]],
            'amount' => 600,
            'payment_type' => 'Balance',
            'paid_amount' => 600,
            'paid_payment_method' => 'UPI',
        ])
        ->assertSessionHasErrors('paid_amount');

    // Valid upfront partial payment
    $this->actingAs($staff)
        ->patch(route('admin.medicine-tracking.bookings.update', $booking), [
            'medicines' => [['name' => 'Sulphur', 'category' => '30C', 'size' => '2 dram', 'quantity' => 1]],
            'amount' => 600,
            'payment_type' => 'Balance',
            'paid_amount' => 250,
            'paid_payment_method' => 'UPI',
        ])
        ->assertRedirect(route('admin.medicine-tracking', ['tab' => 'bookings']));

    $booking->refresh();
    expect($booking->status)->toBe(MedicineBooking::STATUS_COMPLETED)
        ->and((float) $booking->paid_amount)->toBe(250.0)
        ->and($booking->payment_status)->toBe(MedicineBooking::PAYMENT_STATUS_PARTIAL)
        ->and($booking->balanceDue())->toBe(350.0)
        ->and($booking->payment_settled_at)->toBeNull();

    $txn = $booking->paymentTransactions()->first();
    expect($txn)->not->toBeNull()
        ->and((float) $txn->amount)->toBe(250.0)
        ->and($txn->payment_method)->toBe('UPI')
        ->and($txn->kind)->toBe(PaymentTransaction::KIND_INITIAL);
});

test('staff can settle balances in multiple installments across appointments, medicine bookings, and standalone parcels', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();
    $today = BookingSetting::clinicToday()->toDateString();

    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'status' => 'complete',
        'medicine_status' => true,
        'amount' => '500',
        'paid_amount' => 0,
        'payment_type' => 'Balance',
        'payment_status' => 'unpaid',
    ]);

    // Installment 1: ₹200 Cash
    $this->actingAs($staff)
        ->postJson(route('admin.balances.settle', ['source' => 'appointment', 'recordId' => $appointment->id]), [
            'amount' => 200,
            'payment_method' => 'Cash',
            'notes' => 'First installment',
        ])
        ->assertOk()
        ->assertJsonPath('settlement.paidAmount', 200)
        ->assertJsonPath('settlement.balanceDue', 300)
        ->assertJsonPath('settlement.paymentStatus', 'partial')
        ->assertJsonPath('settlement.fullySettled', false);

    $appointment->refresh();
    expect((float) $appointment->paid_amount)->toBe(200.0)
        ->and($appointment->payment_status)->toBe('partial')
        ->and($appointment->payment_settled_at)->toBeNull();

    // Installment 2: ₹300 UPI -> fully settled
    $this->actingAs($staff)
        ->postJson(route('admin.balances.settle', ['source' => 'appointment', 'recordId' => $appointment->id]), [
            'amount' => 300,
            'payment_method' => 'UPI',
            'notes' => 'Final settlement',
        ])
        ->assertOk()
        ->assertJsonPath('settlement.paidAmount', 500)
        ->assertJsonPath('settlement.balanceDue', 0)
        ->assertJsonPath('settlement.paymentStatus', 'paid')
        ->assertJsonPath('settlement.fullySettled', true);

    $appointment->refresh();
    expect((float) $appointment->paid_amount)->toBe(500.0)
        ->and($appointment->payment_status)->toBe('paid')
        ->and($appointment->payment_type)->toBe('UPI')
        ->and($appointment->payment_settled_at)->not->toBeNull()
        ->and($appointment->paymentTransactions()->count())->toBe(2);

    // Medicine booking partial -> paid
    $booking = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_COMPLETED,
        'amount' => '600.00',
        'paid_amount' => 250,
        'payment_type' => 'Balance',
        'payment_status' => MedicineBooking::PAYMENT_STATUS_PARTIAL,
    ]);

    $this->actingAs($staff)
        ->postJson(route('admin.balances.settle', ['source' => 'medicine_booking', 'recordId' => $booking->id]), [
            'amount' => 350,
            'payment_method' => 'Net Banking',
        ])
        ->assertOk()
        ->assertJsonPath('settlement.fullySettled', true);

    $booking->refresh();
    expect((float) $booking->paid_amount)->toBe(600.0)
        ->and($booking->payment_status)->toBe(MedicineBooking::PAYMENT_STATUS_PAID)
        ->and($booking->payment_type)->toBe('Net Banking')
        ->and($booking->payment_settled_at)->not->toBeNull();

    // Standalone courier parcel unpaid -> partial -> paid
    $parcel = CourierParcel::query()->create([
        'patient_id' => $patient->id,
        'parcel_date' => $today,
        'parcel_status' => 'dispatched',
        'amount' => '400.00',
        'paid_amount' => 0,
        'payment_status' => 'unpaid',
        'payment_type' => 'Balance',
    ]);

    $this->actingAs($staff)
        ->postJson(route('admin.balances.settle', ['source' => 'courier_parcel', 'recordId' => $parcel->id]), [
            'amount' => 150,
            'payment_method' => 'Cash',
        ])
        ->assertOk()
        ->assertJsonPath('settlement.paymentStatus', 'partial')
        ->assertJsonPath('settlement.balanceDue', 250);

    $this->actingAs($staff)
        ->postJson(route('admin.balances.settle', ['source' => 'courier_parcel', 'recordId' => $parcel->id]), [
            'amount' => 250,
            'payment_method' => 'UPI',
        ])
        ->assertOk()
        ->assertJsonPath('settlement.paymentStatus', 'paid')
        ->assertJsonPath('settlement.balanceDue', 0);

    $parcel->refresh();
    expect((float) $parcel->paid_amount)->toBe(400.0)
        ->and($parcel->payment_status)->toBe('paid')
        ->and($parcel->payment_type)->toBe('UPI')
        ->and($parcel->payment_settled_at)->not->toBeNull();
});

test('balance settlement rejects overpayments, invalid methods, waived or cancelled records, and unauthorized users', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();

    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'status' => 'complete',
        'medicine_status' => true,
        'amount' => '300',
        'paid_amount' => 100,
        'payment_type' => 'Balance',
        'payment_status' => 'partial',
    ]);

    // Overpayment rejected (due is 200)
    $this->actingAs($staff)
        ->postJson(route('admin.balances.settle', ['source' => 'appointment', 'recordId' => $appointment->id]), [
            'amount' => 250,
            'payment_method' => 'Cash',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');

    // Invalid payment method rejected
    $this->actingAs($staff)
        ->postJson(route('admin.balances.settle', ['source' => 'appointment', 'recordId' => $appointment->id]), [
            'amount' => 100,
            'payment_method' => 'Balance',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('payment_method');

    // Zero amount rejected
    $this->actingAs($staff)
        ->postJson(route('admin.balances.settle', ['source' => 'appointment', 'recordId' => $appointment->id]), [
            'amount' => 0,
            'payment_method' => 'Cash',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');

    // Cancelled medicine booking rejected
    $cancelledBooking = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_CANCELLED,
        'amount' => '500.00',
        'paid_amount' => 0,
        'payment_status' => MedicineBooking::PAYMENT_STATUS_UNPAID,
    ]);

    $this->actingAs($staff)
        ->postJson(route('admin.balances.settle', ['source' => 'medicine_booking', 'recordId' => $cancelledBooking->id]), [
            'amount' => 100,
            'payment_method' => 'Cash',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');

    // Waived appointment rejected
    $waivedApt = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'status' => 'complete',
        'medicine_status' => true,
        'amount' => '400',
        'paid_amount' => 0,
        'payment_type' => 'Not Applicable',
        'payment_status' => 'waived',
    ]);

    $this->actingAs($staff)
        ->postJson(route('admin.balances.settle', ['source' => 'appointment', 'recordId' => $waivedApt->id]), [
            'amount' => 100,
            'payment_method' => 'Cash',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');

    // Unauthorized user without `manage patients` permission gets 403
    $limitedRole = Role::findOrCreate('balance-observer', 'web');
    $limitedRole->syncPermissions([Permission::findOrCreate('access admin panel', 'web')]);

    $observer = User::factory()->withoutRoles()->create();
    $observer->assignRole($limitedRole);

    $this->actingAs($observer)
        ->getJson(route('admin.patients.balances', $patient))
        ->assertForbidden();

    $this->actingAs($observer)
        ->postJson(route('admin.balances.settle', ['source' => 'appointment', 'recordId' => $appointment->id]), [
            'amount' => 100,
            'payment_method' => 'Cash',
        ])
        ->assertForbidden();
});

test('linked courier medicine bookings never double count balances and sync bidirectionally with courier parcels', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Aarav Sync']);
    $today = BookingSetting::clinicToday()->toDateString();

    // 1) Unpaid appointment: ₹200
    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'status' => 'complete',
        'medicine_status' => true,
        'amount' => '200',
        'paid_amount' => 0,
        'payment_type' => 'Balance',
        'payment_status' => 'unpaid',
    ]);

    // 2) Linked courier parcel + courier medicine booking: ₹450 (must count ONCE, not twice!)
    $linkedParcel = CourierParcel::query()->create([
        'patient_id' => $patient->id,
        'parcel_date' => $today,
        'parcel_status' => 'dispatched',
        'amount' => '450.00',
        'paid_amount' => 0,
        'payment_status' => 'unpaid',
        'payment_type' => 'Balance',
    ]);

    $courierBooking = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'fulfillment_type' => MedicineBooking::FULFILLMENT_COURIER,
        'status' => MedicineBooking::STATUS_DISPATCHED,
        'courier_parcel_id' => $linkedParcel->id,
        'amount' => '450.00',
        'paid_amount' => 0,
        'payment_type' => 'Balance',
        'payment_status' => MedicineBooking::PAYMENT_STATUS_UNPAID,
    ]);

    // 3) Standalone courier parcel (not linked to any medicine booking): ₹300
    CourierParcel::query()->create([
        'patient_id' => $patient->id,
        'parcel_date' => $today,
        'parcel_status' => 'dispatched',
        'amount' => '300.00',
        'paid_amount' => 0,
        'payment_status' => 'unpaid',
        'payment_type' => 'Balance',
    ]);

    // Ledger must total 200 + 450 + 300 = 950 across 3 bills (NOT 1400 across 4 bills)
    $this->actingAs($staff)
        ->getJson(route('admin.patients.balances', $patient))
        ->assertOk()
        ->assertJsonPath('totalDue', 950)
        ->assertJsonPath('dueCount', 3)
        ->assertJsonCount(3, 'items');

    // Patients registry with_balance filter matches 950 & 3 bills
    $this->actingAs($staff)
        ->get(route('admin.patients', ['filter' => 'with_balance']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Patients')
            ->where('balanceSummary.totalDue', 950)
            ->where('balanceSummary.dueCount', 3)
            ->where('balanceSummary.patientsWithBalance', 1)
            ->has('patients.data', 1)
            ->where('patients.data.0.balanceDue', 950)
            ->where('patients.data.0.balanceCount', 3)
        );

    // Settling the linked MedicineBooking partially syncs linked CourierParcel -> partial
    $this->actingAs($staff)
        ->postJson(route('admin.balances.settle', ['source' => 'medicine_booking', 'recordId' => $courierBooking->id]), [
            'amount' => 150,
            'payment_method' => 'Cash',
        ])
        ->assertOk();

    $linkedParcel->refresh();
    expect((float) $linkedParcel->paid_amount)->toBe(150.0)
        ->and($linkedParcel->payment_status)->toBe('partial');

    // Settling remaining ₹300 via UPI syncs linked CourierParcel -> paid
    $this->actingAs($staff)
        ->postJson(route('admin.balances.settle', ['source' => 'medicine_booking', 'recordId' => $courierBooking->id]), [
            'amount' => 300,
            'payment_method' => 'UPI',
        ])
        ->assertOk();

    $linkedParcel->refresh();
    expect((float) $linkedParcel->paid_amount)->toBe(450.0)
        ->and($linkedParcel->payment_status)->toBe('paid')
        ->and($linkedParcel->payment_type)->toBe('UPI')
        ->and($linkedParcel->payment_settled_at)->not->toBeNull();

    // Reverse direction: marking a CourierParcel paid via courier-parcels.update syncs its linked MedicineBooking
    $linkedParcel2 = CourierParcel::query()->create([
        'patient_id' => $patient->id,
        'parcel_date' => $today,
        'parcel_status' => 'dispatched',
        'amount' => '550.00',
        'paid_amount' => 0,
        'payment_status' => 'unpaid',
        'payment_type' => 'Balance',
    ]);

    $courierBooking2 = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'fulfillment_type' => MedicineBooking::FULFILLMENT_COURIER,
        'status' => MedicineBooking::STATUS_DISPATCHED,
        'courier_parcel_id' => $linkedParcel2->id,
        'amount' => '550.00',
        'paid_amount' => 0,
        'payment_type' => 'Balance',
        'payment_status' => MedicineBooking::PAYMENT_STATUS_UNPAID,
    ]);

    $this->actingAs($staff)
        ->patch(route('admin.courier-parcels.update', $linkedParcel2), [
            'patient_id' => $patient->id,
            'parcel_date' => $today,
            'parcel_status' => 'delivered',
            'payment_status' => 'paid',
            'payment_type' => 'UPI',
            'amount' => 550,
            'days_prescription' => 15,
            'medicines' => [],
        ])
        ->assertRedirect();

    $courierBooking2->refresh();
    expect((float) $courierBooking2->paid_amount)->toBe(550.0)
        ->and($courierBooking2->payment_status)->toBe(MedicineBooking::PAYMENT_STATUS_PAID)
        ->and($courierBooking2->payment_type)->toBe('UPI')
        ->and($courierBooking2->payment_settled_at)->not->toBeNull();
});

test('dashboard, all appointments, and all medicine bookings separate collected revenue from pending balance', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();
    $today = BookingSetting::clinicToday()->toDateString();

    // Paid Cash: ₹400 collected, ₹0 due
    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 1,
        'status' => 'complete',
        'medicine_status' => true,
        'amount' => '400',
        'paid_amount' => 400,
        'payment_type' => 'Cash',
        'payment_status' => 'paid',
    ]);

    // Partial Balance: ₹200 collected, ₹300 due
    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 2,
        'status' => 'complete',
        'medicine_status' => true,
        'amount' => '500',
        'paid_amount' => 200,
        'payment_type' => 'Balance',
        'payment_status' => 'partial',
    ]);

    // Unpaid Balance: ₹0 collected, ₹300 due
    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 3,
        'status' => 'complete',
        'medicine_status' => true,
        'amount' => '300',
        'paid_amount' => 0,
        'payment_type' => 'Balance',
        'payment_status' => 'unpaid',
    ]);

    // Waived (Not Applicable): ₹0 collected, ₹0 due
    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 4,
        'status' => 'complete',
        'medicine_status' => true,
        'amount' => '250',
        'paid_amount' => 0,
        'payment_type' => 'Not Applicable',
        'payment_status' => 'waived',
    ]);

    // All Appointments summary (Admin): revenue = 600, pending_balance = 600, pending_balance_count = 2
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('admin', 'web'));

    $this->actingAs($admin)
        ->get(route('admin.appointments', ['date_preset' => 'today']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Appointments')
            ->where('summary.revenue', 600)
            ->where('summary.pending_balance', 600)
            ->where('summary.pending_balance_count', 2)
        );

    // Filtering payment_type=Balance returns both partial and unpaid balance rows
    $this->actingAs($staff)
        ->get(route('admin.appointments', ['date_preset' => 'today', 'payment_type' => 'Balance']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Appointments')
            ->has('appointments.data', 2)
        );

    // Admin Dashboard separates collected revenue (600) from pending balance (600 across 2 bills)
    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Dashboard')
            ->where('stats.referenceDateRevenue', 600)
            ->where('stats.pendingBalanceTotal', 600)
            ->where('stats.pendingBalanceCount', 2)
        );

    // Medicine bookings separation: ₹700 paid UPI + ₹500 partial (₹150 paid, ₹350 due)
    MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_COMPLETED,
        'amount' => '700.00',
        'paid_amount' => 700,
        'payment_type' => 'UPI',
        'payment_status' => MedicineBooking::PAYMENT_STATUS_PAID,
    ]);

    MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_COMPLETED,
        'amount' => '500.00',
        'paid_amount' => 150,
        'payment_type' => 'Balance',
        'payment_status' => MedicineBooking::PAYMENT_STATUS_PARTIAL,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.medicine-bookings.all', ['date_preset' => 'all']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/AllMedicineBookings')
            ->where('summary.revenue', 850)
            ->where('summary.pending_balance', 350)
            ->where('summary.pending_balance_count', 1)
        );
});

test('receipts expose paid amount and balance due and upward fee edits reconcile to partial balance', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();

    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => BookingSetting::clinicToday()->toDateString(),
        'status' => 'complete',
        'medicine_status' => true,
        'amount' => '400',
        'paid_amount' => 400,
        'payment_type' => 'Cash',
        'payment_status' => 'paid',
    ]);

    // Increasing fee from 400 -> 600 via CurrentAppointmentController keeps paid=400 and marks partial (200 due)
    $this->actingAs($staff)
        ->patchJson(route('booking.update', $appointment), [
            'amount' => '600',
            'chief_complaint' => 'Headache',
            'present_complaint' => 'Migraine episodes',
            'treatment' => 'Head - pain pulsating',
            'medication_instructions' => 'Take 4 pills thrice daily',
            'medicines' => [['id' => '1', 'label' => 'Belladonna 200C']],
        ])
        ->assertOk();

    $appointment->refresh();
    expect((float) $appointment->paid_amount)->toBe(400.0)
        ->and($appointment->payment_status)->toBe('partial')
        ->and($appointment->balanceDue())->toBe(200.0);

    // Appointment receipt reflects paid_amount = 400.00 and balance_due = 200.00
    $this->actingAs($staff)
        ->get(route('admin.appointments.receipt', $appointment))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/appointments/Receipt')
            ->where('appointment.amount', '600')
            ->where('appointment.paid_amount', '400.00')
            ->where('appointment.balance_due', '200.00')
            ->where('appointment.payment_status', 'Partial')
        );

    // Medicine booking receipt reflects paid_amount and balance_due
    $booking = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_COMPLETED,
        'amount' => '500.00',
        'paid_amount' => 150,
        'payment_type' => 'Balance',
        'payment_status' => MedicineBooking::PAYMENT_STATUS_PARTIAL,
    ]);

    $this->actingAs($staff)
        ->get(route('admin.medicine-bookings.receipt', $booking))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/medicine-bookings/Receipt')
            ->where('booking.amount', '500.00')
            ->where('booking.paid_amount', '150.00')
            ->where('booking.balance_due', '350.00')
            ->where('booking.payment_status', 'Partial')
        );
});

test('all appointments defaults to last 30 days and skips full-DB revenue summing on unfiltered all dates', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();
    $today = BookingSetting::clinicToday();

    // Recent appointment inside 30-day window
    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today->toDateString(),
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 1,
        'status' => 'complete',
        'amount' => '400',
        'paid_amount' => 400,
        'payment_type' => 'Cash',
        'payment_status' => 'paid',
    ]);

    // Old historical appointment (2 years ago) with open balance
    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today->copy()->subYears(2)->toDateString(),
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 1,
        'status' => 'complete',
        'amount' => '900',
        'paid_amount' => 0,
        'payment_type' => 'Balance',
        'payment_status' => 'unpaid',
    ]);

    // Default visit scopes to last 30 days (Admin sees collected revenue)
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('admin', 'web'));

    $this->actingAs($admin)
        ->get(route('admin.appointments'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Appointments')
            ->where('filters.date_preset', 'last_30_days')
            ->has('appointments.data', 1)
            ->where('summary.revenue', 400)
        );

    // Explicit All Dates skips full-DB revenue sum (returns null) while keeping live pending balance
    $this->actingAs($admin)
        ->get(route('admin.appointments', ['date_preset' => 'all']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Appointments')
            ->where('filters.date_preset', 'all')
            ->has('appointments.data', 2)
            ->where('summary.revenue', null)
            ->where('summary.pending_balance', 900)
            ->where('summary.pending_balance_count', 1)
        );
});
