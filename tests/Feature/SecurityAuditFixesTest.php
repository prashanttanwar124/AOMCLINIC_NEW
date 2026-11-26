<?php

use App\Events\QueueUpdated;
use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\Category;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Size;
use App\Models\User;
use Illuminate\Http\UploadedFile;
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

    $response = $this->actingAs($admin)->post(route('admin.clinic-settings.update'), [
        'clinic_name' => 'AOM Clinic',
        'logo' => $xssSvg,
    ]);

    $response->assertSessionHasErrors('logo');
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

test('patient cannot exhaust session queue by booking more than two tokens per patient per session', function () {
    Event::fake([QueueUpdated::class]);

    BookingSetting::query()->create([
        'morning_slot_capacity' => 10,
        'evening_slot_capacity' => 10,
        'booking_enabled' => true,
        'booking_open_days' => 3,
    ]);

    $patient = Patient::factory()->create();
    $tomorrow = today()->addDay()->toDateString();

    for ($token = 1; $token <= 2; $token++) {
        $this->actingAs($patient, 'patient')->post(route('patient.appointments.store'), [
            'patient_id' => $patient->id,
            'appointment_date' => $tomorrow,
            'appointment_session' => 'morning',
            'appointment_number' => $token,
            'appointment_type' => 'new',
            'reason_for_visit' => 'Consultation',
        ])->assertRedirect(route('patient.dashboard'));
    }

    $this->actingAs($patient, 'patient')->post(route('patient.appointments.store'), [
        'patient_id' => $patient->id,
        'appointment_date' => $tomorrow,
        'appointment_session' => 'morning',
        'appointment_number' => 3,
        'appointment_type' => 'new',
        'reason_for_visit' => 'Spam Token',
    ])->assertSessionHasErrors('appointment_number');

    expect(Appointment::query()->where('patient_id', $patient->id)->count())->toBe(2);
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
        'diagnosis' => 'Child Cold',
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
            ->where('pastAppointments.0.diagnosis', 'Child Cold')
            ->where('billingInfo.hasDue', false)
        );
});

test('pharmacy medicine tracking prevents dispensing more than available stock without inflating inventory', function () {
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
    ])->assertSessionHasErrors('medicines');

    expect($stock->fresh()->quantity)->toBe(3)
        ->and($apt->fresh()->medicine_status)->toBeFalse();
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
