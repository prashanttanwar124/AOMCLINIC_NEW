<?php

namespace App\Console\Commands;

use App\Models\AppointmentRubricChart;
use App\Models\ClinicSetting;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('clinic:sync-assets
    {--skip-logo : Skip syncing the HD clinic logo}
    {--skip-rubric-charts : Skip restoring missing legacy rubric chart files}
    {--force-rubric-charts : Overwrite existing legacy rubric chart files on disk}')]
#[Description('Sync the bundled HD clinic logo and missing legacy rubric chart images into live storage')]
class SyncClinicAssetsCommand extends Command
{
    public const LOGO_SOURCE_PATH = 'resources/assets/clinic/aom-clinic-logo-hd.png';

    public const LOGO_STORAGE_PATH = 'clinic/aom-clinic-logo-v2.png';

    public const LEGACY_RUBRIC_SOURCE_PATH = 'resources/assets/clinic/legacy-rubric-chart.jpg';

    public const LEGACY_RUBRIC_CAPTION = 'Anencephaly - Fetal Health Foundation';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $hasFailure = false;

        if (! (bool) $this->option('skip-logo')) {
            if (! $this->syncClinicLogo()) {
                $hasFailure = true;
            }
        }

        if (! (bool) $this->option('skip-rubric-charts')) {
            if (! $this->syncLegacyRubricCharts((bool) $this->option('force-rubric-charts'))) {
                $hasFailure = true;
            }
        }

        return $hasFailure ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Copy the bundled HD PNG clinic logo to public storage and point clinic settings at it.
     */
    protected function syncClinicLogo(): bool
    {
        $sourcePath = base_path(self::LOGO_SOURCE_PATH);

        if (! is_file($sourcePath)) {
            $this->error("Bundled clinic logo not found at {$sourcePath}.");

            return false;
        }

        $logoContents = file_get_contents($sourcePath);

        if ($logoContents === false) {
            $this->error("Unable to read bundled clinic logo at {$sourcePath}.");

            return false;
        }

        $written = Storage::disk('public')->put(self::LOGO_STORAGE_PATH, $logoContents);

        if (! $written) {
            $this->error('Failed to write clinic logo to public storage.');

            return false;
        }

        $settings = ClinicSetting::current();

        if (! $settings->exists) {
            $settings = new ClinicSetting;
        }

        $settings->logo_path = self::LOGO_STORAGE_PATH;
        $settings->save();

        if (! is_link(public_path('storage')) && ! is_dir(public_path('storage'))) {
            $this->call('storage:link');
        }

        $this->info('Clinic logo synced to public storage ('.self::LOGO_STORAGE_PATH.').');

        return true;
    }

    /**
     * Restore missing legacy migrated rubric chart image files into private storage.
     */
    protected function syncLegacyRubricCharts(bool $force): bool
    {
        $sourcePath = base_path(self::LEGACY_RUBRIC_SOURCE_PATH);

        if (! is_file($sourcePath)) {
            $this->error("Bundled legacy rubric chart not found at {$sourcePath}.");

            return false;
        }

        $chartContents = file_get_contents($sourcePath);

        if ($chartContents === false) {
            $this->error("Unable to read bundled legacy rubric chart at {$sourcePath}.");

            return false;
        }

        $sourceSize = strlen($chartContents);
        $disk = Storage::disk(AppointmentRubricChart::STORAGE_DISK);

        $charts = AppointmentRubricChart::query()
            ->where('file_size', $sourceSize)
            ->where('caption', self::LEGACY_RUBRIC_CAPTION)
            ->where('file_path', 'like', 'rubric-charts/%')
            ->get();

        $restored = 0;
        $alreadyPresent = 0;

        foreach ($charts as $chart) {
            if (! $force && $disk->exists($chart->file_path)) {
                $alreadyPresent++;

                continue;
            }

            if (! $disk->put($chart->file_path, $chartContents)) {
                $this->error("Failed to restore rubric chart file: {$chart->file_path}");

                return false;
            }

            $restored++;
        }

        $this->info(
            "Legacy rubric charts: {$restored} restored, {$alreadyPresent} already present (matched {$charts->count()} records)."
        );

        return true;
    }
}
