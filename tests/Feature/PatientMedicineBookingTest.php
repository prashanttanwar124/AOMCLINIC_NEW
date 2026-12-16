<?php

use App\Events\MedicineBookingUpdated;
use App\Models\MedicineBooking;
use App\Models\Patient;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

test('guest patients are redirected to patient login from medicine booking routes', function () {
    $this->get(route('patient.medicines.index'))->assertRedirect(route('patient.login'));
    $this->get(route('patient.medicines.bookings'))->assertRedirect(route('patient.login'));
    $this->post(route('patient.medicines.store'), [])->assertRedirect(route('patient.login'));
});

test('authenticated patient can load medicine booking page with self, dependents, and default addresses', function () {
    $parent = Patient::factory()->create([
        'name' => 'Asha Kulkarni',
        'address' => '12 MG Road',
        'city' => 'Pune',
    ]);

    $dependent = Patient::factory()->create([
        'name' => 'Rohan Kulkarni',
        'parent_id' => $parent->id,
        'address' => null,
        'city' => null,
    ]);

    $this->actingAs($parent, 'patient')
        ->get(route('patient.medicines.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/MedicineBooking')
            ->has('bookablePatients', 2)
            ->where('defaultPatientId', $parent->id)
            ->where('bookablePatients.0.id', $parent->id)
            ->where('bookablePatients.0.defaultAddress', '12 Mg Road, Pune')
            ->where('bookablePatients.1.id', $dependent->id)
            ->where('bookablePatients.1.defaultAddress', '12 Mg Road, Pune')
            ->missing('pickupDateOptions')
            ->has('bookings', 0)
        );
});

test('patient can book clinic pickup medicine with improvement percentage for self and courier medicine for dependent', function () {
    Event::fake([MedicineBookingUpdated::class]);

    $parent = Patient::factory()->create(['name' => 'Meera Joshi']);
    $dependent = Patient::factory()->create([
        'name' => 'Aarav Joshi',
        'parent_id' => $parent->id,
    ]);

    $this->actingAs($parent, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $parent->id,
            'fulfillment_type' => 'pickup',
            'improvement_percentage' => 75,
            'requested_days' => 4,
            'complaints' => 'Fever, Cough, Cold & Throat Pain',
        ])
        ->assertOk()
        ->assertJsonStructure(['toast', 'bookingId']);

    $this->actingAs($parent, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $dependent->id,
            'fulfillment_type' => 'courier',
            'improvement_percentage' => 0,
            'delivery_address' => 'Flat 4B, Green Park, Virar',
            'requested_days' => 30,
            'complaints' => 'Migraine, Headache, Vertigo & Acidity',
        ])
        ->assertOk();

    $selfBooking = MedicineBooking::where('patient_id', $parent->id)->first();
    $depBooking = MedicineBooking::where('patient_id', $dependent->id)->first();

    expect($selfBooking)->not->toBeNull()
        ->and($selfBooking->booked_by_patient_id)->toBe($parent->id)
        ->and($selfBooking->fulfillment_type)->toBe(MedicineBooking::FULFILLMENT_PICKUP)
        ->and($selfBooking->improvement_percentage)->toBe(75)
        ->and($selfBooking->requested_days)->toBe(4)
        ->and($selfBooking->status)->toBe(MedicineBooking::STATUS_PENDING);

    expect($depBooking)->not->toBeNull()
        ->and($depBooking->booked_by_patient_id)->toBe($parent->id)
        ->and($depBooking->fulfillment_type)->toBe(MedicineBooking::FULFILLMENT_COURIER)
        ->and($depBooking->improvement_percentage)->toBe(0)
        ->and($depBooking->delivery_address)->toBe('Flat 4B, Green Park, Virar')
        ->and($depBooking->requested_days)->toBe(30);

    Event::assertDispatchedTimes(MedicineBookingUpdated::class, 2);
});

test('patient cannot book medicine for an unrelated patient', function () {
    $patient = Patient::factory()->create();
    $stranger = Patient::factory()->create();

    $this->actingAs($patient, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $stranger->id,
            'fulfillment_type' => 'pickup',
            'improvement_percentage' => 50,
            'requested_days' => 15,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('patient_id');

    expect(MedicineBooking::count())->toBe(0);
});

test('patient cannot place a second active medicine booking for the same family member until completed or cancelled', function () {
    $patient = Patient::factory()->create();

    $existing = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_PENDING,
    ]);

    $this->actingAs($patient, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $patient->id,
            'fulfillment_type' => 'pickup',
            'improvement_percentage' => 50,
            'requested_days' => 15,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('patient_id');

    // Once completed, patient can book again
    $existing->update(['status' => MedicineBooking::STATUS_COMPLETED]);

    $this->actingAs($patient, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $patient->id,
            'fulfillment_type' => 'pickup',
            'improvement_percentage' => 75,
            'requested_days' => 15,
        ])
        ->assertOk();

    expect(MedicineBooking::where('patient_id', $patient->id)->count())->toBe(2);
});

test('patient can cancel a pending medicine booking but cannot cancel after clinic prescribes it', function () {
    Event::fake([MedicineBookingUpdated::class]);

    $patient = Patient::factory()->create();
    $pendingBooking = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_PENDING,
    ]);

    $this->actingAs($patient, 'patient')
        ->deleteJson(route('patient.medicines.destroy', $pendingBooking))
        ->assertOk();

    expect($pendingBooking->fresh()->status)->toBe(MedicineBooking::STATUS_CANCELLED);
    Event::assertDispatched(MedicineBookingUpdated::class);

    $readyBooking = MedicineBooking::factory()->ready()->create([
        'patient_id' => $patient->id,
    ]);

    $this->actingAs($patient, 'patient')
        ->deleteJson(route('patient.medicines.destroy', $readyBooking))
        ->assertUnprocessable();

    expect($readyBooking->fresh()->status)->toBe(MedicineBooking::STATUS_READY);
});

test('patient cannot cancel another family medicine booking', function () {
    $patient = Patient::factory()->create();
    $otherPatient = Patient::factory()->create();
    $otherBooking = MedicineBooking::factory()->create([
        'patient_id' => $otherPatient->id,
        'status' => MedicineBooking::STATUS_PENDING,
    ]);

    $this->actingAs($patient, 'patient')
        ->deleteJson(route('patient.medicines.destroy', $otherBooking))
        ->assertForbidden();

    expect($otherBooking->fresh()->status)->toBe(MedicineBooking::STATUS_PENDING);
});

test('patient medicine booking requires improvement percentage and validates courier address and bounds', function () {
    $patient = Patient::factory()->create();

    // Missing or null improvement percentage is rejected
    $this->actingAs($patient, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $patient->id,
            'fulfillment_type' => 'pickup',
            'requested_days' => 15,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('improvement_percentage');

    $this->actingAs($patient, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $patient->id,
            'fulfillment_type' => 'pickup',
            'improvement_percentage' => null,
            'requested_days' => 15,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('improvement_percentage');

    // Out-of-bounds improvement percentage is rejected
    $this->actingAs($patient, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $patient->id,
            'fulfillment_type' => 'pickup',
            'improvement_percentage' => 105,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('improvement_percentage');

    $this->actingAs($patient, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $patient->id,
            'fulfillment_type' => 'courier',
            'improvement_percentage' => 50,
            'delivery_address' => '',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('delivery_address');

    // Pickup succeeds with valid improvement percentage and without any date or session
    $this->actingAs($patient, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $patient->id,
            'fulfillment_type' => 'pickup',
            'improvement_percentage' => 50,
            'requested_days' => 15,
        ])
        ->assertOk();
});

test('patient sees counter-ready status while in tracking and only sees dispensed medicines after counter dispenses', function () {
    $patient = Patient::factory()->create();

    $inTracking = MedicineBooking::factory()->ready()->create([
        'patient_id' => $patient->id,
        'fulfillment_type' => MedicineBooking::FULFILLMENT_PICKUP,
        'medication_instructions' => 'Take 4 pills twice daily',
        'medicines' => [
            ['id' => 'ARNICA | 200C | 2 dram', 'label' => 'ARNICA | 200C | 2 dram', 'name' => 'ARNICA', 'category' => '200C', 'size' => '2 dram', 'quantity' => 1],
        ],
    ]);

    $this->actingAs($patient, 'patient')
        ->get(route('patient.medicines.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('bookings.0.id', $inTracking->id)
            ->where('bookings.0.statusLabel', 'Prescribed · Ready at Counter')
            ->has('bookings.0.medicines', 0)
            ->where('bookings.0.medicationInstructions', null)
        );

    $inTracking->update([
        'status' => MedicineBooking::STATUS_COMPLETED,
        'amount' => 450,
        'payment_type' => 'UPI',
        'payment_status' => 'paid',
        'fulfilled_at' => now(),
    ]);

    $this->actingAs($patient, 'patient')
        ->get(route('patient.medicines.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('bookings.0.id', $inTracking->id)
            ->where('bookings.0.statusLabel', 'Completed')
            ->has('bookings.0.medicines', 1)
            ->where('bookings.0.medicationInstructions', 'Take 4 pills twice daily')
            ->where('bookings.0.amount', '450.00')
        );
});

test('authenticated patient can view dedicated booked and past medicines page and legacy tab query redirects cleanly', function () {
    $parent = Patient::factory()->create(['name' => 'Kavita Deshmukh']);
    $dependent = Patient::factory()->create([
        'name' => 'Vivaan Deshmukh',
        'parent_id' => $parent->id,
    ]);

    $active = MedicineBooking::factory()->create([
        'patient_id' => $parent->id,
        'status' => MedicineBooking::STATUS_PENDING,
        'requested_days' => 15,
    ]);

    $completed = MedicineBooking::factory()->completed()->create([
        'patient_id' => $dependent->id,
        'requested_days' => 30,
    ]);

    $this->actingAs($parent, 'patient')
        ->get(route('patient.medicines.index', ['tab' => 'bookings']))
        ->assertRedirect(route('patient.medicines.bookings'));

    $this->actingAs($parent, 'patient')
        ->get(route('patient.medicines.bookings', ['member' => $dependent->id, 'filter' => 'past']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/MedicineBookings')
            ->where('activeBookingsCount', 1)
            ->where('totalBookingsCount', 2)
            ->where('initialMemberId', $dependent->id)
            ->where('initialFilter', 'past')
            ->has('bookings', 2)
            ->where('bookings.0.id', $active->id)
            ->where('bookings.1.id', $completed->id)
        );
});

test('dependent cannot view, book, or cancel parent or sibling medicine bookings', function () {
    $parent = Patient::factory()->create(['name' => 'Primary Parent']);
    $dependent = Patient::factory()->create([
        'name' => 'First Child',
        'parent_id' => $parent->id,
    ]);
    $sibling = Patient::factory()->create([
        'name' => 'Second Child',
        'parent_id' => $parent->id,
    ]);

    $parentBooking = MedicineBooking::factory()->create([
        'patient_id' => $parent->id,
        'status' => MedicineBooking::STATUS_PENDING,
        'complaints' => 'Confidential parent complaint',
    ]);

    $siblingBooking = MedicineBooking::factory()->create([
        'patient_id' => $sibling->id,
        'status' => MedicineBooking::STATUS_PENDING,
        'complaints' => 'Confidential sibling complaint',
    ]);

    $ownBooking = MedicineBooking::factory()->create([
        'patient_id' => $dependent->id,
        'status' => MedicineBooking::STATUS_PENDING,
        'complaints' => 'Own cold symptoms',
    ]);

    // Dependent only sees self on book medicine page and only own bookings
    $this->actingAs($dependent, 'patient')
        ->get(route('patient.medicines.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/MedicineBooking')
            ->has('bookablePatients', 1)
            ->where('bookablePatients.0.id', $dependent->id)
            ->where('bookablePatients.0.name', 'First Child (Self)')
            ->has('bookings', 1)
            ->where('bookings.0.id', $ownBooking->id)
        );

    // Dependent only sees own bookings on bookings page even if querying parent member id
    $this->actingAs($dependent, 'patient')
        ->get(route('patient.medicines.bookings', ['member' => $parent->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/MedicineBookings')
            ->where('initialMemberId', null)
            ->has('bookablePatients', 1)
            ->has('bookings', 1)
            ->where('bookings.0.id', $ownBooking->id)
        );

    // Dependent cannot submit a medicine booking for parent or sibling
    $this->actingAs($dependent, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $parent->id,
            'fulfillment_type' => 'pickup',
            'improvement_percentage' => 50,
            'requested_days' => 15,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('patient_id');

    $this->actingAs($dependent, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $sibling->id,
            'fulfillment_type' => 'pickup',
            'improvement_percentage' => 50,
            'requested_days' => 15,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('patient_id');

    // Dependent cannot cancel parent or sibling medicine booking
    $this->actingAs($dependent, 'patient')
        ->deleteJson(route('patient.medicines.destroy', $parentBooking))
        ->assertForbidden();

    $this->actingAs($dependent, 'patient')
        ->deleteJson(route('patient.medicines.destroy', $siblingBooking))
        ->assertForbidden();

    expect($parentBooking->fresh()->status)->toBe(MedicineBooking::STATUS_PENDING)
        ->and($siblingBooking->fresh()->status)->toBe(MedicineBooking::STATUS_PENDING);
});

test('locked medicine booking cancel refuses ready, dispatched, and completed bookings', function (string $status) {
    $patient = Patient::factory()->create();

    $booking = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => $status,
    ]);

    $this->actingAs($patient, 'patient')
        ->deleteJson(route('patient.medicines.destroy', $booking))
        ->assertUnprocessable();

    expect($booking->fresh()->status)->toBe($status);
})->with([
    'ready' => MedicineBooking::STATUS_READY,
    'dispatched' => MedicineBooking::STATUS_DISPATCHED,
    'completed' => MedicineBooking::STATUS_COMPLETED,
]);

test('medicine booking broadcast event uses only private channels for admin, patient, and parent', function () {
    $parent = Patient::factory()->create();
    $dependent = Patient::factory()->create(['parent_id' => $parent->id]);

    $parentBooking = MedicineBooking::factory()->create(['patient_id' => $parent->id]);
    $dependentBooking = MedicineBooking::factory()->create(['patient_id' => $dependent->id]);

    $parentEvent = new MedicineBookingUpdated($parentBooking, 'created');
    $parentChannels = $parentEvent->broadcastOn();

    expect($parentChannels)->toHaveCount(2);
    foreach ($parentChannels as $channel) {
        expect($channel)->toBeInstanceOf(PrivateChannel::class);
    }
    expect(collect($parentChannels)->map->name->all())->toBe([
        'private-admin.medicine-bookings',
        'private-patient.medicine-bookings.'.MedicineBooking::familyChannelToken($parent->id),
    ]);

    $dependentEvent = new MedicineBookingUpdated($dependentBooking, 'updated');
    $dependentChannels = $dependentEvent->broadcastOn();

    expect($dependentChannels)->toHaveCount(3);
    foreach ($dependentChannels as $channel) {
        expect($channel)->toBeInstanceOf(PrivateChannel::class);
    }
    expect(collect($dependentChannels)->map->name->all())->toBe([
        'private-admin.medicine-bookings',
        'private-patient.medicine-bookings.'.MedicineBooking::familyChannelToken($dependent->id),
        'private-patient.medicine-bookings.'.MedicineBooking::familyChannelToken($parent->id),
    ]);
});

test('private patient medicine booking channel authorizes only the matching authenticated patient', function () {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-reverb-key',
        'broadcasting.connections.reverb.secret' => 'test-reverb-secret',
        'broadcasting.connections.reverb.app_id' => 'test-reverb-app',
    ]);

    app(BroadcastManager::class)->purge('reverb');
    require base_path('routes/channels.php');

    $parent = Patient::factory()->create();
    $dependent = Patient::factory()->create(['parent_id' => $parent->id]);
    $otherPatient = Patient::factory()->create();

    $parentChannel = 'private-patient.medicine-bookings.'.MedicineBooking::familyChannelToken($parent->id);
    $dependentChannel = 'private-patient.medicine-bookings.'.MedicineBooking::familyChannelToken($dependent->id);

    $this->actingAs($parent, 'patient')
        ->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $parentChannel,
        ])
        ->assertSuccessful()
        ->assertJsonStructure(['auth']);

    $this->actingAs($dependent, 'patient')
        ->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $dependentChannel,
        ])
        ->assertSuccessful()
        ->assertJsonStructure(['auth']);

    // Dependent cannot subscribe to parent's channel
    $this->actingAs($dependent, 'patient')
        ->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $parentChannel,
        ])
        ->assertForbidden();

    // Unrelated patient cannot subscribe to another family's channel
    $this->actingAs($otherPatient, 'patient')
        ->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $parentChannel,
        ])
        ->assertForbidden();

    // Unauthenticated guests cannot subscribe
    $this->postJson('/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => $parentChannel,
    ])->assertForbidden();
});
