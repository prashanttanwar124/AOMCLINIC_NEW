<?php

namespace App\Events;

use App\Services\LiveQueueSnapshotService;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class QueueUpdated implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Compact anonymous live queue snapshot pushed directly over WebSocket (zero PHI).
     *
     * @var array<string, mixed>|null
     */
    public ?array $snapshot = null;

    /**
     * Create a new event instance.
     */
    public function __construct(
        public string $session,
        public bool $affectsPublicQueue = true,
        public bool $affectsBooking = true,
    ) {
        if ($this->affectsPublicQueue) {
            $this->snapshot = app(LiveQueueSnapshotService::class)->buildBroadcastSnapshot();
        }
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel('live-queue'),
        ];
    }

    /**
     * Get the zero-PHI payload broadcast to clients.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'session' => $this->session,
            'affectsPublicQueue' => $this->affectsPublicQueue,
            'affectsBooking' => $this->affectsBooking,
            'snapshot' => $this->snapshot,
        ];
    }
}
