<?php

use App\Models\Category;
use App\Models\CertificateType;
use App\Models\CourierParcel;
use App\Models\MedicalCertificate;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Size;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guest users are redirected to login', function () {
    $this->get(route('admin.medicines'))->assertRedirect(route('login'));
    $this->post(route('admin.medicines.store'))->assertRedirect(route('login'));
});

test('authenticated staff can view medicines list, categories, and sizes', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create(['name' => '200C']);
    $size = Size::factory()->create(['name' => '30ml']);
    $medicine = Medicine::factory()->create([
        'name' => 'Arnica',
    ]);
    MedicineStock::factory()->create([
        'medicine_id' => $medicine->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => 10,
    ]);

    $response = $this->actingAs($user)->get(route('admin.medicines'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Medicines')
            ->has('medicines.data', 1)
            ->where('medicines.data.0.name', 'Arnica')
            ->where('medicines.data.0.total_quantity', 10)
            ->has('categories', 1)
            ->where('categories.0.name', '200C')
            ->has('sizes', 1)
            ->where('sizes.0.name', '30ml')
        );
});

test('authenticated staff can filter medicines by name', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create();
    $size = Size::factory()->create();

    $m1 = Medicine::factory()->create([
        'name' => 'Arnica Montana',
    ]);
    MedicineStock::factory()->create([
        'medicine_id' => $m1->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
    ]);
    $m2 = Medicine::factory()->create([
        'name' => 'Nux Vomica',
    ]);
    MedicineStock::factory()->create([
        'medicine_id' => $m2->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
    ]);

    $response = $this->actingAs($user)->get(route('admin.medicines', ['search' => 'Arnica']));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Medicines')
            ->has('medicines.data', 1)
            ->where('medicines.data.0.name', 'Arnica Montana')
        );
});

test('authenticated staff can create new category option', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('admin.categories.store'), [
        'name' => '1M',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('categories', ['name' => '1M']);
});

test('authenticated staff cannot create duplicate category options', function () {
    $user = User::factory()->create();
    Category::factory()->create(['name' => '200C']);

    $response = $this->actingAs($user)->post(route('admin.categories.store'), [
        'name' => '200C',
    ]);

    $response->assertSessionHasErrors('name');
});

test('authenticated staff can delete category option', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create(['name' => '30C']);

    $response = $this->actingAs($user)->delete(route('admin.categories.destroy', $category));

    $response->assertRedirect();
    $this->assertDatabaseMissing('categories', ['id' => $category->id]);
});

test('authenticated staff can create new size option', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('admin.sizes.store'), [
        'name' => '100ml',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('sizes', ['name' => '100ml']);
});

test('authenticated staff cannot create duplicate size options', function () {
    $user = User::factory()->create();
    Size::factory()->create(['name' => '15ml']);

    $response = $this->actingAs($user)->post(route('admin.sizes.store'), [
        'name' => '15ml',
    ]);

    $response->assertSessionHasErrors('name');
});

test('authenticated staff can delete size option', function () {
    $user = User::factory()->create();
    $size = Size::factory()->create(['name' => '50ml']);

    $response = $this->actingAs($user)->delete(route('admin.sizes.destroy', $size));

    $response->assertRedirect();
    $this->assertDatabaseMissing('sizes', ['id' => $size->id]);
});

test('authenticated staff can create medicine variations', function () {
    $user = User::factory()->create();
    $category1 = Category::factory()->create(['name' => '30C']);
    $category2 = Category::factory()->create(['name' => '200C']);
    $size1 = Size::factory()->create(['name' => '30ml']);
    $size2 = Size::factory()->create(['name' => '100ml']);

    $response = $this->actingAs($user)->post(route('admin.medicines.store'), [
        'name' => 'Belladonna',
        'variations' => [
            ['category_id' => $category1->id, 'size_id' => $size1->id, 'quantity' => 5],
            ['category_id' => $category1->id, 'size_id' => $size2->id, 'quantity' => 10],
            ['category_id' => $category2->id, 'size_id' => $size1->id, 'quantity' => 15],
            ['category_id' => $category2->id, 'size_id' => $size2->id, 'quantity' => 20],
        ],
    ]);

    $response->assertRedirect();

    $this->assertDatabaseHas('medicines', [
        'name' => 'Belladonna',
    ]);

    $med = Medicine::where('name', 'Belladonna')->first();

    $this->assertDatabaseHas('medicine_stocks', [
        'medicine_id' => $med->id,
        'category_id' => $category1->id,
        'size_id' => $size1->id,
        'quantity' => 5,
    ]);

    $this->assertDatabaseHas('medicine_stocks', [
        'medicine_id' => $med->id,
        'category_id' => $category2->id,
        'size_id' => $size2->id,
        'quantity' => 20,
    ]);
});

test('authenticated staff can update medicine variation quantity', function () {
    $user = User::factory()->create();
    $medicine = Medicine::factory()->create();
    $stock = MedicineStock::factory()->create([
        'medicine_id' => $medicine->id,
        'quantity' => 8,
    ]);

    $response = $this->actingAs($user)->patch(route('admin.medicines.quantity.update', $stock), [
        'quantity' => 25,
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('medicine_stocks', [
        'id' => $stock->id,
        'quantity' => 25,
    ]);
});

test('authenticated staff can delete medicine variation', function () {
    $user = User::factory()->create();
    $medicine = Medicine::factory()->create();
    $stock = MedicineStock::factory()->create([
        'medicine_id' => $medicine->id,
    ]);

    $response = $this->actingAs($user)->delete(route('admin.medicines.destroy', $stock));

    $response->assertRedirect();
    $this->assertDatabaseMissing('medicine_stocks', ['id' => $stock->id]);
});

test('authenticated staff can update category option', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create(['name' => '30C']);

    $response = $this->actingAs($user)->patch(route('admin.categories.update', $category), [
        'name' => '200C',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('categories', [
        'id' => $category->id,
        'name' => '200C',
    ]);
});

test('authenticated staff can update size option', function () {
    $user = User::factory()->create();
    $size = Size::factory()->create(['name' => '30ml']);

    $response = $this->actingAs($user)->patch(route('admin.sizes.update', $size), [
        'name' => '50ml',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('sizes', [
        'id' => $size->id,
        'name' => '50ml',
    ]);
});

test('authenticated staff can filter medicines by stock status, category, and size', function () {
    $user = User::factory()->create();
    $cat30 = Category::factory()->create(['name' => '30C']);
    $cat200 = Category::factory()->create(['name' => '200C']);
    $size30 = Size::factory()->create(['name' => '30ml']);
    $size100 = Size::factory()->create(['name' => '100ml']);

    $healthyMed = Medicine::factory()->create(['name' => 'Aconite']);
    MedicineStock::factory()->create([
        'medicine_id' => $healthyMed->id,
        'category_id' => $cat30->id,
        'size_id' => $size30->id,
        'quantity' => 25,
    ]);

    $lowMed = Medicine::factory()->create(['name' => 'Bryonia']);
    MedicineStock::factory()->create([
        'medicine_id' => $lowMed->id,
        'category_id' => $cat200->id,
        'size_id' => $size100->id,
        'quantity' => 5,
    ]);

    $outMed = Medicine::factory()->create(['name' => 'Chamomilla']);
    MedicineStock::factory()->create([
        'medicine_id' => $outMed->id,
        'category_id' => $cat200->id,
        'size_id' => $size30->id,
        'quantity' => 0,
    ]);

    $this->actingAs($user)
        ->get(route('admin.medicines', ['stock_status' => 'low_stock']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('medicines.data', 1)
            ->where('medicines.data.0.name', 'Bryonia')
            ->where('summary.totalMedicines', 3)
            ->where('summary.inStockCount', 1)
            ->where('summary.lowStockCount', 1)
            ->where('summary.outOfStockCount', 1)
        );

    $this->actingAs($user)
        ->get(route('admin.medicines', ['stock_status' => 'out_of_stock']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('medicines.data', 1)
            ->where('medicines.data.0.name', 'Chamomilla')
        );

    $this->actingAs($user)
        ->get(route('admin.medicines', ['category_id' => $cat30->id, 'size_id' => $size30->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('medicines.data', 1)
            ->where('medicines.data.0.name', 'Aconite')
        );
});

test('category and size deletion are blocked when referenced by existing medicine stock variations', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create(['name' => '1M']);
    $size = Size::factory()->create(['name' => '60ml']);
    $medicine = Medicine::factory()->create(['name' => 'Sepia']);

    $stock = MedicineStock::factory()->create([
        'medicine_id' => $medicine->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => 15,
    ]);

    $this->actingAs($user)
        ->delete(route('admin.categories.destroy', $category))
        ->assertRedirect()
        ->assertSessionHasErrors('category');

    $this->actingAs($user)
        ->delete(route('admin.sizes.destroy', $size))
        ->assertRedirect()
        ->assertSessionHasErrors('size');

    expect(Category::find($category->id))->not->toBeNull()
        ->and(Size::find($size->id))->not->toBeNull()
        ->and(MedicineStock::find($stock->id))->not->toBeNull();

    // Verify fixed belongsToMany relationships on Category and Size
    expect($category->medicines()->pluck('medicines.id')->all())->toBe([$medicine->id])
        ->and($size->medicines()->pluck('medicines.id')->all())->toBe([$medicine->id]);
});

test('medicines index applies active filters to displayed variations and total quantity and safely handles wildcards', function () {
    $user = User::factory()->create();
    $cat30 = Category::factory()->create(['name' => '30C']);
    $cat200 = Category::factory()->create(['name' => '200C']);
    $size30 = Size::factory()->create(['name' => '30ml']);

    $arnica = Medicine::factory()->create(['name' => 'Arnica']);
    MedicineStock::factory()->create([
        'medicine_id' => $arnica->id,
        'category_id' => $cat30->id,
        'size_id' => $size30->id,
        'quantity' => 20,
    ]);
    MedicineStock::factory()->create([
        'medicine_id' => $arnica->id,
        'category_id' => $cat200->id,
        'size_id' => $size30->id,
        'quantity' => 4,
    ]);

    $this->actingAs($user)
        ->get(route('admin.medicines', ['category_id' => $cat200->id, 'stock_status' => 'low_stock']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('medicines.data', 1)
            ->where('medicines.data.0.name', 'Arnica')
            ->where('medicines.data.0.total_quantity', 4)
            ->has('medicines.data.0.variations', 1)
            ->where('medicines.data.0.variations.0.category_id', $cat200->id)
        );

    // Wildcard search and >8 words should return safely without error
    $this->actingAs($user)
        ->getJson(route('admin.medicines.search', ['query' => 'Arnica 30C 30ml extra1 extra2 extra3 extra4 extra5 extra6 extra7']))
        ->assertOk();
});

test('certificate type deletion is blocked when in use and medical certificates and courier parcels coalesce nullable defaults', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create(['address' => '10 Park Lane', 'city' => 'Pune']);
    $type = CertificateType::factory()->create(['name' => 'Fitness']);

    // Store medical certificate with explicit null status -> defaults to active without SQL 500
    $this->actingAs($user)
        ->post(route('admin.medical-certificates.store'), [
            'patient_id' => $patient->id,
            'certificate_type_id' => $type->id,
            'issue_date' => today()->toDateString(),
            'charge_amount' => 100,
            'payment_status' => 'paid',
            'status' => null,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $certificate = MedicalCertificate::firstOrFail();
    expect($certificate->status)->toBe('active');

    // Update medical certificate with null status -> defaults to active without SQL 500
    $this->actingAs($user)
        ->patch(route('admin.medical-certificates.update', $certificate), [
            'patient_id' => $patient->id,
            'certificate_type_id' => $type->id,
            'issue_date' => today()->toDateString(),
            'charge_amount' => 150,
            'payment_status' => 'paid',
            'status' => null,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($certificate->fresh()->status)->toBe('active');

    // Deleting certificate type referenced by issued certificate MUST be blocked
    $this->actingAs($user)
        ->delete(route('admin.certificate-types.destroy', $type))
        ->assertRedirect()
        ->assertSessionHasErrors('certificate_type');

    expect(CertificateType::find($type->id))->not->toBeNull()
        ->and(MedicalCertificate::find($certificate->id))->not->toBeNull();

    // Courier parcel store/update with null instructions_given coalesces to false without SQL 500
    $this->actingAs($user)
        ->post(route('admin.courier-parcels.store'), [
            'patient_id' => $patient->id,
            'parcel_status' => 'order_received',
            'parcel_date' => today()->toDateString(),
            'amount' => 200,
            'payment_status' => 'unpaid',
            'instructions_given' => null,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $parcel = CourierParcel::firstOrFail();
    expect($parcel->instructions_given)->toBeFalse();

    $this->actingAs($user)
        ->patch(route('admin.courier-parcels.update', $parcel), [
            'patient_id' => $patient->id,
            'parcel_status' => 'packed',
            'parcel_date' => today()->toDateString(),
            'amount' => 200,
            'payment_status' => 'unpaid',
            'instructions_given' => null,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($parcel->fresh()->instructions_given)->toBeFalse();
});

test('storing existing medicine variation updates quantity without resetting quantity_reduction', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create(['name' => '200C']);
    $size = Size::factory()->create(['name' => '30ml']);
    $medicine = Medicine::factory()->create(['name' => 'Arnica']);

    $stock = MedicineStock::factory()->create([
        'medicine_id' => $medicine->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => 15,
        'quantity_reduction' => 3,
    ]);

    $this->actingAs($user)
        ->post(route('admin.medicines.store'), [
            'name' => '  Arnica  ',
            'variations' => [
                [
                    'category_id' => $category->id,
                    'size_id' => $size->id,
                    'quantity' => 25,
                ],
            ],
        ])
        ->assertRedirect();

    $stock->refresh();

    expect($stock->quantity)->toBe(25)
        ->and($stock->quantity_reduction)->toBe(3)
        ->and(Medicine::where('name', 'Arnica')->count())->toBe(1);
});

test('staff can adjust negative medicine stock quantities and view them as out of stock', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create(['name' => '0']);
    $size = Size::factory()->create(['name' => '30 days']);
    $medicine = Medicine::factory()->create(['name' => 'SL FOR 30 DAYS']);

    $stock = MedicineStock::factory()->create([
        'medicine_id' => $medicine->id,
        'category_id' => $category->id,
        'size_id' => $size->id,
        'quantity' => -2,
    ]);

    $this->actingAs($user)
        ->patch(route('admin.medicines.quantity.update', $stock), [
            'quantity' => -1,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($stock->fresh()->quantity)->toBe(-1);

    $this->actingAs($user)
        ->get(route('admin.medicines', ['stock_status' => 'out_of_stock']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.outOfStockCount', 1)
            ->where('medicines.data.0.variations.0.quantity', -1)
        );
});
