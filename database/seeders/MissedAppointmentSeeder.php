<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\BookingSetting;
use App\Models\MissedAppointment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Seeder;

class MissedAppointmentSeeder extends Seeder
{
    /**
     * Seed realistic dummy missed & staff-deleted appointments for testing the Missed Appointments workspace.
     */
    public function run(): void
    {
        if (MissedAppointment::query()->exists()) {
            $this->command?->info('Missed appointments table already has records — skipping duplicate seeding.');

            return;
        }

        $today = BookingSetting::clinicToday();
        $staffUser = User::query()->orderBy('id')->first();

        $patients = Patient::query()
            ->with('parent:id,phone,country_calling_code')
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        if ($patients->count() < 6) {
            $needed = 6 - $patients->count();
            $created = Patient::factory()->count($needed)->create();
            $patients = $patients->concat($created)->values();
        }

        $entries = [
            // Repeat no-show patient #0 (3 missed visits → Red Badge ON + Online Booking Blocked ON)
            ['idx' => 0, 'daysAgo' => 0, 'slot' => Appointment::SLOT_MORNING, 'token' => '04', 'order' => 4, 'type' => 'Follow Up', 'status' => MissedAppointment::STATUS_ON_HOLD, 'source' => MissedAppointment::SOURCE_NIGHTLY_CLEANUP, 'staff' => false, 'purpose' => 'Chronic migraine follow-up'],
            ['idx' => 0, 'daysAgo' => 3, 'slot' => Appointment::SLOT_EVENING, 'token' => '12', 'order' => 12, 'type' => 'Follow Up', 'status' => MissedAppointment::STATUS_PENDING, 'source' => MissedAppointment::SOURCE_NIGHTLY_CLEANUP, 'staff' => false, 'purpose' => 'Routine medicine review'],
            ['idx' => 0, 'daysAgo' => 9, 'slot' => Appointment::SLOT_MORNING, 'token' => '07', 'order' => 7, 'type' => 'Follow Up', 'status' => MissedAppointment::STATUS_ON_HOLD, 'source' => MissedAppointment::SOURCE_NIGHTLY_CLEANUP, 'staff' => false, 'purpose' => 'Acidity & sleep disturbance'],

            // Repeat no-show patient #1 (2 missed visits → Red Badge ON, Online Booking still allowed)
            ['idx' => 1, 'daysAgo' => 0, 'slot' => Appointment::SLOT_EVENING, 'token' => '09', 'order' => 9, 'type' => 'Follow Up', 'status' => MissedAppointment::STATUS_PENDING, 'source' => MissedAppointment::SOURCE_NIGHTLY_CLEANUP, 'staff' => false, 'purpose' => 'Skin allergy flare-up'],
            ['idx' => 1, 'daysAgo' => 5, 'slot' => Appointment::SLOT_MORNING, 'token' => '15', 'order' => 15, 'type' => 'Follow Up', 'status' => MissedAppointment::STATUS_ON_HOLD, 'source' => MissedAppointment::SOURCE_NIGHTLY_CLEANUP, 'staff' => false, 'purpose' => 'Repeat consultation'],

            // Staff-deleted entries
            ['idx' => 2, 'daysAgo' => 0, 'slot' => Appointment::SLOT_MORNING, 'token' => '11', 'order' => 11, 'type' => 'New', 'status' => MissedAppointment::STATUS_PENDING, 'source' => MissedAppointment::SOURCE_STAFF_DELETED, 'staff' => true, 'purpose' => 'Patient called to cancel — traveling out of town'],
            ['idx' => 3, 'daysAgo' => 1, 'slot' => Appointment::SLOT_EVENING, 'token' => '06', 'order' => 6, 'type' => 'Follow Up', 'status' => MissedAppointment::STATUS_PENDING, 'source' => MissedAppointment::SOURCE_STAFF_DELETED, 'staff' => true, 'purpose' => 'Duplicate token booked by mistake'],

            // Yesterday & earlier nightly cleanups
            ['idx' => 4, 'daysAgo' => 1, 'slot' => Appointment::SLOT_MORNING, 'token' => '03', 'order' => 3, 'type' => 'Follow Up', 'status' => MissedAppointment::STATUS_ON_HOLD, 'source' => MissedAppointment::SOURCE_NIGHTLY_CLEANUP, 'staff' => false, 'purpose' => 'Knee joint pain'],
            ['idx' => 5, 'daysAgo' => 1, 'slot' => Appointment::SLOT_EVENING, 'token' => '14', 'order' => 14, 'type' => 'New', 'status' => MissedAppointment::STATUS_PENDING, 'source' => MissedAppointment::SOURCE_NIGHTLY_CLEANUP, 'staff' => false, 'purpose' => 'Hair fall consultation'],
            ['idx' => 2, 'daysAgo' => 2, 'slot' => Appointment::SLOT_MORNING, 'token' => '08', 'order' => 8, 'type' => 'Follow Up', 'status' => MissedAppointment::STATUS_PENDING, 'source' => MissedAppointment::SOURCE_NIGHTLY_CLEANUP, 'staff' => false, 'purpose' => 'Cold & cough'],
            ['idx' => 3, 'daysAgo' => 4, 'slot' => Appointment::SLOT_EVENING, 'token' => '10', 'order' => 10, 'type' => 'Follow Up', 'status' => MissedAppointment::STATUS_ON_HOLD, 'source' => MissedAppointment::SOURCE_NIGHTLY_CLEANUP, 'staff' => false, 'purpose' => 'Thyroid follow-up'],
            ['idx' => 4, 'daysAgo' => 6, 'slot' => Appointment::SLOT_MORNING, 'token' => '02', 'order' => 2, 'type' => 'Follow Up', 'status' => MissedAppointment::STATUS_PENDING, 'source' => MissedAppointment::SOURCE_STAFF_DELETED, 'staff' => true, 'purpose' => 'Requested reschedule to next week'],
        ];

        foreach ($entries as $item) {
            /** @var Patient $patient */
            $patient = $patients[$item['idx'] % $patients->count()];
            $date = $today->subDays($item['daysAgo']);
            $archivedAt = $item['staff']
                ? $date->setTime(13, 15)
                : $date->setTime(23, 55);

            MissedAppointment::query()->create([
                'patient_id' => $patient->id,
                'patient_name' => $patient->name,
                'patient_phone' => $patient->effectivePhone(),
                'original_appointment_id' => null,
                'appointment_date' => $date->toDateString(),
                'slot' => $item['slot'],
                'appointment_number' => ltrim($item['token'], '0') ?: $item['token'],
                'appointment_order' => $item['order'],
                'appointment_type' => $item['type'],
                'last_status' => $item['status'],
                'source' => $item['source'],
                'deleted_by_user_id' => $item['staff'] ? $staffUser?->id : null,
                'purpose_of_appointment' => $item['purpose'],
                'booked_at' => $date->setTime(9, 10),
                'archived_at' => $archivedAt,
            ]);
        }

        // Enable Red Badge + Online Booking Block on sample repeat patient #0 and Red Badge on #1
        /** @var Patient $repeatBlocked */
        $repeatBlocked = $patients[0];
        $repeatBlocked->update([
            'no_show_flagged' => true,
            'no_show_flagged_at' => now()->subDays(2),
            'booking_blocked' => true,
            'booking_blocked_at' => now()->subDay(),
            'booking_blocked_reason' => 'Missed 3 scheduled appointments without prior notice. Please call the clinic reception to book.',
        ]);

        /** @var Patient $repeatFlagged */
        $repeatFlagged = $patients[1];
        $repeatFlagged->update([
            'no_show_flagged' => true,
            'no_show_flagged_at' => now()->subDay(),
        ]);

        $this->command?->info('Seeded '.count($entries).' dummy missed/deleted appointments (1 blocked + 2 red-flagged patients).');
    }
}
