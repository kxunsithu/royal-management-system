<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class StaffLocationRecorded implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public readonly array $location) {}

    public function broadcastOn(): array
    {
        $channels = [
            new PrivateChannel('user.' . $this->location['user_id']),
        ];
        if (! empty($this->location['branch_id'])) {
            $channels[] = new PrivateChannel('branch.' . $this->location['branch_id']);
        }
        if (! empty($this->location['delivery_id'])) {
            $channels[] = new PrivateChannel('delivery.' . $this->location['delivery_id']);
        }
        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'staff.location.recorded';
    }

    public function broadcastWith(): array
    {
        return ['location' => $this->location];
    }
}
