<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Patient;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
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
     * Send follow-up SMS reminders for all unsent appointments within the given date range.
     *
     * @return array{
     *     configured: bool,
     *     total_recipients: int,
     *     sent: int,
     *     updated_appointments: int,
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
                'skipped_missing_phone' => 0,
                'failed' => 0,
                'errors' => ['SMS Gateway credentials are not configured.'],
            ];
        }

        $unsentAppointments = $this->getAppointmentsInRange($fromDate, $toDate)
            ->filter(fn (Appointment $appointment): bool => ! $appointment->follow_up_message_sent);

        $grouped = $unsentAppointments->groupBy(
            fn (Appointment $appointment): string => "{$appointment->patient_id}|{$appointment->follow_up_day?->toDateString()}"
        );

        $sent = 0;
        $updatedAppointments = 0;
        $skippedMissingPhone = 0;
        $failed = 0;
        $errors = [];

        foreach ($grouped as $group) {
            /** @var Appointment $firstAppointment */
            $firstAppointment = $group->first();
            $patient = $firstAppointment->patient;
            $followUpDate = $firstAppointment->follow_up_day;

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
                $updatedAppointments += $group->count();

                continue;
            }

            $result = $this->smsGateway->sendFollowUpReminder(
                mobile: $mobile,
                patientName: $patient->name,
                followUpDate: $followUpDate,
            );

            if ($result['success']) {
                $appointmentIds = $group->pluck('id')->all();

                Appointment::query()
                    ->whereIn('id', $appointmentIds)
                    ->update(['follow_up_message_sent' => true]);

                $sent++;
                $updatedAppointments += count($appointmentIds);

                Log::info('Follow-up reminder SMS sent.', [
                    'patient_id' => $patient->id,
                    'patient_name' => $patient->name,
                    'follow_up_day' => $followUpDate->toDateString(),
                    'appointment_ids' => $appointmentIds,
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
                    'error' => $result['error'],
                ]);
            }
        }

        return [
            'configured' => $this->smsGateway->isConfigured(),
            'total_recipients' => $grouped->count(),
            'sent' => $sent,
            'updated_appointments' => $updatedAppointments,
            'skipped_missing_phone' => $skippedMissingPhone,
            'failed' => $failed,
            'errors' => $errors,
        ];
    }
}
