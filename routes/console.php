<?php

use App\Models\BookingSetting;
use Illuminate\Support\Facades\Schedule;

Schedule::command('appointments:rotate-delete-pin')
    ->dailyAt('00:00')
    ->timezone(BookingSetting::CLINIC_TIMEZONE)
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('follow-up:send-reminders')
    ->dailyAt('10:00')
    ->timezone(BookingSetting::CLINIC_TIMEZONE)
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('appointments:cleanup-uncompleted')
    ->dailyAt('23:55')
    ->timezone(BookingSetting::CLINIC_TIMEZONE)
    ->withoutOverlapping()
    ->onOneServer();
