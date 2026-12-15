<?php

use App\Models\BookingSetting;
use Illuminate\Support\Facades\Schedule;

Schedule::command('follow-up:send-reminders')
    ->dailyAt('10:00')
    ->timezone(BookingSetting::CLINIC_TIMEZONE)
    ->withoutOverlapping()
    ->onOneServer();

// Temporary test schedule — remove after verifying Forge scheduler
Schedule::command('sms:test-otp')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();
