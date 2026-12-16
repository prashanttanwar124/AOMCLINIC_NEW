<?php

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\MissedAppointment;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MissedAppointment>
 */
class MissedAppointmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $patient = Patient::factory();

        return [
            'patient_id' => $patient,
            'patient_name' => fake()->name(),
            'patient_phone' => '+91 '.fake()->numerify('9#########'),
            'original_appointment_id' => fake()->numberBetween(1, 50000),
            'appointment_date' => now()->toDateString(),
            'slot' => fake()->randomElement([Appointment::SLOT_MORNING, Appointment::SLOT_EVENING]),
            'appointment_number' => (string) fake()->numberBetween(1, 40),
            'appointment_order' => fake()->numberBetween(1, 40),
            'appointment_type' => fake()->randomElement(['New', 'Follow Up']),
            'last_status' => fake()->randomElement([MissedAppointment::STATUS_PENDING, MissedAppointment::STATUS_ON_HOLD]),
            'source' => MissedAppointment::SOURCE_NIGHTLY_CLEANUP,
            'deleted_by_user_id' => null,
            'purpose_of_appointment' => fake()->optional()->sentence(5),
            'booked_at' => now()->subHours(5),
            'archived_at' => now(),
        ];
    }
}
