<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OperationalAlert implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array<string, mixed>  $alert
     * @param  array<int, string>  $channels
     */
    public function __construct(public readonly array $alert, public readonly array $channels = []) {}

    public function broadcastOn(): array
    {
        return collect($this->channels)
            ->filter()
            ->unique()
            ->map(fn ($channel) => new PrivateChannel($channel))
            ->values()
            ->all();
    }

    public function broadcastAs(): string
    {
        return 'operational.alert';
    }

    public function broadcastWith(): array
    {
        return ['alert' => $this->alert];
    }
}
