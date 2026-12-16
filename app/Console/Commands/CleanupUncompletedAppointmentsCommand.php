<?php

namespace App\Console\Commands;

use App\Models\Appointment;
use App\Models\AppointmentRubricChart;
use App\Models\BookingSetting;
use App\Models\MedicineStock;
use App\Models\MissedAppointment;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

#[Signature('appointments:cleanup-uncompleted
    {--before= : Delete pending and on-hold appointments on or before this date (Y-m-d), defaults to today in IST}
    {--dry-run : Preview how many appointments would be deleted without modifying data}')]
#[Description('Delete uncompleted pending and on-hold appointments on or before today (IST) while preserving future bookings and completed visits')]
class CleanupUncompletedAppointmentsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $cutoffDate = $this->resolveCutoffDate();

        if ($cutoffDate === null) {
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $baseQuery = $this->targetQuery($cutoffDate);

        if ($dryRun) {
            $totalCount = (clone $baseQuery)->count();
            $onHoldCount = (clone $baseQuery)->where(function (Builder $query): void {
                $query->where('on_hold', true)
                    ->orWhereIn('status', ['hold', 'Hold', 'HOLD']);
            })->count();
            $pendingCount = $totalCount - $onHoldCount;

            $this->info(
                "[Dry Run] Would delete {$totalCount} uncompleted appointments on or before {$cutoffDate->toDateString()} ({$pendingCount} pending, {$onHoldCount} on hold)."
            );

            return self::SUCCESS;
        }

        $deletedTotal = 0;
        $deletedOnHold = 0;
        $deletedPending = 0;
        $deletedFiles = 0;

        $disk = Storage::disk(AppointmentRubricChart::STORAGE_DISK);

        (clone $baseQuery)
            ->select(['id'])
            ->chunkById(100, function ($chunk) use (
                $cutoffDate,
                $disk,
                &$deletedTotal,
                &$deletedOnHold,
                &$deletedPending,
                &$deletedFiles,
            ): void {
                foreach ($chunk as $row) {
                    $result = DB::transaction(function () use ($row, $cutoffDate): ?array {
                        /** @var Appointment|null $locked */
                        $locked = Appointment::query()
                            ->lockForUpdate()
                            ->find($row->id);

                        if ($locked === null || ! $this->isEligibleForCleanup($locked, $cutoffDate)) {
                            return null;
                        }

                        $wasHold = (bool) $locked->on_hold
                            || Str::lower(trim((string) ($locked->status ?? ''))) === 'hold';

                        if ((bool) $locked->medicine_status === true) {
                            $this->restoreDeductedMedicineStock($locked);
                        }

                        $filePaths = $locked->rubricCharts()
                            ->pluck('file_path')
                            ->filter(fn (mixed $path): bool => is_string($path) && $path !== '')
                            ->values()
                            ->all();

                        MissedAppointment::archiveFromAppointment(
                            $locked,
                            MissedAppointment::SOURCE_NIGHTLY_CLEANUP,
                        );

                        $locked->vital()->delete();
                        $locked->paymentTransactions()->delete();
                        $locked->delete();

                        return [
                            'was_hold' => $wasHold,
                            'file_paths' => $filePaths,
                        ];
                    });

                    if ($result === null) {
                        continue;
                    }

                    $deletedTotal++;

                    if ($result['was_hold']) {
                        $deletedOnHold++;
                    } else {
                        $deletedPending++;
                    }

                    foreach ($result['file_paths'] as $filePath) {
                        if ($disk->exists($filePath)) {
                            $disk->delete($filePath);
                            $deletedFiles++;
                        }
                    }
                }
            });

        $fileSuffix = $deletedFiles > 0 ? " and {$deletedFiles} rubric chart file(s)" : '';

        $this->info(
            "Deleted {$deletedTotal} uncompleted appointments on or before {$cutoffDate->toDateString()} ({$deletedPending} pending, {$deletedOnHold} on hold){$fileSuffix}."
        );

        return self::SUCCESS;
    }

    /**
     * Resolve and validate the inclusive cutoff date in the clinic timezone.
     */
    private function resolveCutoffDate(): ?CarbonImmutable
    {
        $beforeOption = $this->option('before');

        if (! is_string($beforeOption) || trim($beforeOption) === '') {
            return BookingSetting::clinicToday();
        }

        $trimmed = trim($beforeOption);

        try {
            $parsed = CarbonImmutable::createFromFormat('Y-m-d', $trimmed, BookingSetting::CLINIC_TIMEZONE);

            if ($parsed === false || $parsed->toDateString() !== $trimmed) {
                $this->error('Invalid --before date format. Expected Y-m-d (for example: 2026-12-15).');

                return null;
            }

            return $parsed->startOfDay();
        } catch (Throwable) {
            $this->error('Invalid --before date format. Expected Y-m-d (for example: 2026-12-15).');

            return null;
        }
    }

    /**
     * Build the base query targeting uncompleted pending and on-hold appointments on or before the cutoff date.
     *
     * @return Builder<Appointment>
     */
    private function targetQuery(CarbonImmutable $cutoffDate): Builder
    {
        return Appointment::query()
            ->dateTo($cutoffDate)
            ->notCompleted()
            ->where(function (Builder $query): void {
                $query->where('on_hold', true)
                    ->orWhereNull('status')
                    ->orWhereIn('status', ['pending', 'Pending', 'PENDING', 'hold', 'Hold', 'HOLD']);
            });
    }

    /**
     * Re-verify inside the row lock that the appointment is still eligible for nightly cleanup.
     */
    private function isEligibleForCleanup(Appointment $appointment, CarbonImmutable $cutoffDate): bool
    {
        if ($appointment->appointment_date === null) {
            return false;
        }

        if ($appointment->appointment_date->toDateString() > $cutoffDate->toDateString()) {
            return false;
        }

        $normalizedStatus = Str::lower(trim((string) ($appointment->status ?? '')));

        if ($normalizedStatus === 'complete') {
            return false;
        }

        return (bool) $appointment->on_hold
            || $normalizedStatus === ''
            || in_array($normalizedStatus, ['pending', 'hold'], true);
    }

    /**
     * Restore inventory stock quantities if medicines were previously dispensed on the appointment.
     */
    private function restoreDeductedMedicineStock(Appointment $appointment): void
    {
        $restoreQuantities = [];

        foreach ($appointment->medicines ?? [] as $med) {
            if (! is_array($med) || ! isset($med['id'])) {
                continue;
            }

            $idParts = array_map('trim', explode('|', (string) $med['id']));

            if (
                count($idParts) === 3
                && ctype_digit($idParts[0])
                && ctype_digit($idParts[1])
                && ctype_digit($idParts[2])
            ) {
                $normalizedKey = "{$idParts[0]} | {$idParts[1]} | {$idParts[2]}";
                $quantity = (int) ($med['quantity'] ?? 0);

                if ($quantity > 0) {
                    $restoreQuantities[$normalizedKey] = ($restoreQuantities[$normalizedKey] ?? 0) + $quantity;
                }
            }
        }

        ksort($restoreQuantities);

        foreach ($restoreQuantities as $idKey => $quantity) {
            [$medicineId, $categoryId, $sizeId] = array_map('intval', explode(' | ', $idKey));

            $stock = MedicineStock::query()
                ->where('medicine_id', $medicineId)
                ->where('category_id', $categoryId)
                ->where('size_id', $sizeId)
                ->lockForUpdate()
                ->first();

            if ($stock !== null) {
                $stock->update([
                    'quantity' => $stock->quantity + $quantity,
                ]);
            }
        }
    }
}
