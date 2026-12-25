<?php

use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\Category;
use App\Models\CertificateType;
use App\Models\CourierParcel;
use App\Models\MedicalCertificate;
use App\Models\Medicine;
use App\Models\MedicineBooking;
use App\Models\MedicineStock;
use App\Models\MissedAppointment;
use App\Models\Patient;
use App\Models\Size;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

function makeAdminUser(): User
{
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $manageStaff = Permission::firstOrCreate(['name' => 'manage staff', 'guard_name' => 'web']);
    $role->givePermissionTo($manageStaff);
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

test('Patient::matchingIdsForSearch resolves multi-word, id, and inherited parent phone/address identically to scopeSearch and falls back when exceeding maxIds', function () {
    $parent = Patient::factory()->create([
        'name' => 'Rajesh Kumar Sharma',
        'phone' => '9811223344',
        'city' => 'Jaipur',
        'address' => '12 Civil Lines',
    ]);

    $dependent = Patient::factory()->create([
        'parent_id' => $parent->id,
        'name' => 'Aarav Sharma',
        'phone' => null,
        'city' => null,
        'address' => null,
    ]);

    $unrelated = Patient::factory()->create([
        'name' => 'Sunita Verma',
        'phone' => '9900112233',
        'city' => 'Delhi',
    ]);

    // Multi-word parent name matches both parent and dependent (identical to scopeSearch)
    $scopeIds = Patient::query()->search('Rajesh Sharma')->pluck('id')->all();
    expect(Patient::matchingIdsForSearch('Rajesh Sharma'))
        ->toEqualCanonicalizing($scopeIds)
        ->toEqualCanonicalizing([$parent->id, $dependent->id]);

    // Dependent-specific multi-word name matches only dependent
    expect(Patient::matchingIdsForSearch('Aarav Sharma'))
        ->toEqualCanonicalizing([$dependent->id]);

    // Inherited parent phone matches both parent and dependent
    expect(Patient::matchingIdsForSearch('9811223344'))
        ->toEqualCanonicalizing([$parent->id, $dependent->id]);

    // Inherited parent city matches both parent and dependent
    expect(Patient::matchingIdsForSearch('Jaipur'))
        ->toEqualCanonicalizing([$parent->id, $dependent->id]);

    // Explicit #ID lookup
    expect(Patient::matchingIdsForSearch("#{$dependent->id}"))
        ->toBe([$dependent->id]);

    // Non-matching search returns empty list (not null)
    expect(Patient::matchingIdsForSearch('NoSuchPatientXYZ'))
        ->toBe([]);

    // Exceeding $maxIds returns null so callers fall back to whereHas
    expect(Patient::matchingIdsForSearch('a', 1))
        ->toBeNull();

    // Unrelated patient excluded
    expect(Patient::matchingIdsForSearch('Sharma'))
        ->not->toContain($unrelated->id);
});

test('Appointment::summaryStatsForQuery matches collectedRevenueForQuery and pendingBalanceSummaryForQuery exactly', function () {
    $patient = Patient::factory()->create();
    $today = BookingSetting::clinicToday()->toDateString();

    // Paid completed appointment (500 revenue, 0 due)
    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 1,
        'appointment_number' => '1',
        'status' => 'complete',
        'on_hold' => false,
        'amount' => '500',
        'paid_amount' => 500,
        'payment_status' => 'paid',
        'payment_type' => 'Cash',
    ]);

    // Partial completed appointment (300 revenue, 200 due)
    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 2,
        'appointment_number' => '2',
        'status' => 'complete',
        'on_hold' => false,
        'amount' => '500',
        'paid_amount' => 300,
        'payment_status' => 'partial',
        'payment_type' => 'Balance',
    ]);

    // Unpaid completed appointment (0 revenue, 400 due)
    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 3,
        'appointment_number' => '3',
        'status' => 'complete',
        'on_hold' => false,
        'amount' => '400',
        'paid_amount' => 0,
        'payment_status' => 'unpaid',
        'payment_type' => 'Balance',
    ]);

    // Legacy untracked paid appointment (paid_amount = null, medicine_status = true, payment_type = UPI -> 250 revenue)
    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 4,
        'appointment_number' => '4',
        'status' => 'complete',
        'on_hold' => false,
        'medicine_status' => true,
        'amount' => '250',
        'paid_amount' => null,
        'payment_status' => 'unpaid',
        'payment_type' => 'UPI',
    ]);

    // Waived completed appointment (Not Applicable -> 0 revenue, 0 due)
    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 5,
        'appointment_number' => '5',
        'status' => 'complete',
        'on_hold' => false,
        'amount' => '300',
        'paid_amount' => 0,
        'payment_status' => 'waived',
        'payment_type' => 'Not Applicable',
    ]);

    // Pending appointment
    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 6,
        'appointment_number' => '6',
        'status' => 'pending',
        'on_hold' => false,
        'amount' => null,
        'paid_amount' => 0,
        'payment_status' => 'unpaid',
    ]);

    // On-hold appointment
    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 7,
        'appointment_number' => '7',
        'status' => 'pending',
        'on_hold' => true,
        'amount' => null,
        'paid_amount' => 0,
        'payment_status' => 'unpaid',
    ]);

    $baseQuery = Appointment::query()->where('patient_id', $patient->id);
    $stats = Appointment::summaryStatsForQuery($baseQuery, includeRevenue: true);
    $expectedRevenue = Appointment::collectedRevenueForQuery($baseQuery);
    $expectedPending = Appointment::pendingBalanceSummaryForQuery($baseQuery);

    expect($stats['total'])->toBe(7)
        ->and($stats['complete'])->toBe(5)
        ->and($stats['pending'])->toBe(1)
        ->and($stats['on_hold'])->toBe(1)
        ->and($stats['revenue'])->toBe(1050.0)
        ->and($stats['revenue'])->toBe($expectedRevenue)
        ->and($stats['pending_balance_amount'])->toBe(600.0)
        ->and($stats['pending_balance_amount'])->toBe($expectedPending['amount'])
        ->and($stats['pending_balance_count'])->toBe(2)
        ->and($stats['pending_balance_count'])->toBe($expectedPending['count']);

    // Non-admin hides revenue
    $staffStats = Appointment::summaryStatsForQuery($baseQuery, includeRevenue: false);
    expect($staffStats['revenue'])->toBeNull();
});

test('MedicineBooking::summaryStatsForQuery and CourierParcel::summaryStatsForQuery match collected revenue and pending balance exactly', function () {
    $patient = Patient::factory()->create();
    $today = BookingSetting::clinicToday()->toDateString();

    MedicineBooking::factory()->completed()->create([
        'patient_id' => $patient->id,
        'amount' => 600,
        'paid_amount' => 600,
        'payment_status' => 'paid',
        'payment_type' => 'UPI',
    ]);

    MedicineBooking::factory()->dispatched()->create([
        'patient_id' => $patient->id,
        'amount' => 500,
        'paid_amount' => 200,
        'payment_status' => 'partial',
        'payment_type' => 'Balance',
    ]);

    // Pending (not yet dispensed) bookings are not counted in pending balance
    MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_PENDING,
        'amount' => 350,
        'paid_amount' => 0,
        'payment_status' => 'unpaid',
        'payment_type' => 'Balance',
    ]);

    MedicineBooking::factory()->cancelled()->create([
        'patient_id' => $patient->id,
        'amount' => 900,
        'paid_amount' => 0,
        'payment_status' => 'unpaid',
    ]);

    $mbQuery = MedicineBooking::query()->where('patient_id', $patient->id);
    $mbStats = MedicineBooking::summaryStatsForQuery($mbQuery, includeRevenue: true);
    $mbExpectedRevenue = MedicineBooking::collectedRevenueForQuery($mbQuery);
    $mbExpectedPending = MedicineBooking::pendingBalanceSummaryForQuery($mbQuery);

    expect($mbStats['total'])->toBe(4)
        ->and($mbStats['pending'])->toBe(1)
        ->and($mbStats['dispatched'])->toBe(1)
        ->and($mbStats['completed'])->toBe(1)
        ->and($mbStats['cancelled'])->toBe(1)
        ->and($mbStats['revenue'])->toBe(800.0)
        ->and($mbStats['revenue'])->toBe($mbExpectedRevenue)
        ->and($mbStats['pending_balance_amount'])->toBe(300.0)
        ->and($mbStats['pending_balance_amount'])->toBe($mbExpectedPending['amount'])
        ->and($mbStats['pending_balance_count'])->toBe(1)
        ->and($mbStats['pending_balance_count'])->toBe($mbExpectedPending['count']);

    CourierParcel::create([
        'patient_id' => $patient->id,
        'parcel_status' => 'delivered',
        'parcel_date' => $today,
        'amount' => 450,
        'paid_amount' => 450,
        'payment_status' => 'paid',
        'payment_type' => 'UPI',
        'medicines' => [],
    ]);

    CourierParcel::create([
        'patient_id' => $patient->id,
        'parcel_status' => 'packed',
        'parcel_date' => $today,
        'amount' => 300,
        'paid_amount' => 100,
        'payment_status' => 'partial',
        'payment_type' => 'Balance',
        'medicines' => [],
    ]);

    CourierParcel::create([
        'patient_id' => $patient->id,
        'parcel_status' => 'order_received',
        'parcel_date' => $today,
        'amount' => 250,
        'paid_amount' => 0,
        'payment_status' => 'unpaid',
        'medicines' => [],
    ]);

    $cpQuery = CourierParcel::query()->where('patient_id', $patient->id);
    $cpStats = CourierParcel::summaryStatsForQuery($cpQuery, includeRevenue: true);
    $cpExpectedRevenue = CourierParcel::collectedRevenueForQuery($cpQuery);
    $cpExpectedPending = CourierParcel::pendingBalanceSummaryForQuery($cpQuery);

    expect($cpStats['total'])->toBe(3)
        ->and($cpStats['in_progress'])->toBe(2)
        ->and($cpStats['delivered'])->toBe(1)
        ->and($cpStats['unpaid_count'])->toBe(2)
        ->and($cpStats['paid_amount'])->toBe(550.0)
        ->and($cpStats['paid_amount'])->toBe($cpExpectedRevenue)
        ->and($cpStats['unpaid_amount'])->toBe(450.0)
        ->and($cpStats['unpaid_amount'])->toBe($cpExpectedPending['amount'])
        ->and($cpStats['unpaid_count'])->toBe($cpExpectedPending['count']);
});

test('all appointments search on all dates uses bounded SQL queries with no N+1 and matches dependent via parent phone', function () {
    $admin = makeAdminUser();
    $parent = Patient::factory()->create([
        'name' => 'Vikram Malhotra',
        'phone' => '9876001234',
    ]);
    $dependent = Patient::factory()->create([
        'parent_id' => $parent->id,
        'name' => 'Diya Malhotra',
        'phone' => null,
    ]);
    $other = Patient::factory()->create([
        'name' => 'Kiran Joshi',
        'phone' => '9123456789',
    ]);

    foreach (range(1, 5) as $dayOffset) {
        Appointment::factory()->create([
            'patient_id' => $parent->id,
            'appointment_date' => now()->subDays($dayOffset)->toDateString(),
            'status' => 'complete',
            'amount' => '400',
            'paid_amount' => 400,
            'payment_status' => 'paid',
            'payment_type' => 'Cash',
        ]);
    }

    Appointment::factory()->create([
        'patient_id' => $dependent->id,
        'appointment_date' => now()->toDateString(),
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 1,
        'appointment_number' => '1',
        'status' => 'pending',
        'on_hold' => false,
    ]);

    Appointment::factory()->create([
        'patient_id' => $other->id,
        'appointment_date' => now()->toDateString(),
        'slot' => Appointment::SLOT_MORNING,
        'appointment_order' => 2,
        'appointment_number' => '2',
        'status' => 'complete',
        'amount' => '999',
        'paid_amount' => 999,
        'payment_status' => 'paid',
    ]);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $response = $this->actingAs($admin)->get(route('admin.appointments', [
        'date_preset' => 'all',
        'search' => '9876001234',
    ]));

    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    $response->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Appointments')
            ->has('appointments.data', 6)
            ->where('summary.total', 6)
            ->where('summary.complete', 5)
            ->where('summary.pending', 1)
            ->where('summary.revenue', 2000)
        );

    // Bounded query count regardless of matching row count (1 patient ID lookup + 1 summary + 1 page + eager loads + auth/shared)
    expect(count($queries))->toBeLessThanOrEqual(14);
});

test('all admin list pages search accurately and avoid N+1 queries', function () {
    $admin = makeAdminUser();
    $staffRole = Role::firstOrCreate(['name' => 'receptionist', 'guard_name' => 'web']);

    foreach (range(1, 5) as $i) {
        $u = User::factory()->create(['name' => "Staff Member {$i}"]);
        $u->assignRole($staffRole);
    }

    $parent = Patient::factory()->create([
        'name' => 'Deepak Kulkarni',
        'phone' => '9822334455',
    ]);
    $dependent = Patient::factory()->create([
        'parent_id' => $parent->id,
        'name' => 'Riya Kulkarni',
        'phone' => null,
    ]);

    MedicineBooking::factory()->completed()->create([
        'patient_id' => $dependent->id,
        'amount' => 300,
        'paid_amount' => 300,
        'payment_status' => 'paid',
        'payment_type' => 'UPI',
    ]);

    CourierParcel::create([
        'patient_id' => $dependent->id,
        'parcel_status' => 'packed',
        'parcel_date' => today()->toDateString(),
        'amount' => 250,
        'paid_amount' => 0,
        'payment_status' => 'unpaid',
        'medicines' => [],
    ]);

    $certType = CertificateType::factory()->create(['name' => 'Fitness Cert']);
    MedicalCertificate::create([
        'patient_id' => $dependent->id,
        'certificate_type_id' => $certType->id,
        'issue_date' => today()->toDateString(),
        'start_date' => today()->toDateString(),
        'end_date' => today()->toDateString(),
        'diagnosis' => 'Recovered',
        'charge_amount' => 150,
        'payment_status' => 'paid',
        'status' => 'active',
    ]);

    MissedAppointment::create([
        'patient_id' => $dependent->id,
        'patient_name' => $dependent->name,
        'appointment_date' => BookingSetting::clinicToday()->toDateString(),
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '12',
        'appointment_order' => 12,
        'last_status' => 'pending',
        'source' => 'nightly_cleanup',
    ]);

    $category = Category::create(['name' => '200C']);
    $size = Size::create(['name' => '2 dram']);
    $med = Medicine::create(['name' => 'ARNICA MONTANA']);
    MedicineStock::create([
        'medicine_id' => $med->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => 15,
    ]);

    // 1. All Medicine Bookings search by parent phone
    $this->actingAs($admin)
        ->get(route('admin.medicine-bookings.all', ['search' => '9822334455']))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/AllMedicineBookings')
            ->has('bookings.data', 1)
            ->where('summary.total', 1)
            ->where('summary.revenue', 300)
        );

    // 2. Courier Parcels search by parent phone
    $this->actingAs($admin)
        ->get(route('admin.courier-parcels', ['search' => '9822334455']))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/CourierParcels')
            ->has('parcels.data', 1)
            ->where('summary.total', 1)
            ->where('summary.unpaid_count', 1)
            ->where('summary.unpaid_amount', 250)
        );

    // 3. Medical Certificates search by parent phone
    $this->actingAs($admin)
        ->get(route('admin.medical-certificates', ['search' => '9822334455']))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/MedicalCertificates')
            ->has('certificates.data', 1)
            ->where('summary.total', 1)
            ->where('summary.active', 1)
            ->where('summary.paidAmount', 150)
        );

    // 4. Missed Appointments search by parent phone
    $this->actingAs($admin)
        ->get(route('admin.missed-appointments', ['search' => '9822334455']))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/MissedAppointments')
            ->has('records.data', 1)
            ->where('summary.total', 1)
            ->where('summary.today', 1)
        );

    // 5. Patients registry search & JSON autocomplete search by parent phone
    $this->actingAs($admin)
        ->get(route('admin.patients', ['search' => '9822334455']))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Patients')
            ->has('patients.data', 2)
        );

    $this->actingAs($admin)
        ->getJson(route('admin.patients.search', ['query' => '9822334455']))
        ->assertSuccessful()
        ->assertJsonCount(2);

    $this->actingAs($admin)
        ->getJson(route('admin.patients.search', ['query' => 'NoSuchPatientXYZ']))
        ->assertSuccessful()
        ->assertJsonCount(0);

    // 6. Medicines inventory single-pass summary
    $this->actingAs($admin)
        ->get(route('admin.medicines', ['search' => 'ARNICA']))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Medicines')
            ->has('medicines.data', 1)
            ->where('summary.totalMedicines', 1)
            ->where('summary.totalVariations', 1)
            ->where('summary.totalUnits', 15)
            ->where('summary.inStockCount', 1)
            ->where('summary.lowStockCount', 0)
            ->where('summary.outOfStockCount', 0)
        );

    // 7. Users list has NO N+1 queries on roles
    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->actingAs($admin)
        ->get(route('admin.users', ['search' => 'Staff Member']))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Users')
            ->has('users.data', 5)
            ->where('users.data.0.roles', fn ($roles): bool => collect($roles)->contains('receptionist'))
        );

    $userQueries = DB::getQueryLog();
    DB::disableQueryLog();

    expect(count($userQueries))->toBeLessThanOrEqual(12);
});

test('partial inertia search reloads skip lazy secondary props on patients, courier parcels, certificates, medicines, and users', function () {
    $admin = makeAdminUser();
    Patient::factory()->create(['name' => 'Meera Joshi', 'phone' => '9898112233']);

    $this->actingAs($admin)
        ->get(route('admin.patients', ['search' => 'Meera']))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Patients')
            ->has('balanceSummary')
            ->reloadOnly(['patients', 'filters'], fn (Assert $reload) => $reload
                ->has('patients.data', 1)
                ->missing('balanceSummary')
            )
        );

    $this->actingAs($admin)
        ->get(route('admin.courier-parcels'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/CourierParcels')
            ->has('medicinesInventory')
            ->reloadOnly(['parcels', 'summary', 'filters'], fn (Assert $reload) => $reload
                ->missing('medicinesInventory')
            )
        );

    $this->actingAs($admin)
        ->get(route('admin.medical-certificates'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/MedicalCertificates')
            ->has('certificateTypes')
            ->reloadOnly(['certificates', 'summary', 'filters'], fn (Assert $reload) => $reload
                ->missing('certificateTypes')
                ->missing('clinic')
            )
        );

    $this->actingAs($admin)
        ->get(route('admin.medicines'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Medicines')
            ->has('categories')
            ->has('sizes')
            ->reloadOnly(['medicines', 'summary', 'filters'], fn (Assert $reload) => $reload
                ->missing('categories')
                ->missing('sizes')
            )
        );

    $this->actingAs($admin)
        ->get(route('admin.users'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Users')
            ->has('roles')
            ->reloadOnly(['users', 'filters'], fn (Assert $reload) => $reload
                ->missing('roles')
            )
        );
});

test('patient autocomplete search ranks name prefix matches ahead of middle-name and address matches', function () {
    $admin = makeAdminUser();

    $addressMatch = Patient::factory()->create([
        'name' => 'Aayush Poojary',
        'address' => 'Prashant Nagar Road',
    ]);
    $middleNameMatch = Patient::factory()->create([
        'name' => 'Aarya Prashant Bhoir',
        'address' => 'Station Road',
    ]);
    $prefixMatch = Patient::factory()->create([
        'name' => 'Prashant Tanwar',
        'address' => 'Main Street',
    ]);

    $response = $this->actingAs($admin)
        ->getJson(route('admin.patients.search', ['query' => 'prash']))
        ->assertSuccessful();

    $returnedIds = collect($response->json())->pluck('id')->all();

    expect($returnedIds)->toBe([
        $prefixMatch->id,
        $middleNameMatch->id,
        $addressMatch->id,
    ]);
});
