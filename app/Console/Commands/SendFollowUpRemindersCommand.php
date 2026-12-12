<?php

namespace App\Console\Commands;

use App\Models\BookingSetting;
use App\Services\FollowUpReminderService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

class SendFollowUpRemindersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'follow-up:send-reminders
        {--date= : Send reminders for a specific follow-up date (Y-m-d), defaults to tomorrow}
        {--dry-run : Preview pending reminders without sending SMS}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send SMS follow-up reminders to patients scheduled for follow-up';

    /**
     * Execute the console command.
     */
    public function handle(FollowUpReminderService $reminderService): int
    {
        $dateOption = $this->option('date');
        $dryRun = (bool) $this->option('dry-run');

        if (is_string($dateOption) && $dateOption !== '') {
            try {
                $parsed = CarbonImmutable::createFromFormat('Y-m-d', $dateOption, BookingSetting::CLINIC_TIMEZONE);

                if ($parsed === false || $parsed->toDateString() !== $dateOption) {
                    $this->error('Invalid --date format. Expected Y-m-d (for example: 2026-12-02).');

                    return self::FAILURE;
                }

                $targetDate = $parsed->startOfDay();
            } catch (Throwable) {
                $this->error('Invalid --date format. Expected Y-m-d (for example: 2026-12-02).');

                return self::FAILURE;
            }
        } else {
            $targetDate = BookingSetting::clinicToday()->addDay();
        }

        $result = $reminderService->sendForDateRange($targetDate, $targetDate, $dryRun);

        if (! $dryRun && ! $result['configured']) {
            $this->error('SMS Gateway credentials are not configured.');

            return self::FAILURE;
        }

        $modeLabel = $dryRun ? '[Dry Run] ' : '';

        $this->info(
            "{$modeLabel}Follow-up reminders for {$targetDate->toDateString()}: "
            ."{$result['sent']} sent, {$result['skipped_missing_phone']} skipped (missing phone), {$result['failed']} failed."
        );

        foreach ($result['errors'] as $error) {
            $this->warn($error);
        }

        return $result['failed'] > 0 && $result['sent'] === 0
            ? self::FAILURE
            : self::SUCCESS;
    }
}
