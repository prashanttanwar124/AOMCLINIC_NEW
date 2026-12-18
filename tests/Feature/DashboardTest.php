<?php

use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\CourierParcel;
use App\Models\MedicineBooking;
use App\Models\MissedAppointment;
use App\Models\Patient;
use App\Models\StaffTodo;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated admins can visit the financial admin dashboard with deferred 7-day and 30-day analytics', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('admin', 'web'));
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
            ->has('queueBreakdown')
            ->has('lowStockMedicines')
            ->has('recentAppointments')
            ->missing('chartData')
            ->missing('analyticsSummary')
            ->missing('sessionSplit')
            ->missing('visitTypeSplit')
            ->missing('paymentBreakdown')
            ->loadDeferredProps('seven-day-analytics', fn (Assert $reload) => $reload
                ->has('chartData')
                ->has('analyticsSummary')
                ->missing('sessionSplit')
                ->missing('paymentBreakdown')
            )
            ->loadDeferredProps('thirty-day-analytics', fn (Assert $reload) => $reload
                ->has('sessionSplit')
                ->has('visitTypeSplit')
                ->has('paymentBreakdown')
                ->missing('chartData')
                ->missing('analyticsSummary')
            )
        );
});

test('admin dashboard exposes live operations pulse metrics', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('admin', 'web'));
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

    $this->actingAs($admin)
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

test('admin dashboard collected revenue includes medicine bookings and ignores records not yet submitted in medicine tracking', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('admin', 'web'));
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
    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Dashboard')
            ->where('stats.referenceDateRevenue', 0)
            ->where('stats.referenceDateAppointmentRevenue', 0)
            ->where('stats.referenceDateMedicineBookingRevenue', 0)
            ->missing('analyticsSummary')
            ->missing('paymentBreakdown')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('analyticsSummary.weeklyRevenueTotal', 0)
                ->where('paymentBreakdown', [])
            )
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
    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Dashboard')
            ->where('stats.referenceDateRevenue', 950)
            ->where('stats.referenceDateAppointmentRevenue', 500)
            ->where('stats.referenceDateMedicineBookingRevenue', 450)
            ->where('stats.pendingBalanceTotal', 250)
            ->where('stats.pendingBalanceCount', 1)
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('analyticsSummary.weeklyRevenueTotal', 950)
                ->has('paymentBreakdown')
            )
        );
});

test('non-admin staff receive the work-focused StaffDashboard with pending work and zero revenue or financial data', function () {
    $reception = User::factory()->create(['name' => 'Harshta']);
    $reception->assignRole(Role::findOrCreate('reception', 'web'));

    $patient = Patient::factory()->create(['name' => 'Rohan Kulkarni']);
    $today = BookingSetting::clinicToday()->toDateString();

    $waitingVisit = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '03',
        'appointment_order' => 3,
        'status' => 'pending',
        'on_hold' => false,
        'amount' => '750',
        'purpose_of_appointment' => 'Fever follow-up',
    ]);

    $undispensedVisit = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '01',
        'appointment_order' => 1,
        'status' => 'complete',
        'medicine_status' => false,
        'amount' => '600',
        'days_prescription' => 15,
    ]);

    MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_PENDING,
        'requested_days' => 30,
        'follow_up_date' => $today,
        'follow_up_message_sent' => false,
        'follow_up_reminder_blocked' => false,
    ]);

    CourierParcel::query()->create([
        'patient_id' => $patient->id,
        'parcel_status' => 'order_received',
        'parcel_date' => $today,
        'amount' => 450,
        'payment_status' => 'unpaid',
    ]);

    $this->actingAs($reception)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/StaffDashboard')
            ->missing('stats')
            ->missing('chartData')
            ->missing('analyticsSummary')
            ->missing('paymentBreakdown')
            ->where('staff.name', 'Harshta')
            ->has('sessionTimings.morning.hours')
            ->has('sessionTimings.morning.closed')
            ->has('sessionTimings.evening.hours')
            ->has('sessionTimings.evening.closed')
            ->has('pendingWork.consultationQueue', 1)
            ->where('pendingWork.consultationQueue.0.id', $waitingVisit->id)
            ->where('pendingWork.consultationQueue.0.needsVitals', true)
            ->missing('pendingWork.consultationQueue.0.amount')
            ->has('pendingWork.vitalsPending', 1)
            ->has('pendingWork.pharmacyQueue', 1)
            ->where('pendingWork.pharmacyQueue.0.recordId', $undispensedVisit->id)
            ->has('pendingWork.medicineRequests', 1)
            ->has('pendingWork.courierParcels', 1)
            ->missing('pendingWork.courierParcels.0.amount')
            ->has('pendingWork.followUpsDueToday', 1)
        );
});

test('staff can manage personal and shared clinic team todos with strict privacy enforcement', function () {
    $staffA = User::factory()->create(['name' => 'Reception One']);
    $staffB = User::factory()->create(['name' => 'Pharmacy One']);
    $today = BookingSetting::clinicToday()->toDateString();

    // Staff A creates a private task and a shared team task
    $this->actingAs($staffA)
        ->post(route('admin.dashboard.todos.store'), [
            'title' => 'Call Dr. about leave schedule',
            'priority' => StaffTodo::PRIORITY_HIGH,
            'is_shared' => false,
            'due_date' => $today,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->actingAs($staffA)
        ->post(route('admin.dashboard.todos.store'), [
            'title' => 'Pack evening DTDC courier parcels',
            'notes' => 'Confirm phone numbers before sealing',
            'priority' => StaffTodo::PRIORITY_NORMAL,
            'is_shared' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $privateTodo = StaffTodo::query()->where('is_shared', false)->firstOrFail();
    $sharedTodo = StaffTodo::query()->where('is_shared', true)->firstOrFail();

    // Staff B only sees the shared team task on StaffDashboard, NOT Staff A's private task
    $this->actingAs($staffB)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/StaffDashboard')
            ->has('todos', 1)
            ->where('todos.0.id', $sharedTodo->id)
            ->where('todos.0.isShared', true)
        );

    // Staff B is blocked from modifying or deleting Staff A's private task
    $this->actingAs($staffB)
        ->patch(route('admin.dashboard.todos.update', $privateTodo), ['is_completed' => true])
        ->assertForbidden();

    $this->actingAs($staffB)
        ->delete(route('admin.dashboard.todos.destroy', $privateTodo))
        ->assertForbidden();

    // Staff B CAN escalate priority and mark the shared team task completed
    $this->actingAs($staffB)
        ->patch(route('admin.dashboard.todos.update', $sharedTodo), ['priority' => StaffTodo::PRIORITY_HIGH])
        ->assertRedirect();

    expect($sharedTodo->fresh()->priority)->toBe(StaffTodo::PRIORITY_HIGH);

    $this->actingAs($staffB)
        ->patch(route('admin.dashboard.todos.update', $sharedTodo), ['is_completed' => true])
        ->assertRedirect();

    $freshShared = $sharedTodo->fresh();
    expect($freshShared->is_completed)->toBeTrue()
        ->and($freshShared->completed_by_user_id)->toBe($staffB->id)
        ->and($freshShared->completed_at)->not->toBeNull();

    // Staff A can delete their own private task
    $this->actingAs($staffA)
        ->delete(route('admin.dashboard.todos.destroy', $privateTodo))
        ->assertRedirect();

    expect(StaffTodo::query()->find($privateTodo->id))->toBeNull();
});

test('admin can fetch live Reverb Echo connections and active broadcast channels while non-admin staff are forbidden', function () {
    $admin = User::factory()->withRole('admin')->create();
    $staff = User::factory()->withRole('reception')->create();

    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.app_id' => '123456',
        'broadcasting.connections.reverb.key' => 'test-reverb-key',
        'broadcasting.connections.reverb.secret' => 'test-reverb-secret',
        'broadcasting.connections.reverb.options.scheme' => 'http',
        'broadcasting.connections.reverb.options.host' => '127.0.0.1',
        'broadcasting.connections.reverb.options.port' => 8080,
    ]);

    Http::fake([
        'http://127.0.0.1:8080/apps/123456/connections*' => Http::response([
            'connections' => 27,
        ], 200),
        'http://127.0.0.1:8080/apps/123456/channels*' => Http::response([
            'channels' => [
                'live-queue' => ['subscription_count' => 21],
                'private-admin.intercom' => ['subscription_count' => 3],
                'private-patient.101' => ['subscription_count' => 2],
                'private-patient.205' => ['subscription_count' => 1],
            ],
        ], 200),
    ]);

    // Non-admin staff cannot access server broadcast telemetry
    $this->actingAs($staff)
        ->getJson(route('admin.dashboard.broadcast-status'))
        ->assertForbidden();

    // Admin receives live online counts and grouped patient channels
    $this->actingAs($admin)
        ->getJson(route('admin.dashboard.broadcast-status'))
        ->assertOk()
        ->assertJson([
            'status' => 'online',
            'driver' => 'reverb',
            'connections' => 27,
            'activeChannels' => 4,
            'totalSubscriptions' => 27,
        ])
        ->assertJsonPath('channels.0.name', 'live-queue')
        ->assertJsonPath('channels.0.subscribers', 21);

    // Offline Reverb degrades gracefully without errors
    Http::fake([
        'http://127.0.0.1:8080/*' => Http::failedConnection(),
    ]);

    $this->actingAs($admin)
        ->getJson(route('admin.dashboard.broadcast-status'))
        ->assertOk()
        ->assertJson([
            'status' => 'offline',
            'driver' => 'reverb',
            'connections' => 0,
            'activeChannels' => 0,
            'totalSubscriptions' => 0,
        ]);
});
