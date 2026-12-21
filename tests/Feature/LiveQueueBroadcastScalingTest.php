<?php

use App\Events\QueueUpdated;
use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\Patient;
use App\Models\User;
use App\Services\LiveQueueSnapshotService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

test('live status renders lean cached public queue and matches logged-in patient family tokens without leaking PHI into cache', function () {
    Cache::flush();

    $today = BookingSetting::clinicToday()->toDateString();
    $otherPatient = Patient::factory()->create(['name' => 'Confidential Other Patient']);
    $familyHead = Patient::factory()->create(['name' => 'Aarav Sharma']);
    $dependent = Patient::factory()->create([
        'name' => 'Diya Sharma',
        'parent_id' => $familyHead->id,
    ]);

    Appointment::factory()->create([
        'patient_id' => $otherPatient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '01',
        'appointment_order' => 1,
        'status' => 'pending',
        'on_hold' => false,
        'present_complaint' => 'Secret clinical note that must never be in live queue cache',
    ]);

    Appointment::factory()->create([
        'patient_id' => $otherPatient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '02',
        'appointment_order' => 2,
        'status' => 'pending',
        'on_hold' => false,
    ]);

    Appointment::factory()->create([
        'patient_id' => $dependent->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '03',
        'appointment_order' => 3,
        'status' => 'pending',
        'on_hold' => false,
    ]);

    $this->actingAs($familyHead, 'patient')
        ->get(route('patient.live-status'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/LiveStatus')
            ->where('morningRunningToken', '01')
            ->has('morningQueue', 3)
            ->where('morningQueue.0.status', 'running')
            ->where('morningQueue.0.isPatient', false)
            ->where('morningQueue.1.status', 'pending')
            ->where('morningQueue.2.token', '03')
            ->where('morningQueue.2.isPatient', true)
            ->has('patientAppointmentsToday', 1)
            ->where('patientAppointmentsToday.0.patientName', 'Diya Sharma')
            ->where('patientAppointmentsToday.0.queuePosition', 1)
        );

    // Ensure the shared public snapshot contains zero patient names or clinical notes
    $cachedJson = json_encode(app(LiveQueueSnapshotService::class)->getPublicSnapshot());
    expect($cachedJson)
        ->not->toContain('Confidential Other Patient')
        ->not->toContain('Diya Sharma')
        ->not->toContain('Secret clinical note');
});

test('non-queue saves broadcast affectsPublicQueue=false with null snapshot while completing today pushes updated compact snapshot', function () {
    Cache::flush();

    $staff = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Private Patient Name']);
    $today = BookingSetting::clinicToday()->toDateString();

    $firstApt = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '01',
        'appointment_order' => 1,
        'status' => 'pending',
        'on_hold' => false,
    ]);

    Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today,
        'slot' => Appointment::SLOT_MORNING,
        'appointment_number' => '02',
        'appointment_order' => 2,
        'status' => 'pending',
        'on_hold' => false,
    ]);

    // 1. Vitals save must NOT trigger patient live-status reloads
    Event::fake([QueueUpdated::class]);

    $this->actingAs($staff)
        ->patch(route('admin.vitals-tracking.update', $firstApt), [
            'temperature' => '98.6',
            'pulse_rate' => '76',
        ])
        ->assertRedirect();

    Event::assertDispatched(QueueUpdated::class, function (QueueUpdated $event): bool {
        $payload = $event->broadcastWith();

        return $event->affectsPublicQueue === false
            && $event->affectsBooking === false
            && $payload['snapshot'] === null;
    });

    // 2. Draft note save (complete=false) on Booking Desk must NOT trigger patient live-status reloads
    Event::fake([QueueUpdated::class]);

    $this->actingAs($staff)
        ->patchJson(route('booking.update', $firstApt), [
            'chief_complaint' => 'Updated draft clinical notes',
            'present_complaint' => 'Updated draft clinical notes',
            'treatment' => 'Draft rubric entry',
            'medication_instructions' => 'BD for 4 days',
            'amount' => '300',
            'medicines' => [
                ['id' => '1 | 1 | 1', 'label' => 'NUX V | 200', 'quantity' => 1],
            ],
            'complete' => false,
        ])
        ->assertOk();

    Event::assertDispatched(QueueUpdated::class, function (QueueUpdated $event): bool {
        return $event->affectsPublicQueue === false
            && $event->affectsBooking === false
            && $event->snapshot === null;
    });

    // 3. Completing today's appointment pushes compact zero-PHI snapshot advancing token #02 to running ('r')
    Event::fake([QueueUpdated::class]);

    $this->actingAs($staff)
        ->patchJson(route('booking.update', $firstApt), [
            'chief_complaint' => 'Finalized visit',
            'present_complaint' => 'Finalized visit',
            'treatment' => 'Finalized rubric entry',
            'medication_instructions' => 'BD for 4 days',
            'amount' => '300',
            'medicines' => [
                ['id' => '1 | 1 | 1', 'label' => 'NUX V | 200', 'quantity' => 1],
            ],
            'complete' => true,
        ])
        ->assertOk();

    Event::assertDispatched(QueueUpdated::class, function (QueueUpdated $event): bool {
        $payload = $event->broadcastWith();
        $snapshot = $payload['snapshot'];

        if (! is_array($snapshot)) {
            return false;
        }

        $serialized = json_encode($payload);

        return $event->affectsPublicQueue === true
            && $snapshot['morningRunningToken'] === '02'
            && $snapshot['m'] === [
                ['01', 1, 'c'],
                ['02', 2, 'r'],
            ]
            && is_string($serialized)
            && ! str_contains($serialized, 'Private Patient Name');
    });
});

test('reverb metrics service labels dedicated live-status-viewers channel cleanly', function () {
    $admin = User::factory()->withRole('admin')->create();

    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.app_id' => '999',
        'broadcasting.connections.reverb.key' => 'key',
        'broadcasting.connections.reverb.secret' => 'secret',
        'broadcasting.connections.reverb.options.scheme' => 'http',
        'broadcasting.connections.reverb.options.host' => '127.0.0.1',
        'broadcasting.connections.reverb.options.port' => 8080,
    ]);

    Http::fake([
        'http://127.0.0.1:8080/apps/999/connections*' => Http::response(['connections' => 105], 200),
        'http://127.0.0.1:8080/apps/999/channels*' => Http::response([
            'channels' => [
                'live-queue' => ['subscription_count' => 105],
                'live-status-viewers' => ['subscription_count' => 100],
            ],
        ], 200),
    ]);

    $this->actingAs($admin)
        ->getJson(route('admin.dashboard.broadcast-status'))
        ->assertOk()
        ->assertJsonPath('channels.1.name', 'live-status-viewers')
        ->assertJsonPath('channels.1.label', 'Live Status Viewers')
        ->assertJsonPath('channels.1.subscribers', 100);
});
