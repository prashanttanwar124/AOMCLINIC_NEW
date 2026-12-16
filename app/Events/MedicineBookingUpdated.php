<?php

namespace App\Events;

use App\Models\MedicineBooking;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MedicineBookingUpdated implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public int $bookingId;

    public string $status;

    public string $familyToken;

    public ?string $parentChannelToken = null;

    /**
     * Create a new event instance.
     */
    public function __construct(
        MedicineBooking $booking,
        public string $action = 'updated',
    ) {
        $booking->loadMissing('patient:id,parent_id');

        $patientId = (int) $booking->patient_id;
        $parentId = $booking->patient?->parent_id !== null
            ? (int) $booking->patient->parent_id
            : null;

        $this->bookingId = (int) $booking->id;
        $this->status = (string) $booking->status;
        $this->familyToken = MedicineBooking::familyChannelToken($patientId);
        $this->parentChannelToken = $parentId !== null
            ? MedicineBooking::familyChannelToken($parentId)
            : null;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        $channels = [
            new PrivateChannel('admin.medicine-bookings'),
            new PrivateChannel('patient.medicine-bookings.'.$this->familyToken),
        ];

        if ($this->parentChannelToken !== null && $this->parentChannelToken !== $this->familyToken) {
            $channels[] = new PrivateChannel('patient.medicine-bookings.'.$this->parentChannelToken);
        }

        return $channels;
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
        ];
    }
}
