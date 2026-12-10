<?php

namespace Database\Factories;

use App\Models\ClinicClosureHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClinicClosureHistory>
 */
class ClinicClosureHistoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'closure_date' => fake()->dateTimeBetween('-3 months', '+1 month')->format('Y-m-d'),
            'slots' => ['Morning', 'Evening'],
            'closure_type' => ClinicClosureHistory::TYPE_SCHEDULED_DATE,
            'status' => ClinicClosureHistory::STATUS_ACTIVE,
            'reason' => fake()->optional()->sentence(3),
            'created_by' => User::factory(),
            'updated_by' => null,
            'cancelled_at' => null,
        ];
    }
}
