<?php

namespace Database\Factories;

use App\Models\BookingSetting;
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
            'request_type' => MedicineBooking::REQUEST_REPEAT,
            'fulfillment_type' => MedicineBooking::FULFILLMENT_PICKUP,
            'status' => MedicineBooking::STATUS_PENDING,
            'preferred_date' => BookingSetting::clinicToday()->toDateString(),
            'preferred_session' => 'morning',
            'delivery_address' => null,
            'requested_days' => 15,
            'complaints' => 'Fever, Cough, Cold & Throat Pain',
            'medicines' => [],
            'days_prescription' => null,
            'follow_up_date' => null,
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
            'preferred_date' => null,
            'preferred_session' => null,
            'delivery_address' => $address ?? fake()->address(),
        ]);
    }

    /**
     * Mark the booking as ready for pickup.
     */
    public function ready(): static
    {
        return $this->state(fn (): array => [
            'status' => MedicineBooking::STATUS_READY,
            'days_prescription' => 15,
            'amount' => 400,
            'payment_type' => 'Cash',
            'payment_status' => 'paid',
            'fulfilled_at' => now(),
        ]);
    }

    /**
     * Mark the booking as dispatched.
     */
    public function dispatched(): static
    {
        return $this->courier()->state(fn (): array => [
            'status' => MedicineBooking::STATUS_DISPATCHED,
            'days_prescription' => 15,
            'amount' => 500,
            'payment_type' => 'UPI',
            'payment_status' => 'paid',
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
