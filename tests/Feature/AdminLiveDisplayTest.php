<?php

use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\Patient;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

test('guests are redirected to admin login when opening live TV display', function () {
    $this->get(route('admin.live-display'))
        ->assertRedirect(route('login'));
});

test('patients cannot access the admin live TV display route', function () {
    $patient = Patient::factory()->create();

    $response = $this->actingAs($patient, 'patient')
        ->get(route('admin.live-display'));

    $response->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('status', 403)
            ->where('isPatientSignedIn', true)
        );

    // Even when default guard remains 'web' (real browser with only patient session cookie), patient is blocked with 403 and NOT redirected to staff login
    auth()->shouldUse('web');
    auth('patient')->login($patient);

    $this->get(route('admin.live-display'))
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('status', 403)
            ->where('isPatientSignedIn', true)
        );
});

test('authenticated users without access admin panel permission are forbidden from live TV display', function () {
    $user = User::factory()->withoutRoles()->create();

    $this->actingAs($user)
        ->get(route('admin.live-display'))
        ->assertForbidden();
});

test('admin and staff with admin panel access can open the waiting-room live TV display with zero patient PHI', function () {
    $permission = Permission::findOrCreate('access admin panel', 'web');
    $receptionRole = Role::findOrCreate('reception', 'web');
    $receptionRole->givePermissionTo($permission);

    $staff = User::factory()->create();
    $staff->assignRole($receptionRole);

    $secretPatient = Patient::factory()->create([
        'name' => 'Confidential Patient Name',
        'phone' => '+919999988888',
    ]);

    $today = BookingSetting::clinicToday()->toDateString();

    BookingSetting::query()->create([
        'morning_slot_capacity' => 40,
        'evening_slot_capacity' => 20,
        'booking_enabled' => true,
        'booking_open_days' => 2,
        'completed_appointment_delete_pin' => '4829',
        'completed_appointment_delete_pin_date' => $today,
    ]);

    Appointment::factory()->create([
        'patient_id' => $secretPatient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '09',
        'appointment_order' => 1,
        'status' => 'pending',
        'on_hold' => false,
    ]);

    Appointment::factory()->create([
        'patient_id' => $secretPatient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '10',
        'appointment_order' => 2,
        'status' => 'pending',
        'on_hold' => false,
    ]);

    Appointment::factory()->create([
        'patient_id' => $secretPatient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '04',
        'appointment_order' => 3,
        'status' => 'pending',
        'on_hold' => true,
    ]);

    $response = $this->actingAs($staff)
        ->get(route('admin.live-display'));

    $response->assertOk()
        ->assertViewIs('live')
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/LiveDisplay')
            ->where('today', $today)
            ->where('morningRunningToken', '09')
            ->has('morningQueue', 3)
            ->where('morningQueue.0.token', '09')
            ->where('morningQueue.0.status', 'running')
            ->where('morningQueue.1.token', '10')
            ->where('morningQueue.1.status', 'pending')
            ->where('morningQueue.2.token', '04')
            ->where('morningQueue.2.status', 'on_hold')
            ->where('walkInPin', '4830')
            ->where('walkInUrl', route('patient.walk-in'))
            ->has('clinicDisplay.name')
            ->missing('morningQueue.0.patientName')
            ->missing('patientAppointmentToday')
        );

    expect($response->getContent())
        ->not->toContain('Confidential Patient Name')
        ->not->toContain('9999988888')
        ->not->toContain('4829');
});

test('guests receive 401 and patients receive 403 on the live TV snapshot JSON endpoint', function () {
    $this->getJson(route('admin.live-display.snapshot'))
        ->assertUnauthorized();

    $patient = Patient::factory()->create();

    $this->actingAs($patient, 'patient')
        ->getJson(route('admin.live-display.snapshot'))
        ->assertForbidden();

    auth()->shouldUse('web');
    auth('patient')->login($patient);

    $this->getJson(route('admin.live-display.snapshot'))
        ->assertForbidden();

    $user = User::factory()->withoutRoles()->create();

    $this->actingAs($user)
        ->getJson(route('admin.live-display.snapshot'))
        ->assertForbidden();
});

test('authorized staff receive compact live TV snapshot JSON that immediately reflects token changes without patient PHI', function () {
    $accessPermission = Permission::findOrCreate('access admin panel', 'web');
    $managePatientsPermission = Permission::findOrCreate('manage patients', 'web');
    $receptionRole = Role::findOrCreate('reception', 'web');
    $receptionRole->givePermissionTo([$accessPermission, $managePatientsPermission]);

    $staff = User::factory()->create();
    $staff->assignRole($receptionRole);

    $secretPatient = Patient::factory()->create([
        'name' => 'Private Waiting Patient',
        'phone' => '+919876500001',
    ]);

    $secondPatient = Patient::factory()->create([
        'name' => 'Second Waiting Patient',
        'phone' => '+919876500002',
    ]);

    $today = BookingSetting::clinicToday()->toDateString();

    BookingSetting::query()->create([
        'morning_slot_capacity' => 40,
        'evening_slot_capacity' => 20,
        'booking_enabled' => true,
        'booking_open_days' => 2,
        'completed_appointment_delete_pin' => '3104',
        'completed_appointment_delete_pin_date' => $today,
    ]);

    $first = Appointment::factory()->create([
        'patient_id' => $secretPatient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '01',
        'appointment_order' => 1,
        'status' => 'pending',
        'on_hold' => false,
    ]);

    Appointment::factory()->create([
        'patient_id' => $secondPatient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '02',
        'appointment_order' => 2,
        'status' => 'pending',
        'on_hold' => false,
    ]);

    $initial = $this->actingAs($staff)
        ->getJson(route('admin.live-display.snapshot'));

    $initial->assertOk()
        ->assertJsonPath('snapshot.today', $today)
        ->assertJsonPath('snapshot.morningRunningToken', '01')
        ->assertJsonPath('snapshot.m.0.0', '01')
        ->assertJsonPath('snapshot.m.0.2', 'r')
        ->assertJsonPath('snapshot.m.1.0', '02')
        ->assertJsonPath('snapshot.m.1.2', 'p')
        ->assertJsonPath('walkInPin', '3105')
        ->assertJsonPath('walkInUrl', route('patient.walk-in'));

    expect($initial->headers->get('Cache-Control'))->toContain('no-store');
    expect($initial->getContent())
        ->not->toContain('Private Waiting Patient')
        ->not->toContain('9876500001')
        ->not->toContain('3104');

    // Moving token #01 to hold refreshes the shared snapshot immediately so polling Smart TVs see #02 right away
    $this->actingAs($staff)
        ->patchJson(route('booking.hold.toggle', $first), ['on_hold' => true])
        ->assertOk();

    $updated = $this->actingAs($staff)
        ->getJson(route('admin.live-display.snapshot'));

    $updated->assertOk()
        ->assertJsonPath('snapshot.morningRunningToken', '02')
        ->assertJsonPath('snapshot.m.0.0', '01')
        ->assertJsonPath('snapshot.m.0.2', 'h')
        ->assertJsonPath('snapshot.m.1.0', '02')
        ->assertJsonPath('snapshot.m.1.2', 'r');
});
