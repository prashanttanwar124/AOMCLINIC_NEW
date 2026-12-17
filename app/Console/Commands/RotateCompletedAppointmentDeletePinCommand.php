<?php

namespace App\Console\Commands;

use App\Models\BookingSetting;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('appointments:rotate-delete-pin')]
#[Description('Generate a new daily 4-digit PIN for deleting completed appointments (IST)')]
class RotateCompletedAppointmentDeletePinCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $settings = BookingSetting::rotateDeletePin();
        $pinDate = $settings->completed_appointment_delete_pin_date?->toDateString()
            ?? BookingSetting::clinicToday()->toDateString();

        $this->info("Rotated completed-appointment delete PIN for {$pinDate} (IST).");

        return self::SUCCESS;
    }
}
