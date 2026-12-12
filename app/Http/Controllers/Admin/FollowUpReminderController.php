<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SendFollowUpRemindersRequest;
use App\Http\Requests\Admin\ToggleFollowUpReminderBlockRequest;
use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\MedicineBooking;
use App\Services\FollowUpReminderService;
use App\Services\SmsGatewayService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class FollowUpReminderController extends Controller
{
    /**
     * Display the follow-up reminders management page.
     */
    public function index(
        Request $request,
        FollowUpReminderService $reminderService,
        SmsGatewayService $smsGateway,
    ): Response {
        $defaultDate = BookingSetting::clinicToday()->addDay();
        $fromDate = $this->parseDate($request->query('from_date'), $defaultDate);
        $toDate = $this->parseDate($request->query('to_date'), $fromDate);

        if ($toDate->lt($fromDate)) {
            $toDate = $fromDate->copy();
        }

        $appointments = $reminderService->getAppointmentsInRange($fromDate, $toDate);
        $medicineBookings = $reminderService->getMedicineBookingsInRange($fromDate, $toDate);

        $appointmentRows = $appointments->map(function (Appointment $appointment) use ($reminderService, $smsGateway): array {
            $mobile = $reminderService->resolvePatientMobile($appointment->patient);
            $patientName = $appointment->patient?->name ?? 'Unknown patient';

            return [
                'row_key' => "appointment-{$appointment->id}",
                'id' => $appointment->id,
                'source' => 'appointment',
                'source_label' => 'Appointment',
                'patient_id' => $appointment->patient_id,
                'patient_name' => $patientName,
                'phone' => $appointment->patient?->effectivePhone(),
                'sms_mobile' => $mobile,
                'appointment_date' => $appointment->appointment_date?->format('d M Y'),
                'follow_up_day' => $appointment->follow_up_day?->toDateString(),
                'follow_up_day_formatted' => $appointment->follow_up_day?->format('d M Y'),
                'follow_up_message_sent' => (bool) $appointment->follow_up_message_sent,
                'follow_up_reminder_blocked' => (bool) $appointment->follow_up_reminder_blocked,
                'sms_preview' => $appointment->follow_up_day !== null
                    ? $smsGateway->buildFollowUpMessage($patientName, $appointment->follow_up_day)
                    : null,
            ];
        });

        $medicineBookingRows = $medicineBookings->map(function (MedicineBooking $booking) use ($reminderService, $smsGateway): array {
            $mobile = $reminderService->resolvePatientMobile($booking->patient);
            $patientName = $booking->patient?->name ?? 'Unknown patient';
            $orderDate = $booking->fulfilled_at?->timezone(BookingSetting::CLINIC_TIMEZONE)
                ?? $booking->created_at?->timezone(BookingSetting::CLINIC_TIMEZONE);

            return [
                'row_key' => "medicine_booking-{$booking->id}",
                'id' => $booking->id,
                'source' => 'medicine_booking',
                'source_label' => 'Medicine Booking',
                'patient_id' => $booking->patient_id,
                'patient_name' => $patientName,
                'phone' => $booking->patient?->effectivePhone(),
                'sms_mobile' => $mobile,
                'appointment_date' => $orderDate?->format('d M Y'),
                'follow_up_day' => $booking->follow_up_date?->toDateString(),
                'follow_up_day_formatted' => $booking->follow_up_date?->format('d M Y'),
                'follow_up_message_sent' => (bool) $booking->follow_up_message_sent,
                'follow_up_reminder_blocked' => (bool) $booking->follow_up_reminder_blocked,
                'sms_preview' => $booking->follow_up_date !== null
                    ? $smsGateway->buildFollowUpMessage($patientName, $booking->follow_up_date)
                    : null,
            ];
        });

        $rows = $appointmentRows
            ->concat($medicineBookingRows)
            ->sortBy([
                ['follow_up_day', 'asc'],
                ['patient_name', 'asc'],
                ['id', 'asc'],
            ])
            ->values();

        $unsentRows = $rows->where('follow_up_message_sent', false);
        $blockedRows = $unsentRows->where('follow_up_reminder_blocked', true);
        $pendingRows = $unsentRows->where('follow_up_reminder_blocked', false);
        $sendableRows = $pendingRows->filter(fn (array $row): bool => $row['sms_mobile'] !== null);
        $uniqueSendableRecipients = $sendableRows
            ->map(fn (array $row): string => "{$row['patient_id']}|{$row['follow_up_day']}")
            ->unique()
            ->count();

        return Inertia::render('admin/FollowUpReminders', [
            'filters' => [
                'from_date' => $fromDate->toDateString(),
                'to_date' => $toDate->toDateString(),
            ],
            'appointments' => $rows->all(),
            'summary' => [
                'total' => $rows->count(),
                'pending' => $sendableRows->count(),
                'pending_recipients' => $uniqueSendableRecipients,
                'sent' => $rows->where('follow_up_message_sent', true)->count(),
                'blocked' => $blockedRows->count(),
                'missing_phone' => $pendingRows->filter(fn (array $row): bool => $row['sms_mobile'] === null)->count(),
            ],
            'smsGatewayConfigured' => $smsGateway->isConfigured(),
            'scheduleTime' => '10:00 AM',
            'smsBalance' => Inertia::defer(fn (): array => $smsGateway->fetchBalance()),
        ]);
    }

    /**
     * Send follow-up SMS reminders for unsent appointments within the requested date range.
     */
    public function send(
        SendFollowUpRemindersRequest $request,
        FollowUpReminderService $reminderService,
    ): RedirectResponse {
        $validated = $request->validated();
        $fromDate = CarbonImmutable::parse($validated['from_date']);
        $toDate = CarbonImmutable::parse($validated['to_date']);

        $result = $reminderService->sendForDateRange($fromDate, $toDate);

        $redirect = redirect()->route('admin.follow-up-reminders', [
            'from_date' => $fromDate->toDateString(),
            'to_date' => $toDate->toDateString(),
        ]);

        if (! $result['configured']) {
            return $redirect->with('toast', [
                'type' => 'error',
                'message' => 'SMS Gateway credentials are not configured.',
            ]);
        }

        if ($result['total_recipients'] === 0) {
            return $redirect->with('toast', [
                'type' => 'info',
                'message' => 'No pending follow-up reminders found in the selected date range.',
            ]);
        }

        if ($result['sent'] === 0 && $result['failed'] > 0) {
            return $redirect->with('toast', [
                'type' => 'error',
                'message' => $result['errors'][0] ?? "Failed to send {$result['failed']} follow-up reminder(s).",
            ]);
        }

        if ($result['sent'] === 0 && $result['skipped_missing_phone'] > 0) {
            return $redirect->with('toast', [
                'type' => 'warn',
                'message' => "Skipped {$result['skipped_missing_phone']} patient(s) without a valid mobile number.",
            ]);
        }

        $parts = ["Sent {$result['sent']} follow-up reminder SMS."];
        if ($result['skipped_missing_phone'] > 0) {
            $parts[] = "{$result['skipped_missing_phone']} skipped (missing phone).";
        }
        if ($result['failed'] > 0) {
            $parts[] = "{$result['failed']} failed.";
        }

        return $redirect->with('toast', [
            'type' => $result['failed'] > 0 ? 'warn' : 'success',
            'message' => implode(' ', $parts),
        ]);
    }

    /**
     * Block or unblock follow-up SMS reminders for a specific appointment or medicine booking.
     */
    public function toggleBlock(
        ToggleFollowUpReminderBlockRequest $request,
        string $source,
        int $recordId,
    ): RedirectResponse {
        $blocked = $request->boolean('blocked');

        if ($source === 'appointment') {
            $record = Appointment::query()->with('patient:id,name')->findOrFail($recordId);
        } else {
            $record = MedicineBooking::query()->with('patient:id,name')->findOrFail($recordId);
        }

        $patientName = $record->patient?->name ?? 'patient';

        if ($record->follow_up_message_sent) {
            return back()->with('toast', [
                'type' => 'warn',
                'message' => "Follow-up SMS for {$patientName} was already sent and cannot be blocked.",
            ]);
        }

        $record->update([
            'follow_up_reminder_blocked' => $blocked,
        ]);

        return back()->with('toast', [
            'type' => 'info',
            'message' => $blocked
                ? "Follow-up SMS blocked for {$patientName}."
                : "Follow-up SMS unblocked for {$patientName}.",
        ]);
    }

    /**
     * Safely parse a query string date or fall back to the provided default.
     */
    private function parseDate(mixed $value, CarbonInterface $fallback): CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return CarbonImmutable::instance($fallback)->startOfDay();
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', trim($value))->startOfDay();
        } catch (Throwable) {
            return CarbonImmutable::instance($fallback)->startOfDay();
        }
    }
}
