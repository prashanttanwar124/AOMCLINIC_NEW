<?php

namespace App\Events;

use App\Models\MedicineBooking;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MedicineBookingUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public int $bookingId;

    public string $status;

    public string $familyToken;

    /**
     * Create a new event instance.
     */
    public function __construct(
        MedicineBooking $booking,
        public string $action = 'updated',
    ) {
        $booking->loadMissing('patient:id,parent_id');

        $ownerId = $booking->patient?->parent_id ?? $booking->patient_id;

        $this->bookingId = (int) $booking->id;
        $this->status = (string) $booking->status;
        $this->familyToken = MedicineBooking::familyChannelToken((int) $ownerId);
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('admin.medicine-bookings'),
            new Channel('medicine-booking-updates'),
        ];
    }

    /**
     * Get the zero-PII data to broadcast.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'bookingId' => $this->bookingId,
            'status' => $this->status,
            'action' => $this->action,
            'familyToken' => $this->familyToken,
        ];
    }
}
