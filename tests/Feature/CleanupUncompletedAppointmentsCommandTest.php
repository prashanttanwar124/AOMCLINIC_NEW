<?php

use App\Models\Appointment;
use App\Models\AppointmentRubricChart;
use App\Models\AppointmentVital;
use App\Models\BookingSetting;
use App\Models\Patient;
use Illuminate\Support\Facades\Storage;

test('appointments:cleanup-uncompleted deletes today and past pending/hold appointments while preserving future and completed visits', function () {
    Storage::fake(AppointmentRubricChart::STORAGE_DISK);

    $today = BookingSetting::clinicToday();
    $yesterday = $today->subDay();
    $tomorrow = $today->addDay();

    $patient = Patient::factory()->create();

    $todayPending = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today->toDateString(),
        'status' => 'pending',
        'on_hold' => false,
    ]);

    $todayOnHold = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today->toDateString(),
        'status' => 'pending',
        'on_hold' => true,
    ]);

    AppointmentVital::query()->create([
        'appointment_id' => $todayOnHold->id,
        'temperature' => '98.6',
    ]);

    $chartPath = "rubric-charts/{$todayOnHold->id}/test-chart.jpg";
    Storage::disk(AppointmentRubricChart::STORAGE_DISK)->put($chartPath, 'fake-image');
    AppointmentRubricChart::query()->create([
        'appointment_id' => $todayOnHold->id,
        'file_path' => $chartPath,
        'original_name' => 'chart.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 10,
    ]);

    $pastLegacyHold = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $yesterday->toDateString(),
        'status' => 'hold',
        'on_hold' => false,
    ]);

    $todayCompleted = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today->toDateString(),
        'status' => 'complete',
        'on_hold' => false,
    ]);

    $todayCompletedWithHoldFlag = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $today->toDateString(),
        'status' => 'complete',
        'on_hold' => true,
    ]);

    $tomorrowPending = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $tomorrow->toDateString(),
        'status' => 'pending',
        'on_hold' => false,
    ]);

    $tomorrowOnHold = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => $tomorrow->toDateString(),
        'status' => 'pending',
        'on_hold' => true,
    ]);

    // Dry run previews counts without deleting anything
    $this->artisan('appointments:cleanup-uncompleted --dry-run')
        ->expectsOutputToContain("[Dry Run] Would delete 3 uncompleted appointments on or before {$today->toDateString()} (1 pending, 2 on hold).")
        ->assertSuccessful();

    expect(Appointment::query()->count())->toBe(7);

    // Live run deletes only today/past pending & hold appointments and cleans up vitals + chart files
    $this->artisan('appointments:cleanup-uncompleted')
        ->expectsOutputToContain("Deleted 3 uncompleted appointments on or before {$today->toDateString()} (1 pending, 2 on hold) and 1 rubric chart file(s).")
        ->assertSuccessful();

    expect(Appointment::query()->find($todayPending->id))->toBeNull()
        ->and(Appointment::query()->find($todayOnHold->id))->toBeNull()
        ->and(Appointment::query()->find($pastLegacyHold->id))->toBeNull()
        ->and(AppointmentVital::query()->where('appointment_id', $todayOnHold->id)->exists())->toBeFalse()
        ->and(AppointmentRubricChart::query()->where('appointment_id', $todayOnHold->id)->exists())->toBeFalse()
        ->and(Appointment::query()->find($todayCompleted->id))->not->toBeNull()
        ->and(Appointment::query()->find($todayCompletedWithHoldFlag->id))->not->toBeNull()
        ->and(Appointment::query()->find($tomorrowPending->id))->not->toBeNull()
        ->and(Appointment::query()->find($tomorrowOnHold->id))->not->toBeNull();

    Storage::disk(AppointmentRubricChart::STORAGE_DISK)->assertMissing($chartPath);
});

test('appointments:cleanup-uncompleted supports --before date option and rejects invalid formats', function () {
    $patient = Patient::factory()->create();

    $olderPending = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => '2026-12-10',
        'status' => 'pending',
        'on_hold' => false,
    ]);

    $newerPending = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_date' => '2026-12-12',
        'status' => 'pending',
        'on_hold' => false,
    ]);

    $this->artisan('appointments:cleanup-uncompleted --before=12-10-2026')
        ->expectsOutputToContain('Invalid --before date format')
        ->assertFailed();

    $this->artisan('appointments:cleanup-uncompleted --before=2026-12-10')
        ->expectsOutputToContain('Deleted 1 uncompleted appointments on or before 2026-12-10 (1 pending, 0 on hold).')
        ->assertSuccessful();

    expect(Appointment::query()->find($olderPending->id))->toBeNull()
        ->and(Appointment::query()->find($newerPending->id))->not->toBeNull();
});
