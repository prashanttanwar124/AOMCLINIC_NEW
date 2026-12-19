<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LiveDisplayPinUpdated implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance carrying only the derived waiting-room Walk-In PIN (never the Delete PIN).
     */
    public function __construct(
        public string $walkInPin,
        public string $pinDate,
    ) {}

    /**
     * Get the private admin display channels the event should broadcast on.
     *
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('admin.live-display'),
        ];
    }

    /**
     * Get the payload broadcast to authenticated waiting-room TV displays.
     *
     * @return array{walkInPin: string, pinDate: string}
     */
    public function broadcastWith(): array
    {
        return [
            'walkInPin' => $this->walkInPin,
            'pinDate' => $this->pinDate,
        ];
    }
}
