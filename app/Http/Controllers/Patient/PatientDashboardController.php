<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\CourierParcel;
use App\Models\MedicalCertificate;
use App\Models\MedicineBooking;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PatientDashboardController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request): Response
    {
        $patient = $request->user('patient');
        $patient->loadMissing('parent');

        if ($patient->parent_id !== null) {
            $visiblePatientIds = [$patient->id];
        } else {
            $visiblePatientIds = $patient->newQuery()
                ->where('id', $patient->id)
                ->orWhere('parent_id', $patient->id)
                ->pluck('id')
                ->all();
        }

        $settings = BookingSetting::current();

        $upcomingAppointments = Appointment::query()
            ->with('patient')
            ->whereIn('patient_id', $visiblePatientIds)
            ->whereDate('appointment_date', '>=', BookingSetting::clinicToday()->toDateString())
            ->whereNotIn('status', ['complete', 'Complete'])
            ->orderBy('appointment_date')
            ->orderBy('appointment_order')
            ->limit(6)
            ->get()
            ->map(function (Appointment $appointment) use ($patient, $settings): array {
                $canCancel = $appointment->appointment_date !== null
                    && Str::lower((string) $appointment->status) !== 'complete'
                    && ! $settings->hasSessionStarted($appointment->appointment_date, (string) $appointment->slot);

                return [
                    'id' => $appointment->id,
                    'date' => $appointment->appointment_date?->format('D, d M Y'),
                    'number' => $appointment->appointment_number,
                    'patientName' => $appointment->patient?->name ?? $patient->name,
                    'reason' => $appointment->purpose_of_appointment,
                    'session' => Appointment::sessionLabelForSlot($appointment->slot),
                    'sessionStartLabel' => $appointment->appointment_date
                        ? $settings->sessionStartAt($appointment->appointment_date, (string) $appointment->slot)->format('g:i A')
                        : null,
                    'status' => $appointment->status,
                    'type' => $appointment->appointment_type,
                    'canCancel' => $canCancel,
                ];
            });

        $pastAppointments = Appointment::query()
            ->with('patient')
            ->whereIn('patient_id', $visiblePatientIds)
            ->whereIn('status', ['complete', 'Complete'])
            ->orderByDesc('appointment_date')
            ->orderByDesc('appointment_order')
            ->limit(5)
            ->get()
            ->map(fn (Appointment $appointment): array => [
                'date' => $appointment->appointment_date?->format('d M Y'),
                'patientName' => $appointment->patient?->name ?? $patient->name,
                'type' => $appointment->appointment_type,
                'diagnosis' => $appointment->diagnosis,
                'treatment' => $appointment->treatment,
                'medicines' => $appointment->medicines,
            ]);

        $latestPrescriptionAppointment = Appointment::query()
            ->whereBelongsTo($patient)
            ->whereNotNull('treatment')
            ->where('treatment', '!=', '')
            ->orderByDesc('appointment_date')
            ->orderByDesc('appointment_order')
            ->first();

        $latestPrescription = $latestPrescriptionAppointment ? [
            'date' => $latestPrescriptionAppointment->appointment_date?->format('d M Y'),
            'treatment' => $latestPrescriptionAppointment->treatment,
            'days' => $latestPrescriptionAppointment->days_prescription,
            'medicines' => $latestPrescriptionAppointment->medicines,
        ] : null;

        // Fetch first 3 active staff/doctor users for the Care Circle
        $clinicStaff = User::query()
            ->with('roles')
            ->take(3)
            ->get()
            ->map(fn (User $user): array => [
                'name' => $user->name,
                'role' => $user->roles->first()?->name ?? 'Care Specialist',
            ]);

        // Retrieve pending billing items (unsettled completed consultation, unpaid parcel, or unpaid certificate)
        $unsettledAppointment = Appointment::query()
            ->whereBelongsTo($patient)
            ->whereIn('status', ['complete', 'Complete'])
            ->where('medicine_status', false)
            ->whereNotNull('amount')
            ->orderByDesc('appointment_date')
            ->orderByDesc('appointment_order')
            ->get()
            ->first(fn (Appointment $apt): bool => (float) $apt->amount > 0);

        $unpaidParcel = CourierParcel::query()
            ->whereBelongsTo($patient)
            ->where('payment_status', 'unpaid')
            ->where('amount', '>', 0)
            ->orderByDesc('parcel_date')
            ->first();

        $unpaidCertificate = MedicalCertificate::query()
            ->whereBelongsTo($patient)
            ->where('status', 'active')
            ->where('payment_status', 'unpaid')
            ->where('charge_amount', '>', 0)
            ->orderByDesc('issue_date')
            ->first();

        if ($unsettledAppointment !== null) {
            $billingInfo = [
                'hasDue' => true,
                'amount' => $unsettledAppointment->amount,
                'paymentType' => $unsettledAppointment->payment_type ?: 'Pending',
                'date' => $unsettledAppointment->appointment_date?->format('d M Y'),
            ];
        } elseif ($unpaidParcel !== null) {
            $billingInfo = [
                'hasDue' => true,
                'amount' => (string) $unpaidParcel->amount,
                'paymentType' => 'Courier Parcel (Unpaid)',
                'date' => $unpaidParcel->parcel_date?->format('d M Y'),
            ];
        } elseif ($unpaidCertificate !== null) {
            $billingInfo = [
                'hasDue' => true,
                'amount' => (string) $unpaidCertificate->charge_amount,
                'paymentType' => 'Medical Certificate (Unpaid)',
                'date' => $unpaidCertificate->issue_date?->format('d M Y'),
            ];
        } else {
            $latestSettled = Appointment::query()
                ->whereBelongsTo($patient)
                ->whereIn('status', ['complete', 'Complete'])
                ->orderByDesc('appointment_date')
                ->orderByDesc('appointment_order')
                ->first();

            $billingInfo = [
                'hasDue' => false,
                'amount' => $latestSettled?->amount,
                'paymentType' => $latestSettled ? $latestSettled->payment_type : 'Cash',
                'date' => $latestSettled?->appointment_date?->format('d M Y'),
            ];
        }

        $activeMedicineBookingsCount = MedicineBooking::query()
            ->whereIn('patient_id', $visiblePatientIds)
            ->whereIn('status', MedicineBooking::ACTIVE_STATUSES)
            ->count();

        return Inertia::render('patient/Dashboard', [
            'bookingEnabled' => (bool) $settings->booking_enabled,
            'activeMedicineBookingsCount' => $activeMedicineBookingsCount,
            'patientProfile' => [
                'maritalStatus' => $patient->marital_status ? str($patient->marital_status)->headline()->toString() : null,
                'gender' => $patient->gender ? str($patient->gender)->headline()->toString() : null,
                'age' => $patient->date_of_birth?->age,
                'city' => $patient->effectiveCity(),
            ],
            'appointments' => $upcomingAppointments,
            'pastAppointments' => $pastAppointments,
            'latestPrescription' => $latestPrescription,
            'clinicStaff' => $clinicStaff,
            'billingInfo' => $billingInfo,
        ]);
    }
}
