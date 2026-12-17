<?php

use App\Models\Appointment;
use App\Models\AppointmentRubricChart;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('guests cannot access rubric chart endpoints', function () {
    $appointment = Appointment::factory()->create();

    $this->getJson(route('admin.appointments.rubric-charts.index', $appointment))
        ->assertUnauthorized();

    $this->postJson(route('admin.appointments.rubric-charts.store', $appointment), [])
        ->assertUnauthorized();
});

test('admin can upload and list multiple rubric chart images named with patient first name, token, and date', function () {
    Storage::fake(AppointmentRubricChart::STORAGE_DISK);

    $user = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Rahul Sharma']);
    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => '2026-12-10',
        'appointment_number' => '4',
        'appointment_order' => 4,
    ]);

    $firstImage = UploadedFile::fake()->image('synthesis-mind.png', 1200, 900);
    $secondImage = UploadedFile::fake()->image('repertory-page-2.jpg', 1000, 800);

    $uploadResponse = $this->actingAs($user)
        ->postJson(route('admin.appointments.rubric-charts.store', $appointment), [
            'images' => [$firstImage, $secondImage],
            'caption' => 'Synthesis Repertory',
        ]);

    $uploadResponse->assertCreated()
        ->assertJsonPath('totalCount', 2)
        ->assertJsonCount(2, 'charts')
        ->assertJsonPath('charts.0.originalName', 'Rahul_Token-04_10-Dec-2026.png')
        ->assertJsonPath('charts.1.originalName', 'Rahul_Token-04_10-Dec-2026_2.jpg')
        ->assertJsonPath('charts.0.caption', 'Synthesis Repertory')
        ->assertJsonPath('charts.0.uploadedByName', $user->name);

    $charts = AppointmentRubricChart::query()
        ->where('appointment_id', $appointment->id)
        ->orderBy('id')
        ->get();

    expect($charts)->toHaveCount(2)
        ->and($charts[0]->original_name)->toBe('Rahul_Token-04_10-Dec-2026.png')
        ->and($charts[1]->original_name)->toBe('Rahul_Token-04_10-Dec-2026_2.jpg')
        ->and($charts[0]->file_path)->toStartWith("rubric-charts/{$appointment->id}/")
        ->and($charts[1]->file_path)->toStartWith("rubric-charts/{$appointment->id}/")
        ->and($charts[0]->file_path)->not->toContain('Rahul')
        ->and($charts[1]->file_path)->not->toContain('Rahul')
        ->and($charts[0]->file_path)->not->toBe($charts[1]->file_path);

    foreach ($charts as $chart) {
        Storage::disk(AppointmentRubricChart::STORAGE_DISK)->assertExists($chart->file_path);
    }

    $this->actingAs($user)
        ->get(route('admin.appointments.rubric-charts.show', [$appointment, $charts[0]]).'?download=1')
        ->assertOk()
        ->assertDownload('Rahul_Token-04_10-Dec-2026.png');

    $this->actingAs($user)
        ->getJson(route('admin.appointments.rubric-charts.index', $appointment))
        ->assertOk()
        ->assertJsonPath('totalCount', 2)
        ->assertJsonCount(2, 'charts');
});

test('admin can preview and download an uploaded rubric chart image', function () {
    Storage::fake(AppointmentRubricChart::STORAGE_DISK);

    $user = User::factory()->create();
    $appointment = Appointment::factory()->create();

    $file = UploadedFile::fake()->image('rubric-sheet.png', 640, 480);
    $storedPath = $file->store("rubric-charts/{$appointment->id}", AppointmentRubricChart::STORAGE_DISK);

    $chart = AppointmentRubricChart::factory()->create([
        'appointment_id' => $appointment->id,
        'uploaded_by' => $user->id,
        'file_path' => $storedPath,
        'original_name' => 'rubric-sheet.png',
        'mime_type' => 'image/png',
    ]);

    $previewResponse = $this->actingAs($user)
        ->get(route('admin.appointments.rubric-charts.show', [$appointment, $chart]))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $cacheControl = strtolower((string) $previewResponse->headers->get('Cache-Control'));
    expect($cacheControl)
        ->toContain('private')
        ->toContain('no-store')
        ->toContain('max-age=0');

    $this->actingAs($user)
        ->get(route('admin.appointments.rubric-charts.show', [$appointment, $chart]).'?download=1')
        ->assertOk()
        ->assertDownload('rubric-sheet.png');
});

test('admin can update a rubric chart note and delete the chart with its stored file', function () {
    Storage::fake(AppointmentRubricChart::STORAGE_DISK);

    $user = User::factory()->create();
    $appointment = Appointment::factory()->create();

    $file = UploadedFile::fake()->image('mind-rubrics.png', 500, 400);
    $storedPath = $file->store("rubric-charts/{$appointment->id}", AppointmentRubricChart::STORAGE_DISK);

    $chart = AppointmentRubricChart::factory()->create([
        'appointment_id' => $appointment->id,
        'uploaded_by' => $user->id,
        'file_path' => $storedPath,
        'original_name' => 'mind-rubrics.png',
        'caption' => null,
    ]);

    $this->actingAs($user)
        ->patchJson(route('admin.appointments.rubric-charts.update', [$appointment, $chart]), [
            'caption' => 'Mind & thermal rubrics',
        ])
        ->assertOk()
        ->assertJsonPath('chart.caption', 'Mind & thermal rubrics');

    expect($chart->fresh()->caption)->toBe('Mind & thermal rubrics');

    $this->actingAs($user)
        ->deleteJson(route('admin.appointments.rubric-charts.destroy', [$appointment, $chart]))
        ->assertOk()
        ->assertJsonPath('deletedId', $chart->id)
        ->assertJsonPath('totalCount', 0);

    expect(AppointmentRubricChart::query()->find($chart->id))->toBeNull();
    Storage::disk(AppointmentRubricChart::STORAGE_DISK)->assertMissing($storedPath);
});

test('rubric chart upload rejects non-image files and oversized images', function () {
    Storage::fake(AppointmentRubricChart::STORAGE_DISK);

    $user = User::factory()->create();
    $appointment = Appointment::factory()->create();

    $this->actingAs($user)
        ->postJson(route('admin.appointments.rubric-charts.store', $appointment), [
            'images' => [UploadedFile::fake()->create('malicious.svg', 10, 'image/svg+xml')],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['images.0']);

    $this->actingAs($user)
        ->postJson(route('admin.appointments.rubric-charts.store', $appointment), [
            'images' => [UploadedFile::fake()->create('document.pdf', 50, 'application/pdf')],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['images.0']);

    $this->actingAs($user)
        ->postJson(route('admin.appointments.rubric-charts.store', $appointment), [
            'images' => [UploadedFile::fake()->image('huge.png')->size(11000)],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['images.0']);
});

test('rubric chart routes prevent cross-appointment access', function () {
    Storage::fake(AppointmentRubricChart::STORAGE_DISK);

    $user = User::factory()->create();
    $appointmentA = Appointment::factory()->create();
    $appointmentB = Appointment::factory()->create();

    $file = UploadedFile::fake()->image('private-chart.png', 300, 300);
    $storedPath = $file->store("rubric-charts/{$appointmentA->id}", AppointmentRubricChart::STORAGE_DISK);

    $chartA = AppointmentRubricChart::factory()->create([
        'appointment_id' => $appointmentA->id,
        'file_path' => $storedPath,
    ]);

    $this->actingAs($user)
        ->get(route('admin.appointments.rubric-charts.show', [$appointmentB, $chartA]))
        ->assertNotFound();

    $this->actingAs($user)
        ->patchJson(route('admin.appointments.rubric-charts.update', [$appointmentB, $chartA]), [
            'caption' => 'Hijacked',
        ])
        ->assertNotFound();

    $this->actingAs($user)
        ->deleteJson(route('admin.appointments.rubric-charts.destroy', [$appointmentB, $chartA]))
        ->assertNotFound();
});

test('deleting an appointment removes its rubric chart files and records', function () {
    Storage::fake(AppointmentRubricChart::STORAGE_DISK);

    $user = User::factory()->create();
    $appointment = Appointment::factory()->create();

    $file = UploadedFile::fake()->image('to-delete.png', 400, 300);
    $storedPath = $file->store("rubric-charts/{$appointment->id}", AppointmentRubricChart::STORAGE_DISK);

    $chart = AppointmentRubricChart::factory()->create([
        'appointment_id' => $appointment->id,
        'file_path' => $storedPath,
    ]);

    $this->actingAs($user)
        ->deleteJson(route('admin.appointments.destroy', $appointment))
        ->assertOk();

    expect(AppointmentRubricChart::query()->find($chart->id))->toBeNull();
    Storage::disk(AppointmentRubricChart::STORAGE_DISK)->assertMissing($storedPath);
});

test('booking desk, appointments, and patients pages expose rubricChartsCount', function () {
    $user = User::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Rubric Count Patient']);

    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => today()->toDateString(),
        'appointment_number' => '1',
        'appointment_order' => 1,
        'slot' => Appointment::SLOT_MORNING,
    ]);

    AppointmentRubricChart::factory()->count(2)->create([
        'appointment_id' => $appointment->id,
        'uploaded_by' => $user->id,
    ]);

    $this->actingAs($user)
        ->get(route('booking'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Booking')
            ->where('appointments.0.rubricChartsCount', 2)
            ->missing('appointments.0.history'));

    $this->actingAs($user)
        ->getJson(route('admin.appointments.details', $appointment))
        ->assertOk()
        ->assertJsonPath('appointment.rubricChartsCount', 2)
        ->assertJsonPath('appointment.history.0.rubricChartsCount', 2);

    $this->actingAs($user)
        ->get(route('admin.appointments'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Appointments')
            ->where('appointments.data.0.rubricChartsCount', 2));

    $this->actingAs($user)
        ->get(route('admin.patients'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Patients')
            ->where('patients.data.0.appointments.0.rubricChartsCount', 2));
});
