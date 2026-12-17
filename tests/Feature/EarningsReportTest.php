<?php

use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\CertificateType;
use App\Models\CourierParcel;
use App\Models\MedicalCertificate;
use App\Models\MedicineBooking;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

test('guests are redirected away from earnings report routes', function (string $routeName) {
    $this->get(route($routeName))
        ->assertRedirect(route('login'));
})->with([
    'appointments report' => 'admin.appointments.report',
    'courier parcels report' => 'admin.courier-parcels.report',
    'medicine bookings report' => 'admin.medicine-bookings.report',
]);

test('appointments earnings report calculates from-to totals, session breakdown, payment methods, and patient rows', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('admin', 'web'));

    $patientA = Patient::factory()->create(['name' => 'Aarti Kulkarni', 'phone' => '9876500001']);
    $patientB = Patient::factory()->create(['name' => 'Vikram Joshi', 'phone' => '9876500002']);
    $patientC = Patient::factory()->create(['name' => 'Sneha Patil', 'phone' => '9876500003']);

    // Morning: fully paid Cash (500)
    Appointment::create([
        'patient_id' => $patientA->id,
        'appointment_date' => '2026-12-10',
        'appointment_order' => 1,
        'appointment_number' => '1',
        'slot' => Appointment::SLOT_MORNING,
        'appointment_type' => 'New',
        'status' => 'complete',
        'amount' => 500,
        'paid_amount' => 500,
        'payment_type' => 'Cash',
        'payment_status' => 'paid',
    ]);

    // Morning: partial UPI (billed 600, paid 200, balance 400)
    Appointment::create([
        'patient_id' => $patientB->id,
        'appointment_date' => '2026-12-11',
        'appointment_order' => 1,
        'appointment_number' => '2',
        'slot' => Appointment::SLOT_MORNING,
        'appointment_type' => 'Follow Up',
        'status' => 'complete',
        'amount' => 600,
        'paid_amount' => 200,
        'payment_type' => 'UPI',
        'payment_status' => 'partial',
    ]);

    // Evening: fully paid UPI (400) for same patient A (uniquePatients should stay 3)
    Appointment::create([
        'patient_id' => $patientA->id,
        'appointment_date' => '2026-12-12',
        'appointment_order' => 1,
        'appointment_number' => '1',
        'slot' => Appointment::SLOT_EVENING,
        'appointment_type' => 'Follow Up',
        'status' => 'complete',
        'amount' => 400,
        'paid_amount' => 400,
        'payment_type' => 'UPI',
        'payment_status' => 'paid',
    ]);

    // Evening: waived (Not Applicable) — should not count toward billed/earned/balance
    Appointment::create([
        'patient_id' => $patientC->id,
        'appointment_date' => '2026-12-12',
        'appointment_order' => 2,
        'appointment_number' => '2',
        'slot' => Appointment::SLOT_EVENING,
        'appointment_type' => 'Follow Up',
        'status' => 'pending',
        'amount' => 300,
        'paid_amount' => 0,
        'payment_type' => 'Not Applicable',
        'payment_status' => 'paid',
    ]);

    // Outside selected date range — must be excluded
    Appointment::create([
        'patient_id' => $patientC->id,
        'appointment_date' => '2026-12-20',
        'appointment_order' => 1,
        'appointment_number' => '9',
        'slot' => Appointment::SLOT_MORNING,
        'appointment_type' => 'Follow Up',
        'status' => 'complete',
        'amount' => 999,
        'paid_amount' => 999,
        'payment_type' => 'Cash',
        'payment_status' => 'paid',
    ]);

    // Intentionally pass reversed date_from > date_to to verify auto-swap safety
    $this->actingAs($user)
        ->get(route('admin.appointments.report', [
            'date_from' => '2026-12-15',
            'date_to' => '2026-12-10',
        ]))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/reports/EarningsReport')
            ->where('report.reportType', 'appointments')
            ->where('report.dateRange.dateFrom', '2026-12-10')
            ->where('report.dateRange.dateTo', '2026-12-15')
            ->where('report.summary.totalRecords', 4)
            ->where('report.summary.uniquePatients', 3)
            ->where('report.summary.completedCount', 3)
            ->where('report.summary.pendingCount', 1)
            ->where('report.summary.waivedCount', 1)
            ->where('report.summary.totalBilled', 1500)
            ->where('report.summary.totalEarned', 1100)
            ->where('report.summary.totalBalanceDue', 400)
            ->where('report.summary.pendingBalanceCount', 1)
            ->has('report.breakdowns', 2)
            ->where('report.breakdowns.0.label', 'Morning Session')
            ->where('report.breakdowns.0.recordsCount', 2)
            ->where('report.breakdowns.0.totalEarned', 700)
            ->where('report.breakdowns.0.totalBalanceDue', 400)
            ->where('report.breakdowns.1.label', 'Evening Session')
            ->where('report.breakdowns.1.recordsCount', 2)
            ->where('report.breakdowns.1.totalEarned', 400)
            ->where('report.paymentBreakdown.0.label', 'Cash')
            ->where('report.paymentBreakdown.0.amount', 500)
            ->where('report.paymentBreakdown.1.label', 'UPI')
            ->where('report.paymentBreakdown.1.amount', 600)
            ->has('report.rows', 4)
            ->where('report.rows.0.patientName', 'Aarti Kulkarni')
        );

    // Filter by Evening session only
    $this->actingAs($user)
        ->get(route('admin.appointments.report', [
            'date_from' => '2026-12-10',
            'date_to' => '2026-12-15',
            'session' => 'Evening',
        ]))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('report.summary.totalRecords', 2)
            ->where('report.summary.totalEarned', 400)
            ->has('report.breakdowns', 1)
            ->where('report.breakdowns.0.label', 'Evening Session')
        );
});

test('courier parcels earnings report aggregates parcel collections and pending balances across a date range', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('admin', 'web'));

    $patientA = Patient::factory()->create(['name' => 'Ramesh Shinde', 'phone' => '9876510001']);
    $patientB = Patient::factory()->create(['name' => 'Sunita More', 'phone' => '9876510002']);

    CourierParcel::create([
        'patient_id' => $patientA->id,
        'parcel_status' => 'delivered',
        'parcel_date' => '2026-12-05',
        'amount' => 850,
        'paid_amount' => 850,
        'payment_type' => 'UPI',
        'payment_status' => 'paid',
        'medicines' => ['ARNICA | 200C | 30ML'],
    ]);

    CourierParcel::create([
        'patient_id' => $patientB->id,
        'parcel_status' => 'dispatched',
        'parcel_date' => '2026-12-08',
        'amount' => 600,
        'paid_amount' => 250,
        'payment_type' => 'Cash',
        'payment_status' => 'partial',
        'medicines' => ['PULS | 200C'],
    ]);

    // Out of date range — excluded
    CourierParcel::create([
        'patient_id' => $patientA->id,
        'parcel_status' => 'delivered',
        'parcel_date' => '2026-11-25',
        'amount' => 1200,
        'paid_amount' => 1200,
        'payment_type' => 'Cash',
        'payment_status' => 'paid',
        'medicines' => ['SL'],
    ]);

    $this->actingAs($user)
        ->get(route('admin.courier-parcels.report', [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-10',
        ]))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/reports/EarningsReport')
            ->where('report.reportType', 'courier_parcels')
            ->where('report.summary.totalRecords', 2)
            ->where('report.summary.uniquePatients', 2)
            ->where('report.summary.completedCount', 1)
            ->where('report.summary.pendingCount', 1)
            ->where('report.summary.totalBilled', 1450)
            ->where('report.summary.totalEarned', 1100)
            ->where('report.summary.totalBalanceDue', 350)
            ->where('report.summary.pendingBalanceCount', 1)
            ->has('report.rows', 2)
            ->where('report.rows.0.patientName', 'Ramesh Shinde')
            ->where('report.rows.1.patientName', 'Sunita More')
        );
});

test('medicine bookings earnings report breaks down pickup vs courier earnings and excludes cancelled bookings', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('admin', 'web'));

    $patientA = Patient::factory()->create(['name' => 'Pooja Deshpande', 'phone' => '9876520001']);
    $patientB = Patient::factory()->create(['name' => 'Nikhil Rao', 'phone' => '9876520002']);

    $inRangeTime = Carbon::create(2026, 12, 14, 11, 30, 0, BookingSetting::CLINIC_TIMEZONE)
        ->setTimezone(config('app.timezone', BookingSetting::CLINIC_TIMEZONE));
    $outOfRangeTime = Carbon::create(2026, 11, 10, 11, 30, 0, BookingSetting::CLINIC_TIMEZONE)
        ->setTimezone(config('app.timezone', BookingSetting::CLINIC_TIMEZONE));

    $pickupPaid = MedicineBooking::create([
        'patient_id' => $patientA->id,
        'fulfillment_type' => MedicineBooking::FULFILLMENT_PICKUP,
        'status' => MedicineBooking::STATUS_COMPLETED,
        'amount' => 450,
        'paid_amount' => 450,
        'payment_type' => 'Cash',
        'payment_status' => MedicineBooking::PAYMENT_STATUS_PAID,
        'medicines' => [],
    ]);
    $pickupPaid->forceFill(['created_at' => $inRangeTime])->save();

    $courierBalance = MedicineBooking::create([
        'patient_id' => $patientB->id,
        'fulfillment_type' => MedicineBooking::FULFILLMENT_COURIER,
        'status' => MedicineBooking::STATUS_DISPATCHED,
        'amount' => 700,
        'paid_amount' => 300,
        'payment_type' => 'UPI',
        'payment_status' => MedicineBooking::PAYMENT_STATUS_PARTIAL,
        'medicines' => [],
    ]);
    $courierBalance->forceFill(['created_at' => $inRangeTime->copy()->addHour()])->save();

    $cancelled = MedicineBooking::create([
        'patient_id' => $patientA->id,
        'fulfillment_type' => MedicineBooking::FULFILLMENT_PICKUP,
        'status' => MedicineBooking::STATUS_CANCELLED,
        'amount' => 500,
        'paid_amount' => 0,
        'payment_type' => 'Cash',
        'payment_status' => MedicineBooking::PAYMENT_STATUS_UNPAID,
        'medicines' => [],
    ]);
    $cancelled->forceFill(['created_at' => $inRangeTime->copy()->addHours(2)])->save();

    $older = MedicineBooking::create([
        'patient_id' => $patientB->id,
        'fulfillment_type' => MedicineBooking::FULFILLMENT_PICKUP,
        'status' => MedicineBooking::STATUS_COMPLETED,
        'amount' => 999,
        'paid_amount' => 999,
        'payment_type' => 'Cash',
        'payment_status' => MedicineBooking::PAYMENT_STATUS_PAID,
        'medicines' => [],
    ]);
    $older->forceFill(['created_at' => $outOfRangeTime])->save();

    $this->actingAs($user)
        ->get(route('admin.medicine-bookings.report', [
            'date_from' => '2026-12-10',
            'date_to' => '2026-12-16',
        ]))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/reports/EarningsReport')
            ->where('report.reportType', 'medicine_bookings')
            ->where('report.summary.totalRecords', 3)
            ->where('report.summary.uniquePatients', 2)
            ->where('report.summary.completedCount', 2)
            ->where('report.summary.secondaryCount', 1)
            ->where('report.summary.totalBilled', 1150)
            ->where('report.summary.totalEarned', 750)
            ->where('report.summary.totalBalanceDue', 400)
            ->where('report.summary.pendingBalanceCount', 1)
            ->has('report.breakdowns', 2)
            ->where('report.breakdowns.0.label', 'Clinic Pickup')
            ->where('report.breakdowns.0.totalEarned', 450)
            ->where('report.breakdowns.1.label', 'Courier Delivery')
            ->where('report.breakdowns.1.totalEarned', 300)
            ->where('report.breakdowns.1.totalBalanceDue', 400)
            ->has('report.rows', 3)
        );
});

test('non-admin staff are blocked from all earnings PDF report routes and never receive collected revenue totals on any admin page', function () {
    $nonAdmin = User::factory()->create();
    $nonAdmin->assignRole(Role::findOrCreate('reception', 'web'));

    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('admin', 'web'));

    $patient = Patient::factory()->create();
    $today = BookingSetting::clinicToday()->toDateString();

    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'status' => 'complete',
        'medicine_status' => true,
        'amount' => '500',
        'paid_amount' => 500,
        'payment_type' => 'Cash',
        'payment_status' => 'paid',
    ]);

    MedicineBooking::factory()->completed()->create([
        'patient_id' => $patient->id,
        'amount' => '400.00',
        'paid_amount' => 400,
        'payment_type' => 'UPI',
        'payment_status' => MedicineBooking::PAYMENT_STATUS_PAID,
    ]);

    CourierParcel::query()->create([
        'patient_id' => $patient->id,
        'parcel_status' => 'delivered',
        'parcel_date' => $today,
        'amount' => 350,
        'paid_amount' => 350,
        'payment_type' => 'Cash',
        'payment_status' => 'paid',
    ]);

    $certType = CertificateType::query()->create([
        'name' => 'Fitness Certificate',
        'default_charge' => 200,
    ]);

    MedicalCertificate::query()->create([
        'patient_id' => $patient->id,
        'certificate_type_id' => $certType->id,
        'certificate_number' => 'MC-9001',
        'issue_date' => $today,
        'charge_amount' => 200,
        'payment_status' => 'paid',
        'status' => 'active',
    ]);

    // 1. All 3 Earnings PDF Report routes return 403 Forbidden for non-admin staff
    foreach ([
        'admin.appointments.report',
        'admin.courier-parcels.report',
        'admin.medicine-bookings.report',
    ] as $routeName) {
        $this->actingAs($nonAdmin)
            ->get(route($routeName))
            ->assertForbidden();
    }

    // 2. All 4 list pages hide collected revenue & financial sums for non-admin staff
    $this->actingAs($nonAdmin)
        ->get(route('admin.appointments', ['date_preset' => 'today']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.isAdmin', false)
            ->where('summary.revenue', null)
            ->where('summary.pending_balance', null)
        );

    $this->actingAs($nonAdmin)
        ->get(route('admin.medicine-bookings.all'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.isAdmin', false)
            ->where('summary.revenue', null)
            ->where('summary.pending_balance', null)
        );

    $this->actingAs($nonAdmin)
        ->get(route('admin.courier-parcels'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.isAdmin', false)
            ->where('summary.paid_amount', null)
            ->where('summary.unpaid_amount', null)
        );

    $this->actingAs($nonAdmin)
        ->get(route('admin.medical-certificates'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.isAdmin', false)
            ->where('summary.paidAmount', null)
            ->where('summary.paidCount', 1)
        );

    // 3. Admin receives auth.isAdmin = true and sees all collected totals
    $this->actingAs($admin)
        ->get(route('admin.courier-parcels'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.isAdmin', true)
            ->where('summary.paid_amount', 350)
        );

    $this->actingAs($admin)
        ->get(route('admin.medical-certificates'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.isAdmin', true)
            ->where('summary.paidAmount', 200)
        );
});
