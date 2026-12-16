<?php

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
