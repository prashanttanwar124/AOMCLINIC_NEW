<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\MedicineBooking;
use App\Models\Patient;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class FollowUpReminderService
{
    public function __construct(
        private readonly SmsGatewayService $smsGateway,
    ) {}

    /**
     * Retrieve appointments with a follow-up date inside the given inclusive range.
     *
     * @return Collection<int, Appointment>
     */
    public function getAppointmentsInRange(CarbonInterface $fromDate, CarbonInterface $toDate): Collection
    {
        return Appointment::query()
            ->with([
                'patient:id,parent_id,name,phone,country_calling_code',
                'patient.parent:id,phone,country_calling_code',
            ])
            ->whereNotNull('follow_up_day')
            ->whereDate('follow_up_day', '>=', $fromDate->toDateString())
            ->whereDate('follow_up_day', '<=', $toDate->toDateString())
            ->orderBy('follow_up_day')
            ->orderBy('id')
            ->get([
                'id',
                'patient_id',
                'appointment_date',
                'appointment_number',
                'slot',
                'follow_up_day',
                'follow_up_message_sent',
                'follow_up_reminder_blocked',
            ]);
    }

    /**
     * Retrieve non-cancelled medicine bookings with a follow-up date inside the given inclusive range.
     *
     * @return Collection<int, MedicineBooking>
     */
    public function getMedicineBookingsInRange(CarbonInterface $fromDate, CarbonInterface $toDate): Collection
    {
        return MedicineBooking::query()
            ->with([
                'patient:id,parent_id,name,phone,country_calling_code',
                'patient.parent:id,phone,country_calling_code',
            ])
            ->where('status', '!=', MedicineBooking::STATUS_CANCELLED)
            ->whereNotNull('follow_up_date')
            ->whereDate('follow_up_date', '>=', $fromDate->toDateString())
            ->whereDate('follow_up_date', '<=', $toDate->toDateString())
            ->orderBy('follow_up_date')
            ->orderBy('id')
            ->get([
                'id',
                'patient_id',
                'fulfillment_type',
                'status',
                'follow_up_date',
                'follow_up_message_sent',
                'follow_up_reminder_blocked',
                'fulfilled_at',
                'created_at',
            ]);
    }

    /**
     * Resolve a normalized SMS-ready mobile number for a patient (falling back to parent).
     */
    public function resolvePatientMobile(?Patient $patient): ?string
    {
        if ($patient === null) {
            return null;
        }

        $rawPhone = filled($patient->phone)
            ? $patient->phone
            : $patient->parent?->phone;

        return $this->smsGateway->normalizeMobile($rawPhone);
    }

    /**
     * Send follow-up SMS reminders for all unsent appointments and medicine bookings within the given date range.
     *
     * @return array{
     *     configured: bool,
     *     total_recipients: int,
     *     sent: int,
     *     updated_appointments: int,
     *     updated_medicine_bookings: int,
     *     skipped_missing_phone: int,
     *     failed: int,
     *     errors: array<int, string>
     * }
     */
    public function sendForDateRange(CarbonInterface $fromDate, CarbonInterface $toDate, bool $dryRun = false): array
    {
        if (! $dryRun && ! $this->smsGateway->isConfigured()) {
            return [
                'configured' => false,
                'total_recipients' => 0,
                'sent' => 0,
                'updated_appointments' => 0,
                'updated_medicine_bookings' => 0,
                'skipped_missing_phone' => 0,
                'failed' => 0,
                'errors' => ['SMS Gateway credentials are not configured.'],
            ];
        }

        if ($dryRun) {
            return $this->executeSendForDateRange($fromDate, $toDate, true);
        }

        $lock = Cache::lock('follow-up-reminders:send', 300);

        if (! $lock->get()) {
            return [
                'configured' => true,
                'total_recipients' => 1,
                'sent' => 0,
                'updated_appointments' => 0,
                'updated_medicine_bookings' => 0,
                'skipped_missing_phone' => 0,
                'failed' => 1,
                'errors' => ['Follow-up reminders are already being sent. Please wait for the current run to finish.'],
            ];
        }

        try {
            return $this->executeSendForDateRange($fromDate, $toDate, false);
        } finally {
            $lock->release();
        }
    }

    /**
     * Execute the follow-up reminder batch send (or dry-run preview) for the given date range.
     *
     * @return array{
     *     configured: bool,
     *     total_recipients: int,
     *     sent: int,
     *     updated_appointments: int,
     *     updated_medicine_bookings: int,
     *     skipped_missing_phone: int,
     *     failed: int,
     *     errors: array<int, string>
     * }
     */
    private function executeSendForDateRange(CarbonInterface $fromDate, CarbonInterface $toDate, bool $dryRun): array
    {
        $unsentAppointments = $this->getAppointmentsInRange($fromDate, $toDate)
            ->filter(fn (Appointment $appointment): bool => ! $appointment->follow_up_message_sent && ! $appointment->follow_up_reminder_blocked);

        $unsentMedicineBookings = $this->getMedicineBookingsInRange($fromDate, $toDate)
            ->filter(fn (MedicineBooking $booking): bool => ! $booking->follow_up_message_sent && ! $booking->follow_up_reminder_blocked);

        /**
         * Group appointments and medicine bookings together by patient + follow-up date
         * so each patient receives at most one SMS per follow-up date.
         *
         * @var array<string, array{
         *     patient: Patient|null,
         *     follow_up_date: CarbonInterface|null,
         *     appointment_ids: array<int, int>,
         *     medicine_booking_ids: array<int, int>
         * }> $grouped
         */
        $grouped = [];

        foreach ($unsentAppointments as $appointment) {
            $dateKey = $appointment->follow_up_day?->toDateString() ?? '';
            $key = "{$appointment->patient_id}|{$dateKey}";

            $grouped[$key] ??= [
                'patient' => $appointment->patient,
                'follow_up_date' => $appointment->follow_up_day,
                'appointment_ids' => [],
                'medicine_booking_ids' => [],
            ];

            $grouped[$key]['appointment_ids'][] = $appointment->id;
        }

        foreach ($unsentMedicineBookings as $booking) {
            $dateKey = $booking->follow_up_date?->toDateString() ?? '';
            $key = "{$booking->patient_id}|{$dateKey}";

            $grouped[$key] ??= [
                'patient' => $booking->patient,
                'follow_up_date' => $booking->follow_up_date,
                'appointment_ids' => [],
                'medicine_booking_ids' => [],
            ];

            $grouped[$key]['medicine_booking_ids'][] = $booking->id;
        }

        $sent = 0;
        $updatedAppointments = 0;
        $updatedMedicineBookings = 0;
        $skippedMissingPhone = 0;
        $failed = 0;
        $errors = [];

        foreach ($grouped as $group) {
            $patient = $group['patient'];
            $followUpDate = $group['follow_up_date'];
            $appointmentIds = $group['appointment_ids'];
            $medicineBookingIds = $group['medicine_booking_ids'];

            if ($patient === null || $followUpDate === null) {
                $skippedMissingPhone++;

                continue;
            }

            $mobile = $this->resolvePatientMobile($patient);

            if ($mobile === null) {
                $skippedMissingPhone++;

                continue;
            }

            if ($dryRun) {
                $sent++;
                $updatedAppointments += count($appointmentIds);
                $updatedMedicineBookings += count($medicineBookingIds);

                continue;
            }

            $result = $this->smsGateway->sendFollowUpReminder(
                mobile: $mobile,
                patientName: $patient->name,
                followUpDate: $followUpDate,
            );

            if ($result['success']) {
                if ($appointmentIds !== []) {
                    Appointment::query()
                        ->whereIn('id', $appointmentIds)
                        ->update(['follow_up_message_sent' => true]);
                }

                if ($medicineBookingIds !== []) {
                    MedicineBooking::query()
                        ->whereIn('id', $medicineBookingIds)
                        ->update(['follow_up_message_sent' => true]);
                }

                $sent++;
                $updatedAppointments += count($appointmentIds);
                $updatedMedicineBookings += count($medicineBookingIds);

                Log::info('Follow-up reminder SMS sent.', [
                    'patient_id' => $patient->id,
                    'patient_name' => $patient->name,
                    'follow_up_day' => $followUpDate->toDateString(),
                    'appointment_ids' => $appointmentIds,
                    'medicine_booking_ids' => $medicineBookingIds,
                    'transaction_id' => $result['transaction_id'],
                ]);
            } else {
                $failed++;

                if (count($errors) < 10) {
                    $errors[] = "{$patient->name}: ".($result['error'] ?? 'Unknown SMS error.');
                }

                Log::warning('Follow-up reminder SMS failed.', [
                    'patient_id' => $patient->id,
                    'patient_name' => $patient->name,
                    'follow_up_day' => $followUpDate->toDateString(),
                    'appointment_ids' => $appointmentIds,
                    'medicine_booking_ids' => $medicineBookingIds,
                    'error' => $result['error'],
                ]);
            }
        }

        return [
            'configured' => $this->smsGateway->isConfigured(),
            'total_recipients' => count($grouped),
            'sent' => $sent,
            'updated_appointments' => $updatedAppointments,
            'updated_medicine_bookings' => $updatedMedicineBookings,
            'skipped_missing_phone' => $skippedMissingPhone,
            'failed' => $failed,
            'errors' => $errors,
        ];
    }
}
