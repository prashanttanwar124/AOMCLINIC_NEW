<?php

namespace Database\Factories;

use App\Models\MedicineBooking;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MedicineBooking>
 */
class MedicineBookingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patient_id' => Patient::factory(),
            'fulfillment_type' => MedicineBooking::FULFILLMENT_PICKUP,
            'improvement_percentage' => 60,
            'status' => MedicineBooking::STATUS_PENDING,
            'delivery_address' => null,
            'requested_days' => 15,
            'complaints' => 'Fever, Cough, Cold & Throat Pain',
            'chief_complaint' => null,
            'medicines' => [],
            'days_prescription' => null,
            'follow_up_date' => null,
            'follow_up_message_sent' => false,
            'follow_up_reminder_blocked' => false,
            'medication_instructions' => null,
            'staff_notes' => null,
            'amount' => null,
            'payment_type' => null,
            'payment_status' => 'unpaid',
            'stock_deducted' => false,
            'fulfilled_at' => null,
        ];
    }

    /**
     * Mark the booking as a courier delivery request.
     */
    public function courier(?string $address = null): static
    {
        return $this->state(fn (): array => [
            'fulfillment_type' => MedicineBooking::FULFILLMENT_COURIER,
            'delivery_address' => $address ?? fake()->address(),
        ]);
    }

    /**
     * Mark the booking as prescribed by doctor and waiting in Medicine Tracking.
     */
    public function ready(): static
    {
        return $this->state(fn (): array => [
            'status' => MedicineBooking::STATUS_READY,
            'medicines' => [
                [
                    'id' => 'ARNICA | 200C | 2 dram',
                    'label' => 'ARNICA | 200C | 2 dram',
                    'name' => 'ARNICA',
                    'category' => '200C',
                    'size' => '2 dram',
                    'quantity' => 1,
                ],
            ],
            'days_prescription' => 15,
            'amount' => null,
            'payment_type' => null,
            'payment_status' => 'unpaid',
            'stock_deducted' => false,
            'fulfilled_at' => null,
        ]);
    }

    /**
     * Mark the booking as dispatched via courier.
     */
    public function dispatched(): static
    {
        return $this->courier()->state(fn (): array => [
            'status' => MedicineBooking::STATUS_DISPATCHED,
            'days_prescription' => 15,
            'amount' => 500,
            'payment_type' => 'UPI',
            'payment_status' => 'paid',
            'stock_deducted' => true,
            'fulfilled_at' => now(),
        ]);
    }

    /**
     * Mark the booking as completed.
     */
    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => MedicineBooking::STATUS_COMPLETED,
            'days_prescription' => 15,
            'amount' => 400,
            'payment_type' => 'Cash',
            'payment_status' => 'paid',
            'stock_deducted' => true,
            'fulfilled_at' => now(),
        ]);
    }

    /**
     * Mark the booking as cancelled.
     */
    public function cancelled(): static
    {
        return $this->state(fn (): array => [
            'status' => MedicineBooking::STATUS_CANCELLED,
        ]);
    }
}
