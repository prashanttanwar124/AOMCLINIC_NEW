<?php

use App\Models\BookingSetting;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('follow-up:send-reminders')
    ->dailyAt('10:00')
    ->timezone(BookingSetting::CLINIC_TIMEZONE)
    ->withoutOverlapping()
    ->onOneServer();
