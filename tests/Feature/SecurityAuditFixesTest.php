<?php

use App\Events\QueueUpdated;
use App\Models\Appointment;
use App\Models\AppointmentRubricChart;
use App\Models\BookingSetting;
use App\Models\Category;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Size;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

test('malicious SVG logo uploads containing scripts or event handlers are rejected', function () {
    Storage::fake('public');

    $admin = User::factory()->withRole('admin')->create();

    $xssSvg = UploadedFile::fake()->createWithContent(
        'evil.svg',
        '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(document.cookie)"><script>alert(1)</script></svg>'
    );

    $this->actingAs($admin)->post(route('admin.clinic-settings.update'), [
        'clinic_name' => 'AOM Clinic',
        'logo' => $xssSvg,
    ])->assertSessionHasErrors('logo');

    $namespacedSvg = UploadedFile::fake()->createWithContent(
        'namespaced.svg',
        '<svg xmlns="http://www.w3.org/2000/svg" xmlns:svg="http://www.w3.org/2000/svg"><svg:script>alert(1)</svg:script></svg>'
    );

    $this->actingAs($admin)->post(route('admin.clinic-settings.update'), [
        'clinic_name' => 'AOM Clinic',
        'logo' => $namespacedSvg,
    ])->assertSessionHasErrors('logo');
});

test('users without access admin panel permission are forbidden from admin dashboard and clinical routes', function () {
    $unprivilegedUser = User::factory()->withoutRoles()->create();

    $this->actingAs($unprivilegedUser)->get(route('dashboard'))->assertForbidden();
    $this->actingAs($unprivilegedUser)->get(route('booking'))->assertForbidden();
    $this->actingAs($unprivilegedUser)->get(route('admin.patients'))->assertForbidden();
});

test('users with access admin panel but without manage patients permission cannot access PHI routes', function () {
    $limitedRole = Role::findOrCreate('observer', 'web');
    $limitedRole->syncPermissions([Permission::findOrCreate('access admin panel', 'web')]);

    $user = User::factory()->withoutRoles()->create();
    $user->assignRole($limitedRole);

    $this->actingAs($user)->get(route('dashboard'))->assertOk();
    $this->actingAs($user)->get(route('admin.patients'))->assertForbidden();
    $this->actingAs($user)->get(route('booking'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.medicine-tracking'))->assertForbidden();
});

test('non-admin staff manager cannot escalate privileges to admin or modify admin role', function () {
    $admin = User::factory()->withRole('admin')->create();
    $manager = User::factory()->create();
    $manager->givePermissionTo(Permission::findOrCreate('manage staff', 'web'));

    $adminRole = Role::findOrCreate('admin', 'web');

    // Cannot create a user with admin role
    $this->actingAs($manager)->post(route('admin.users.store'), [
        'name' => 'Escalated User',
        'email' => 'escalated@example.com',
        'password' => 'Password123!',
        'roles' => ['admin'],
    ])->assertForbidden();

    // Cannot edit or delete an existing admin user
    $this->actingAs($manager)->patch(route('admin.users.update', $admin), [
        'name' => 'Hacked Admin',
        'email' => $admin->email,
        'roles' => ['staff'],
    ])->assertForbidden();

    $this->actingAs($manager)->delete(route('admin.users.destroy', $admin))
        ->assertForbidden();

    // Cannot modify the admin role permissions
    $this->actingAs($manager)->patch(route('admin.roles.update', $adminRole), [
        'name' => 'admin',
        'permissions' => ['access admin panel'],
    ])->assertForbidden();
});

test('admin role cannot be stripped of core permissions or lose the last admin user', function () {
    $admin = User::factory()->withRole('admin')->create();
    $adminRole = Role::findOrCreate('admin', 'web');
    Role::findOrCreate('staff', 'web');

    $this->actingAs($admin)->patch(route('admin.roles.update', $adminRole), [
        'name' => 'admin',
        'permissions' => ['access admin panel'],
    ])->assertSessionHasErrors('permissions');

    $this->actingAs($admin)->patch(route('admin.users.update', $admin), [
        'name' => $admin->name,
        'email' => $admin->email,
        'roles' => ['staff'],
    ])->assertSessionHasErrors('roles');
});

test('patient login endpoint enforces brute-force rate limiting', function () {
    $patient = Patient::factory()->create([
        'email' => 'patient@example.com',
        'password' => 'correct-password',
    ]);

    for ($i = 0; $i < 5; $i++) {
        $this->post(route('patient.login.store'), [
            'email' => $patient->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
    }

    $this->post(route('patient.login.store'), [
        'email' => $patient->email,
        'password' => 'wrong-password',
    ])->assertStatus(429);
});

test('patient cannot book more than one token per patient per session', function () {
    Event::fake([QueueUpdated::class]);

    BookingSetting::query()->create([
        'morning_slot_capacity' => 10,
        'evening_slot_capacity' => 10,
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    $patient = Patient::factory()->create();
    $tomorrow = today()->addDay()->toDateString();

    $this->actingAs($patient, 'patient')->post(route('patient.appointments.store'), [
        'patient_id' => $patient->id,
        'appointment_date' => $tomorrow,
        'appointment_session' => 'morning',
        'appointment_number' => 1,
        'appointment_type' => 'new',
        'reason_for_visit' => 'Consultation',
    ])->assertRedirect(route('patient.dashboard'));

    $this->actingAs($patient, 'patient')->post(route('patient.appointments.store'), [
        'patient_id' => $patient->id,
        'appointment_date' => $tomorrow,
        'appointment_session' => 'morning',
        'appointment_number' => 2,
        'appointment_type' => 'new',
        'reason_for_visit' => 'Second Token',
    ])->assertSessionHasErrors('appointment_number');

    expect(Appointment::query()->where('patient_id', $patient->id)->count())->toBe(1);
});

test('dependent logged into patient dashboard cannot view parent clinical history and settled visits do not show due', function () {
    $parent = Patient::factory()->create(['name' => 'Parent Account']);
    $dependent = Patient::factory()->create([
        'name' => 'Child Account',
        'parent_id' => $parent->id,
    ]);

    // Parent has a confidential completed visit
    Appointment::factory()->create([
        'patient_id' => $parent->id,
        'appointment_date' => today()->subDays(3)->toDateString(),
        'status' => 'complete',
        'diagnosis' => 'Confidential Parent Diagnosis',
        'medicine_status' => true,
        'amount' => '500',
    ]);

    // Dependent has a settled completed visit
    Appointment::factory()->create([
        'patient_id' => $dependent->id,
        'appointment_date' => today()->subDay()->toDateString(),
        'status' => 'complete',
        'purpose_of_appointment' => 'Child cold checkup',
        'diagnosis' => 'Child Cold',
        'treatment' => 'Private doctor repertory note',
        'medicine_status' => true,
        'amount' => '300',
        'payment_type' => 'Cash',
    ]);

    $this->actingAs($dependent, 'patient')
        ->get(route('patient.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/Dashboard')
            ->has('pastAppointments', 1)
            ->where('pastAppointments.0.reason', 'Child cold checkup')
            ->missing('pastAppointments.0.diagnosis')
            ->missing('pastAppointments.0.treatment')
            ->missing('pastAppointments.0.medicines')
            ->missing('latestPrescription')
            ->where('billingInfo.hasDue', false)
        );
});

test('pharmacy medicine tracking deducts into negative stock accurately without inflating inventory', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();
    $category = Category::factory()->create(['name' => '200C']);
    $size = Size::factory()->create(['name' => '30ml']);
    $medicine = Medicine::factory()->create(['name' => 'Belladonna']);

    $stock = MedicineStock::factory()->create([
        'medicine_id' => $medicine->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => 3,
    ]);

    $apt = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => today()->toDateString(),
        'status' => 'complete',
        'medicine_status' => false,
    ]);

    $this->actingAs($staff)->patch(route('admin.medicine-tracking.update', $apt), [
        'medicines' => [
            ['name' => 'Belladonna', 'category' => '200C', 'size' => '30ml', 'quantity' => 10],
        ],
        'amount' => 250,
        'payment_type' => 'Cash',
    ])->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.medicine-tracking'));

    expect($stock->fresh()->quantity)->toBe(-7)
        ->and($apt->fresh()->medicine_status)->toBeTrue();

    // Updating dispensed quantity downward restores exact delta (-7 + 6 = -1) without inflating stock
    $this->actingAs($staff)->patch(route('admin.medicine-tracking.update', $apt), [
        'medicines' => [
            ['name' => 'Belladonna', 'category' => '200C', 'size' => '30ml', 'quantity' => 4],
        ],
        'amount' => 250,
        'payment_type' => 'Cash',
    ])->assertSessionHasNoErrors();

    expect($stock->fresh()->quantity)->toBe(-1);
});

test('booking desk rejects negative or non-numeric consultation amounts', function () {
    $staff = User::factory()->create();
    $apt = Appointment::factory()->create([
        'appointment_date' => today()->toDateString(),
        'slot' => Appointment::SLOT_MORNING,
    ]);

    $this->actingAs($staff)->patch(route('booking.update', $apt), [
        'amount' => '-500',
        'diagnosis' => 'Test',
    ])->assertSessionHasErrors('amount');

    $this->actingAs($staff)->patch(route('booking.update', $apt), [
        'amount' => 'invalid-text',
        'diagnosis' => 'Test',
    ])->assertSessionHasErrors('amount');
});

test('patient logout does not destroy an active staff session in the same browser', function () {
    $staff = User::factory()->create();
    $patient = Patient::factory()->create();

    $this->actingAs($staff, 'web')
        ->actingAs($patient, 'patient')
        ->post(route('patient.logout'))
        ->assertRedirect(route('patient.login'));

    $this->assertAuthenticatedAs($staff, 'web');
    $this->assertGuest('patient');
});

test('non-admin staff manager cannot escalate privileges via case-variant Admin role, permission superset, or self-role edits', function () {
    $accessPanel = Permission::findOrCreate('access admin panel', 'web');
    $manageStaff = Permission::findOrCreate('manage staff', 'web');
    $managePatients = Permission::findOrCreate('manage patients', 'web');

    $managerRole = Role::findOrCreate('hr_manager', 'web');
    $managerRole->syncPermissions([$accessPanel, $manageStaff]);

    $clinicalRole = Role::findOrCreate('clinical_specialist', 'web');
    $clinicalRole->syncPermissions([$accessPanel, $managePatients]);

    $caseVariantAdminRole = Role::create(['name' => 'Admin', 'guard_name' => 'web']);
    $staffCoreRole = Role::findOrCreate('staff', 'web');
    $staffCoreRole->syncPermissions([$accessPanel, $managePatients]);

    $manager = User::factory()->withoutRoles()->create();
    $manager->assignRole($managerRole);

    $coworker = User::factory()->withoutRoles()->create();
    $coworker->assignRole($managerRole);

    // Case-insensitive Admin role escalation is blocked (simulates MySQL CI lookup bypass)
    $this->actingAs($manager)->post(route('admin.users.store'), [
        'name' => 'Case Escalated',
        'email' => 'case.escalated@example.com',
        'password' => 'Password123!',
        'roles' => [$caseVariantAdminRole->name],
    ])->assertForbidden();

    // Non-admin cannot assign a role containing permissions they do not hold
    $this->actingAs($manager)->post(route('admin.users.store'), [
        'name' => 'Clinical Escalated',
        'email' => 'clinical.escalated@example.com',
        'password' => 'Password123!',
        'roles' => [$clinicalRole->name],
    ])->assertForbidden();

    // Non-admin cannot create a role with permissions they do not hold
    $this->actingAs($manager)->post(route('admin.roles.store'), [
        'name' => 'Unauthorized Patient Role',
        'permissions' => ['manage patients'],
    ])->assertForbidden();

    // Non-admin cannot edit any core role
    $this->actingAs($manager)->patch(route('admin.roles.update', $staffCoreRole), [
        'name' => 'staff',
        'permissions' => ['access admin panel'],
    ])->assertForbidden();

    // Non-admin cannot edit or delete their own assigned role
    $this->actingAs($manager)->patch(route('admin.roles.update', $managerRole), [
        'name' => 'hr_manager',
        'permissions' => ['access admin panel', 'manage staff'],
    ])->assertForbidden();

    $this->actingAs($manager)->delete(route('admin.roles.destroy', $managerRole))
        ->assertForbidden();

    // Non-admin cannot delete a role with permissions they do not hold
    $this->actingAs($manager)->delete(route('admin.roles.destroy', $clinicalRole))
        ->assertForbidden();

    // Non-admin cannot change their own roles via user update
    $otherAllowedRole = Role::findOrCreate('hr_assistant', 'web');
    $otherAllowedRole->syncPermissions([$accessPanel]);

    $this->actingAs($manager)->patch(route('admin.users.update', $manager), [
        'name' => $manager->name,
        'email' => $manager->email,
        'roles' => [$otherAllowedRole->name],
    ])->assertForbidden();

    // Non-admin CAN assign a role whose permissions are a subset of their own to another user
    $this->actingAs($manager)->patch(route('admin.users.update', $coworker), [
        'name' => $coworker->name,
        'email' => $coworker->email,
        'roles' => [$otherAllowedRole->name],
    ])->assertRedirect();

    expect($coworker->fresh()->hasRole('hr_assistant'))->toBeTrue();
});

test('last administrator cannot delete their own account through profile settings', function () {
    $soleAdmin = User::factory()->withRole('admin')->create();

    $this->actingAs($soleAdmin)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors('password');

    $this->assertAuthenticatedAs($soleAdmin);
    expect($soleAdmin->fresh())->not->toBeNull();

    // Once a second admin exists, self-deletion is permitted
    User::factory()->withRole('admin')->create();

    $this->actingAs($soleAdmin)
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($soleAdmin->fresh())->toBeNull();
});

test('password change rotates remember token, sets password_changed_at, and invalidates other sessions', function () {
    config(['session.driver' => 'database']);

    $user = User::factory()->create([
        'remember_token' => 'old-remember-token',
        'password_changed_at' => now()->subDay(),
    ]);

    DB::table(config('session.table', 'sessions'))->insert([
        'id' => 'stale-other-session-id',
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'StaleBrowser',
        'payload' => base64_encode(serialize([])),
        'last_activity' => time(),
    ]);

    $this->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'NewSecurePass123!',
            'password_confirmation' => 'NewSecurePass123!',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('security.edit'));

    $user->refresh();

    expect($user->remember_token)->not->toBe('old-remember-token')
        ->and($user->password_changed_at)->not->toBeNull()
        ->and(DB::table(config('session.table', 'sessions'))->where('id', 'stale-other-session-id')->exists())->toBeFalse();

    // Current session stays valid because auth_password_stamp_web was updated
    $this->actingAs($user)
        ->withSession(['auth_password_stamp_web' => $user->password_changed_at->getTimestamp()])
        ->get(route('profile.edit'))
        ->assertOk();

    // A stale session holding an older stamp is logged out by EnsureAuthSessionValid
    $this->actingAs($user)
        ->withSession(['auth_password_stamp_web' => $user->password_changed_at->getTimestamp() - 60])
        ->get(route('profile.edit'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('profile settings enforce unique normalized mobile numbers across staff accounts', function () {
    $firstStaff = User::factory()->create(['phone' => '9876543210']);
    $secondStaff = User::factory()->create(['phone' => '9123456780']);

    $this->actingAs($secondStaff)
        ->patch(route('profile.update'), [
            'name' => $secondStaff->name,
            'email' => $secondStaff->email,
            'phone' => '+91 98765 43210',
        ])
        ->assertSessionHasErrors('phone');

    $this->actingAs($secondStaff)
        ->patch(route('profile.update'), [
            'name' => $secondStaff->name,
            'email' => $secondStaff->email,
            'phone' => '+91 91234 56780',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($firstStaff->fresh()->phone)->toBe('9876543210')
        ->and($secondStaff->fresh()->phone)->toBe('9123456780');
});

test('rubric chart uploads store random filenames without PHI and serve no-store cache headers', function () {
    Storage::fake(AppointmentRubricChart::STORAGE_DISK);

    $staff = User::factory()->create();
    $longFirstName = str_repeat('A', 60);
    $patient = Patient::factory()->create(['name' => "{$longFirstName} Lastname"]);
    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => '2026-12-10',
        'appointment_number' => '7',
        'appointment_order' => 7,
    ]);

    $response = $this->actingAs($staff)
        ->postJson(route('admin.appointments.rubric-charts.store', $appointment), [
            'images' => [UploadedFile::fake()->image('phi-scan.png', 400, 400)],
        ])
        ->assertCreated();

    $chart = AppointmentRubricChart::query()->where('appointment_id', $appointment->id)->firstOrFail();

    expect($chart->original_name)->toBe(ucfirst(strtolower(str_repeat('a', 40))).'_Token-07_10-Dec-2026.png')
        ->and($chart->file_path)->toStartWith("rubric-charts/{$appointment->id}/")
        ->and($chart->file_path)->not->toContain('Aaaa')
        ->and($chart->file_path)->not->toContain('phi-scan');

    Storage::disk(AppointmentRubricChart::STORAGE_DISK)->assertExists($chart->file_path);

    $showResponse = $this->actingAs($staff)
        ->get(route('admin.appointments.rubric-charts.show', [$appointment, $chart]))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $cacheControl = strtolower((string) $showResponse->headers->get('Cache-Control'));
    expect($cacheControl)
        ->toContain('private')
        ->toContain('no-store')
        ->toContain('max-age=0');
});

test('medicine inventory, categories, and sizes routes require manage patients permission and dashboard gates PHI for observer role', function () {
    $observerRole = Role::findOrCreate('observer', 'web');
    $observerRole->syncPermissions([Permission::findOrCreate('access admin panel', 'web')]);

    $observer = User::factory()->withoutRoles()->create();
    $observer->assignRole($observerRole);

    $patient = Patient::factory()->create(['name' => 'Secret Patient Name']);
    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => today()->toDateString(),
        'status' => 'complete',
        'medicine_status' => true,
        'amount' => '750',
        'payment_type' => 'Cash',
    ]);

    // Medicine inventory routes require manage patients permission
    $this->actingAs($observer)->get(route('admin.medicines'))->assertForbidden();
    $this->actingAs($observer)->get(route('admin.medicines.search'))->assertForbidden();
    $this->actingAs($observer)->post(route('admin.medicines.store'), ['name' => 'Arnica'])->assertForbidden();
    $this->actingAs($observer)->post(route('admin.categories.store'), ['name' => '30C'])->assertForbidden();
    $this->actingAs($observer)->post(route('admin.sizes.store'), ['name' => '10ml'])->assertForbidden();

    // Observer still loads dashboard with 200 OK, but with zeroed/empty PHI & financial aggregates
    $this->actingAs($observer)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Dashboard')
            ->where('stats.todayAppointments', 0)
            ->where('stats.referenceDateRevenue', 0)
            ->where('stats.totalPatients', 0)
            ->where('stats.revenueGrowthPercent', 0)
            ->where('recentAppointments', [])
            ->where('paymentBreakdown', [])
            ->where('chartData', [])
            ->where('lowStockMedicines', [])
        );

    // Clinical staff with manage patients sees accurate growth (100.0 when prior week revenue is 0 and today > 0, never hardcoded 12.4)
    $staff = User::factory()->create();

    $this->actingAs($staff)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Dashboard')
            ->where('stats.referenceDateRevenue', 750)
            ->where('stats.revenueGrowthPercent', 100)
            ->has('recentAppointments', 1)
            ->where('recentAppointments.0.patientName', 'Secret Patient Name')
        );

    // When both current and prior week revenue are 0, growth is 0 (not hardcoded 12.4)
    Appointment::query()->delete();

    $this->actingAs($staff)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Dashboard')
            ->where('stats.referenceDateRevenue', 0)
            ->where('stats.revenueGrowthPercent', 0)
        );
});
