<?php

use App\Http\Controllers\Admin\AppointmentBookingController;
use App\Http\Controllers\Admin\AppointmentController;
use App\Http\Controllers\Admin\AppointmentRubricChartController;
use App\Http\Controllers\Admin\BalancePaymentController;
use App\Http\Controllers\Admin\BookingSettingController;
use App\Http\Controllers\Admin\CertificateTypeController;
use App\Http\Controllers\Admin\ClinicSettingController;
use App\Http\Controllers\Admin\CourierParcelController;
use App\Http\Controllers\Admin\CurrentAppointmentController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FollowUpReminderController;
use App\Http\Controllers\Admin\IntercomMessageController;
use App\Http\Controllers\Admin\LiveDisplayController;
use App\Http\Controllers\Admin\MedicalCertificateController;
use App\Http\Controllers\Admin\MedicineBookingController;
use App\Http\Controllers\Admin\MedicineController;
use App\Http\Controllers\Admin\MedicineTrackingController;
use App\Http\Controllers\Admin\MissedAppointmentController;
use App\Http\Controllers\Admin\PatientController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\StaffTodoController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VitalsTrackingController;
use App\Http\Middleware\EnsureStaffOnlyForLiveDisplay;
use Illuminate\Support\Facades\Route;

Route::get('live-display', LiveDisplayController::class)
    ->middleware([EnsureStaffOnlyForLiveDisplay::class])
    ->name('admin.live-display');
Route::get('live-display/snapshot', [LiveDisplayController::class, 'snapshot'])
    ->middleware([EnsureStaffOnlyForLiveDisplay::class])
    ->name('admin.live-display.snapshot');

Route::middleware(['auth', 'permission:access admin panel'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('dashboard/broadcast-status', [DashboardController::class, 'broadcastStatus'])->name('admin.dashboard.broadcast-status');
    Route::post('dashboard/todos', [StaffTodoController::class, 'store'])->name('admin.dashboard.todos.store');
    Route::patch('dashboard/todos/{staffTodo}', [StaffTodoController::class, 'update'])->name('admin.dashboard.todos.update');
    Route::delete('dashboard/todos/{staffTodo}', [StaffTodoController::class, 'destroy'])->name('admin.dashboard.todos.destroy');

    Route::get('intercom/messages', [IntercomMessageController::class, 'index'])->name('admin.intercom.index');
    Route::post('intercom/messages', [IntercomMessageController::class, 'store'])->name('admin.intercom.store');
    Route::patch('intercom/messages/{intercomMessage}/acknowledge', [IntercomMessageController::class, 'acknowledge'])->name('admin.intercom.acknowledge');

    Route::middleware(['permission:manage patients'])->group(function () {
        Route::get('booking', [CurrentAppointmentController::class, 'index'])->name('booking');
        Route::patch('booking/{appointment}/hold', [CurrentAppointmentController::class, 'toggleHold'])
            ->name('booking.hold.toggle');
        Route::patch('booking/{appointment}', [CurrentAppointmentController::class, 'update'])
            ->name('booking.update');

        Route::get('appointments/book', [AppointmentBookingController::class, 'create'])->name('admin.appointments.book');
        Route::post('appointments/book', [AppointmentBookingController::class, 'store'])->name('admin.appointments.book.store');
        Route::get('appointments/report', [AppointmentController::class, 'report'])->name('admin.appointments.report');
        Route::get('appointments/{appointment}/details', [AppointmentController::class, 'details'])->name('admin.appointments.details');
        Route::get('appointments/{appointment}/receipt', [AppointmentController::class, 'receipt'])->name('admin.appointments.receipt');
        Route::get('appointments/{appointment}/rubric-charts', [AppointmentRubricChartController::class, 'index'])->name('admin.appointments.rubric-charts.index');
        Route::post('appointments/{appointment}/rubric-charts', [AppointmentRubricChartController::class, 'store'])->name('admin.appointments.rubric-charts.store');
        Route::get('appointments/{appointment}/rubric-charts/{rubricChart}', [AppointmentRubricChartController::class, 'show'])->name('admin.appointments.rubric-charts.show');
        Route::patch('appointments/{appointment}/rubric-charts/{rubricChart}', [AppointmentRubricChartController::class, 'update'])->name('admin.appointments.rubric-charts.update');
        Route::delete('appointments/{appointment}/rubric-charts/{rubricChart}', [AppointmentRubricChartController::class, 'destroy'])->name('admin.appointments.rubric-charts.destroy');
        Route::delete('appointments/{appointment}', [AppointmentController::class, 'destroy'])->name('admin.appointments.destroy');
        Route::get('appointments', [AppointmentController::class, 'index'])->name('admin.appointments');

        Route::get('missed-appointments', [MissedAppointmentController::class, 'index'])->name('admin.missed-appointments');
        Route::patch('missed-appointments/patients/{patient}/controls', [MissedAppointmentController::class, 'updatePatientControls'])
            ->name('admin.missed-appointments.patient-controls');
        Route::delete('missed-appointments/{missedAppointment}', [MissedAppointmentController::class, 'destroy'])
            ->name('admin.missed-appointments.destroy');

        Route::get('patients/search', [PatientController::class, 'search'])->name('admin.patients.search');
        Route::get('patients/{patient}/balances', [BalancePaymentController::class, 'patientBalances'])->name('admin.patients.balances');
        Route::get('patients/{patient}/history', [PatientController::class, 'history'])->name('admin.patients.history');
        Route::post('balances/{source}/{recordId}/settle', [BalancePaymentController::class, 'settle'])
            ->whereIn('source', ['appointment', 'medicine_booking', 'courier_parcel'])
            ->whereNumber('recordId')
            ->name('admin.balances.settle');
        Route::get('patients/{patient}/medicine-history', [PatientController::class, 'medicineHistory'])->name('admin.patients.medicine-history');
        Route::post('patients/{patient}/join', [PatientController::class, 'join'])->name('admin.patients.join');
        Route::post('patients/{patient}/unlink', [PatientController::class, 'unlink'])->name('admin.patients.unlink');
        Route::get('patients', [PatientController::class, 'index'])->name('admin.patients');
        Route::post('patients', [PatientController::class, 'store'])->name('admin.patients.store');
        Route::patch('patients/{patient}', [PatientController::class, 'update'])->name('admin.patients.update');

        Route::get('medicine-tracking', [MedicineTrackingController::class, 'index'])->name('admin.medicine-tracking');
        Route::patch('medicine-tracking/bookings/{medicineBooking}', [MedicineTrackingController::class, 'updateMedicineBooking'])
            ->name('admin.medicine-tracking.bookings.update');
        Route::patch('medicine-tracking/{appointment}', [MedicineTrackingController::class, 'update'])->name('admin.medicine-tracking.update');

        Route::get('medicine-bookings/book', [MedicineBookingController::class, 'create'])->name('admin.medicine-bookings.book');
        Route::post('medicine-bookings/book', [MedicineBookingController::class, 'store'])->name('admin.medicine-bookings.book.store');
        Route::get('medicine-bookings/all', [MedicineBookingController::class, 'all'])->name('admin.medicine-bookings.all');
        Route::get('medicine-bookings/report', [MedicineBookingController::class, 'report'])->name('admin.medicine-bookings.report');
        Route::get('medicine-bookings/{medicineBooking}/details', [MedicineBookingController::class, 'details'])->name('admin.medicine-bookings.details');
        Route::patch('medicine-bookings/{medicineBooking}', [MedicineBookingController::class, 'update'])->name('admin.medicine-bookings.update');
        Route::post('medicine-bookings/{medicineBooking}/send-to-courier', [MedicineBookingController::class, 'sendToCourier'])->name('admin.medicine-bookings.send-to-courier');
        Route::get('medicine-bookings/{medicineBooking}/receipt', [MedicineBookingController::class, 'receipt'])->name('admin.medicine-bookings.receipt');
        Route::delete('medicine-bookings/{medicineBooking}', [MedicineBookingController::class, 'destroy'])->name('admin.medicine-bookings.destroy');

        Route::get('vitals-tracking', [VitalsTrackingController::class, 'index'])->name('admin.vitals-tracking');
        Route::patch('vitals-tracking/{appointment}', [VitalsTrackingController::class, 'update'])->name('admin.vitals-tracking.update');

        Route::get('courier-parcels', [CourierParcelController::class, 'index'])->name('admin.courier-parcels');
        Route::get('courier-parcels/report', [CourierParcelController::class, 'report'])->name('admin.courier-parcels.report');
        Route::post('courier-parcels', [CourierParcelController::class, 'store'])->name('admin.courier-parcels.store');
        Route::patch('courier-parcels/{courierParcel}', [CourierParcelController::class, 'update'])->name('admin.courier-parcels.update');
        Route::delete('courier-parcels/{courierParcel}', [CourierParcelController::class, 'destroy'])->name('admin.courier-parcels.destroy');

        Route::post('certificate-types', [CertificateTypeController::class, 'store'])->name('admin.certificate-types.store');
        Route::patch('certificate-types/{certificateType}', [CertificateTypeController::class, 'update'])->name('admin.certificate-types.update');
        Route::delete('certificate-types/{certificateType}', [CertificateTypeController::class, 'destroy'])->name('admin.certificate-types.destroy');

        Route::get('medical-certificates', [MedicalCertificateController::class, 'index'])->name('admin.medical-certificates');
        Route::post('medical-certificates', [MedicalCertificateController::class, 'store'])->name('admin.medical-certificates.store');
        Route::get('medical-certificates/{medicalCertificate}/print', [MedicalCertificateController::class, 'print'])->name('admin.medical-certificates.print');
        Route::patch('medical-certificates/{medicalCertificate}', [MedicalCertificateController::class, 'update'])->name('admin.medical-certificates.update');
        Route::delete('medical-certificates/{medicalCertificate}', [MedicalCertificateController::class, 'destroy'])->name('admin.medical-certificates.destroy');

        Route::get('follow-up-reminders', [FollowUpReminderController::class, 'index'])->name('admin.follow-up-reminders');
        Route::post('follow-up-reminders/send', [FollowUpReminderController::class, 'send'])
            ->middleware('throttle:10,1')
            ->name('admin.follow-up-reminders.send');
        Route::patch('follow-up-reminders/{source}/{recordId}/block', [FollowUpReminderController::class, 'toggleBlock'])
            ->whereIn('source', ['appointment', 'medicine_booking'])
            ->whereNumber('recordId')
            ->name('admin.follow-up-reminders.toggle-block');

        Route::get('medicines/search', [MedicineController::class, 'search'])->name('admin.medicines.search');
        Route::get('medicines', [MedicineController::class, 'index'])->name('admin.medicines');
        Route::post('medicines', [MedicineController::class, 'store'])->name('admin.medicines.store');
        Route::patch('medicines/{medicine}/quantity', [MedicineController::class, 'updateQuantity'])->name('admin.medicines.quantity.update');
        Route::delete('medicines/{medicine}', [MedicineController::class, 'destroy'])->name('admin.medicines.destroy');

        Route::post('categories', [MedicineController::class, 'storeCategory'])->name('admin.categories.store');
        Route::patch('categories/{category}', [MedicineController::class, 'updateCategory'])->name('admin.categories.update');
        Route::delete('categories/{category}', [MedicineController::class, 'destroyCategory'])->name('admin.categories.destroy');

        Route::post('sizes', [MedicineController::class, 'storeSize'])->name('admin.sizes.store');
        Route::patch('sizes/{size}', [MedicineController::class, 'updateSize'])->name('admin.sizes.update');
        Route::delete('sizes/{size}', [MedicineController::class, 'destroySize'])->name('admin.sizes.destroy');
    });

    Route::middleware(['permission:manage patients|manage staff'])->group(function () {
        Route::get('booking-settings', [BookingSettingController::class, 'index'])->name('admin.booking-settings');
        Route::patch('booking-settings', [BookingSettingController::class, 'update'])->name('admin.booking-settings.update');
        Route::delete('booking-settings/closure-history/{clinicClosureHistory}', [BookingSettingController::class, 'destroyClosureHistory'])->name('admin.booking-settings.closure-history.destroy');
    });

    Route::middleware(['permission:manage staff'])->group(function () {
        Route::get('users', [UserController::class, 'index'])->name('admin.users');
        Route::post('users', [UserController::class, 'store'])->name('admin.users.store');
        Route::patch('users/{user}', [UserController::class, 'update'])->name('admin.users.update');
        Route::delete('users/{user}', [UserController::class, 'destroy'])->name('admin.users.destroy');

        Route::get('roles', [RoleController::class, 'index'])->name('admin.roles');
        Route::post('roles', [RoleController::class, 'store'])->name('admin.roles.store');
        Route::patch('roles/{role}', [RoleController::class, 'update'])->name('admin.roles.update');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('admin.roles.destroy');

        Route::post('booking-settings/delete-pin/regenerate', [BookingSettingController::class, 'regenerateDeletePin'])->name('admin.booking-settings.delete-pin.regenerate');

        Route::get('clinic-settings', [ClinicSettingController::class, 'index'])->name('admin.clinic-settings');
        Route::post('clinic-settings', [ClinicSettingController::class, 'update'])->name('admin.clinic-settings.update');
    });
});

require __DIR__.'/settings.php';
