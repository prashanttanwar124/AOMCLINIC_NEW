<?php

namespace Database\Factories;

use App\Models\StaffTodo;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StaffTodo>
 */
class StaffTodoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->sentence(5),
            'notes' => null,
            'priority' => StaffTodo::PRIORITY_NORMAL,
            'is_shared' => false,
            'is_completed' => false,
            'completed_at' => null,
            'completed_by_user_id' => null,
            'due_date' => null,
        ];
    }

    /**
     * Mark the task as shared with the clinic team.
     */
    public function shared(): static
    {
        return $this->state(fn (): array => [
            'is_shared' => true,
        ]);
    }

    /**
     * Mark the task as urgent / high priority.
     */
    public function urgent(): static
    {
        return $this->state(fn (): array => [
            'priority' => StaffTodo::PRIORITY_HIGH,
        ]);
    }

    /**
     * Mark the task as completed.
     */
    public function completed(?User $by = null): static
    {
        return $this->state(fn (): array => [
            'is_completed' => true,
            'completed_at' => now(),
            'completed_by_user_id' => $by?->id,
        ]);
    }
}
