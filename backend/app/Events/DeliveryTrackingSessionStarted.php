<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DeliveryTrackingSessionStarted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public readonly array $session) {}

    public function broadcastOn(): array
    {
        $channels = [
            new PrivateChannel('user.' . $this->session['user_id']),
        ];
        if (! empty($this->session['branch_id'])) {
            $channels[] = new PrivateChannel('branch.' . $this->session['branch_id']);
        }
        if (! empty($this->session['delivery_id'])) {
            $channels[] = new PrivateChannel('delivery.' . $this->session['delivery_id']);
        }
        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'delivery.tracking.started';
    }

    public function broadcastWith(): array
    {
        return ['session' => $this->session];
    }
}
