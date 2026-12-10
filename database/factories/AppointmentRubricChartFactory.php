<?php

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\AppointmentRubricChart;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AppointmentRubricChart>
 */
class AppointmentRubricChartFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'appointment_id' => Appointment::factory(),
            'uploaded_by' => User::factory(),
            'file_path' => 'rubric-charts/1/'.fake()->uuid().'.png',
            'original_name' => 'rubric-chart-'.fake()->numberBetween(1, 99).'.png',
            'mime_type' => 'image/png',
            'file_size' => fake()->numberBetween(20000, 950000),
            'caption' => fake()->optional()->sentence(4),
        ];
    }
}
