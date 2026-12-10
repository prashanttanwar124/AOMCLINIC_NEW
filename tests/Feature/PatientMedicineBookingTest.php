<?php

use App\Events\MedicineBookingUpdated;
use App\Models\BookingSetting;
use App\Models\MedicineBooking;
use App\Models\Patient;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

test('guest patients are redirected to patient login from medicine booking routes', function () {
    $this->get(route('patient.medicines.index'))->assertRedirect(route('patient.login'));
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
            ->has('pickupDateOptions', 7)
            ->has('bookings', 0)
        );
});

test('patient can book clinic pickup medicine for self and courier medicine for dependent', function () {
    Event::fake([MedicineBookingUpdated::class]);

    $parent = Patient::factory()->create(['name' => 'Meera Joshi']);
    $dependent = Patient::factory()->create([
        'name' => 'Aarav Joshi',
        'parent_id' => $parent->id,
    ]);
    $today = BookingSetting::clinicToday()->toDateString();

    $this->actingAs($parent, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $parent->id,
            'request_type' => 'repeat',
            'fulfillment_type' => 'pickup',
            'preferred_date' => $today,
            'preferred_session' => 'morning',
            'requested_days' => 15,
            'complaints' => 'Fever, Cough, Cold & Throat Pain',
        ])
        ->assertOk()
        ->assertJsonStructure(['toast', 'bookingId']);

    $this->actingAs($parent, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $dependent->id,
            'request_type' => 'new_complaints',
            'fulfillment_type' => 'courier',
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
        ->and($selfBooking->preferred_session)->toBe('morning')
        ->and($selfBooking->requested_days)->toBe(15)
        ->and($selfBooking->status)->toBe(MedicineBooking::STATUS_PENDING);

    expect($depBooking)->not->toBeNull()
        ->and($depBooking->booked_by_patient_id)->toBe($parent->id)
        ->and($depBooking->fulfillment_type)->toBe(MedicineBooking::FULFILLMENT_COURIER)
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
            'request_type' => 'repeat',
            'fulfillment_type' => 'pickup',
            'preferred_date' => BookingSetting::clinicToday()->toDateString(),
            'preferred_session' => 'morning',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('patient_id');

    expect(MedicineBooking::count())->toBe(0);
});

test('patient cannot place a second active medicine booking for the same family member until completed or cancelled', function () {
    $patient = Patient::factory()->create();
    $today = BookingSetting::clinicToday()->toDateString();

    $existing = MedicineBooking::factory()->create([
        'patient_id' => $patient->id,
        'status' => MedicineBooking::STATUS_PENDING,
    ]);

    $this->actingAs($patient, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $patient->id,
            'request_type' => 'repeat',
            'fulfillment_type' => 'pickup',
            'preferred_date' => $today,
            'preferred_session' => 'evening',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('patient_id');

    // Once completed, patient can book again
    $existing->update(['status' => MedicineBooking::STATUS_COMPLETED]);

    $this->actingAs($patient, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $patient->id,
            'request_type' => 'repeat',
            'fulfillment_type' => 'pickup',
            'preferred_date' => $today,
            'preferred_session' => 'evening',
        ])
        ->assertOk();

    expect(MedicineBooking::where('patient_id', $patient->id)->count())->toBe(2);
});

test('patient can cancel a pending medicine booking but cannot cancel after clinic processes it', function () {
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

test('patient medicine booking validates pickup fields and courier address', function () {
    $patient = Patient::factory()->create();

    $this->actingAs($patient, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $patient->id,
            'request_type' => 'repeat',
            'fulfillment_type' => 'pickup',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['preferred_date', 'preferred_session']);

    $this->actingAs($patient, 'patient')
        ->postJson(route('patient.medicines.store'), [
            'patient_id' => $patient->id,
            'request_type' => 'repeat',
            'fulfillment_type' => 'courier',
            'delivery_address' => '',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('delivery_address');
});
