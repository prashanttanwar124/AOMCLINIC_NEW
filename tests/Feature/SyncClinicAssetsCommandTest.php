<?php

use App\Console\Commands\SyncClinicAssetsCommand;
use App\Models\Appointment;
use App\Models\AppointmentRubricChart;
use App\Models\ClinicSetting;
use Illuminate\Support\Facades\Storage;

test('clinic:sync-assets syncs the HD clinic logo and restores missing legacy rubric charts', function () {
    Storage::fake('public');
    Storage::fake(AppointmentRubricChart::STORAGE_DISK);

    ClinicSetting::query()->create([
        'clinic_name' => 'AOM Clinic',
        'phone' => '+91 98200 12345',
        'logo_path' => 'clinic/old-blurry.svg',
    ]);

    $legacySize = filesize(base_path(SyncClinicAssetsCommand::LEGACY_RUBRIC_SOURCE_PATH));
    $appointment = Appointment::factory()->create();

    $missingLegacy = AppointmentRubricChart::query()->create([
        'appointment_id' => $appointment->id,
        'file_path' => "rubric-charts/{$appointment->id}/legacy-missing.jpg",
        'original_name' => 'Sonu_Token-09_20-Apr-2026.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => $legacySize,
        'caption' => SyncClinicAssetsCommand::LEGACY_RUBRIC_CAPTION,
    ]);

    $existingLegacy = AppointmentRubricChart::query()->create([
        'appointment_id' => $appointment->id,
        'file_path' => "rubric-charts/{$appointment->id}/legacy-existing.jpg",
        'original_name' => 'Sonu_Token-35_08-May-2026.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => $legacySize,
        'caption' => SyncClinicAssetsCommand::LEGACY_RUBRIC_CAPTION,
    ]);
    Storage::disk(AppointmentRubricChart::STORAGE_DISK)->put($existingLegacy->file_path, 'custom-existing-bytes');

    $unrelatedMissing = AppointmentRubricChart::query()->create([
        'appointment_id' => $appointment->id,
        'file_path' => "rubric-charts/{$appointment->id}/unrelated-chart.png",
        'original_name' => 'Other_Token-01_10-Dec-2026.png',
        'mime_type' => 'image/png',
        'file_size' => 12345,
        'caption' => 'Synthesis Repertory',
    ]);

    $this->artisan('clinic:sync-assets')
        ->expectsOutputToContain('Clinic logo synced to public storage')
        ->expectsOutputToContain('Legacy rubric charts: 1 restored, 1 already present (matched 2 records).')
        ->assertSuccessful();

    Storage::disk('public')->assertExists(SyncClinicAssetsCommand::LOGO_STORAGE_PATH);
    expect(ClinicSetting::current()->logo_path)->toBe(SyncClinicAssetsCommand::LOGO_STORAGE_PATH)
        ->and(ClinicSetting::current()->clinic_name)->toBe('AOM Clinic')
        ->and(ClinicSetting::current()->phone)->toBe('+91 98200 12345');

    Storage::disk(AppointmentRubricChart::STORAGE_DISK)->assertExists($missingLegacy->file_path);
    expect(Storage::disk(AppointmentRubricChart::STORAGE_DISK)->get($missingLegacy->file_path))
        ->toBe(file_get_contents(base_path(SyncClinicAssetsCommand::LEGACY_RUBRIC_SOURCE_PATH)));

    expect(Storage::disk(AppointmentRubricChart::STORAGE_DISK)->get($existingLegacy->file_path))
        ->toBe('custom-existing-bytes');

    Storage::disk(AppointmentRubricChart::STORAGE_DISK)->assertMissing($unrelatedMissing->file_path);
});

test('clinic:sync-assets respects skip and force options', function () {
    Storage::fake('public');
    Storage::fake(AppointmentRubricChart::STORAGE_DISK);

    ClinicSetting::query()->create([
        'clinic_name' => 'AOM Clinic',
        'logo_path' => 'clinic/keep-me.png',
    ]);

    $legacySize = filesize(base_path(SyncClinicAssetsCommand::LEGACY_RUBRIC_SOURCE_PATH));
    $appointment = Appointment::factory()->create();

    $existingLegacy = AppointmentRubricChart::query()->create([
        'appointment_id' => $appointment->id,
        'file_path' => "rubric-charts/{$appointment->id}/legacy-existing.jpg",
        'original_name' => 'Sonu_Token-09_20-Apr-2026.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => $legacySize,
        'caption' => SyncClinicAssetsCommand::LEGACY_RUBRIC_CAPTION,
    ]);
    Storage::disk(AppointmentRubricChart::STORAGE_DISK)->put($existingLegacy->file_path, 'old-bytes');

    $this->artisan('clinic:sync-assets --skip-logo --force-rubric-charts')
        ->expectsOutputToContain('Legacy rubric charts: 1 restored, 0 already present (matched 1 records).')
        ->assertSuccessful();

    Storage::disk('public')->assertMissing(SyncClinicAssetsCommand::LOGO_STORAGE_PATH);
    expect(ClinicSetting::current()->logo_path)->toBe('clinic/keep-me.png')
        ->and(Storage::disk(AppointmentRubricChart::STORAGE_DISK)->get($existingLegacy->file_path))
        ->toBe(file_get_contents(base_path(SyncClinicAssetsCommand::LEGACY_RUBRIC_SOURCE_PATH)));
});
