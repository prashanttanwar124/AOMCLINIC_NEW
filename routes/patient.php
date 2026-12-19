<?php

use App\Http\Controllers\Patient\Auth\AuthenticatedPatientSessionController;
use App\Http\Controllers\Patient\Auth\PatientOtpPasswordResetController;
use App\Http\Controllers\Patient\PatientAppointmentController;
use App\Http\Controllers\Patient\PatientDashboardController;
use App\Http\Controllers\Patient\PatientLiveStatusController;
use App\Http\Controllers\Patient\PatientMedicineBookingController;
use App\Http\Controllers\Patient\WalkInRegistrationController;
use Illuminate\Support\Facades\Route;

Route::prefix('care')->name('patient.')->group(function () {
    Route::middleware('guest:patient')->group(function () {
        Route::get('login', [AuthenticatedPatientSessionController::class, 'create'])->name('login');
        Route::post('login', [AuthenticatedPatientSessionController::class, 'store'])
            ->middleware('throttle:patient-login')
            ->name('login.store');

        Route::get('forgot-password', [PatientOtpPasswordResetController::class, 'create'])->name('password.request');
        Route::prefix('forgot-password/otp')->name('password.otp.')->group(function () {
            Route::post('send', [PatientOtpPasswordResetController::class, 'sendOtp'])
                ->middleware('throttle:otp-send')
                ->name('send');
            Route::post('verify', [PatientOtpPasswordResetController::class, 'verifyOtp'])
                ->middleware('throttle:otp-verify')
                ->name('verify');
            Route::post('reset', [PatientOtpPasswordResetController::class, 'resetPassword'])
                ->name('reset');
            Route::post('cancel', [PatientOtpPasswordResetController::class, 'cancel'])
                ->name('cancel');
        });

        Route::post('walk-in/register', [WalkInRegistrationController::class, 'register'])
            ->middleware('throttle:10,1')
            ->name('walk-in.register');
    });

    Route::get('walk-in', [WalkInRegistrationController::class, 'show'])->name('walk-in');
    Route::prefix('walk-in')->name('walk-in.')->group(function () {
        Route::post('verify-pin', [WalkInRegistrationController::class, 'verifyPin'])
            ->middleware('throttle:15,1')
            ->name('verify-pin');
        Route::post('check-phone', [WalkInRegistrationController::class, 'checkPhone'])
            ->middleware('throttle:20,1')
            ->name('check-phone');
        Route::post('check-name', [WalkInRegistrationController::class, 'checkName'])
            ->middleware('throttle:20,1')
            ->name('check-name');
    });

    Route::middleware('auth.patient:patient,web')->group(function () {
        Route::get('live-status', [PatientLiveStatusController::class, 'show'])->name('live-status');
    });

    Route::middleware('auth.patient:patient')->group(function () {
        Route::get('dashboard', PatientDashboardController::class)->name('dashboard');
        Route::get('appointments', [PatientAppointmentController::class, 'index'])->name('appointments.index');
        Route::get('appointments/create', [PatientAppointmentController::class, 'create'])->name('appointments.create');
        Route::post('appointments', [PatientAppointmentController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('appointments.store');
        Route::patch('appointments/{appointment}', [PatientAppointmentController::class, 'update'])
            ->name('appointments.update');
        Route::delete('appointments/{appointment}', [PatientAppointmentController::class, 'destroy'])
            ->name('appointments.destroy');

        Route::get('medicines', [PatientMedicineBookingController::class, 'index'])->name('medicines.index');
        Route::get('medicines/bookings', [PatientMedicineBookingController::class, 'bookings'])->name('medicines.bookings');
        Route::post('medicines', [PatientMedicineBookingController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('medicines.store');
        Route::delete('medicines/{medicineBooking}', [PatientMedicineBookingController::class, 'destroy'])
            ->name('medicines.destroy');

        Route::post('logout', [AuthenticatedPatientSessionController::class, 'destroy'])->name('logout');
    });
});
