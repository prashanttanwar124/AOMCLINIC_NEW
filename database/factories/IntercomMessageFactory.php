<?php

namespace Database\Factories;

use App\Models\IntercomMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IntercomMessage>
 */
class IntercomMessageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sender_id' => User::factory(),
            'sender_name' => fake()->name(),
            'sender_role' => 'staff',
            'target_role' => IntercomMessage::TARGET_ALL,
            'kind' => IntercomMessage::KIND_CUSTOM,
            'body' => fake()->sentence(4),
            'acknowledged_at' => null,
            'acknowledged_by_id' => null,
            'acknowledged_by_name' => null,
            'acknowledged_by_role' => null,
        ];
    }

    /**
     * Set a specific target role for the intercom message.
     */
    public function targetedTo(string $role): static
    {
        return $this->state(fn (array $attributes): array => [
            'target_role' => $role,
        ]);
    }

    /**
     * Mark the intercom message as acknowledged.
     */
    public function acknowledged(?User $by = null): static
    {
        return $this->state(function (array $attributes) use ($by): array {
            $acknowledger = $by ?? User::factory()->create();

            return [
                'acknowledged_at' => now(),
                'acknowledged_by_id' => $acknowledger->id,
                'acknowledged_by_name' => $acknowledger->name,
                'acknowledged_by_role' => IntercomMessage::resolvePrimaryRoleForUser($acknowledger),
            ];
        });
    }
}
