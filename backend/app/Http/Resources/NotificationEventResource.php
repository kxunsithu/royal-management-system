<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\NotificationEvent */
class NotificationEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->key,
            'module' => $this->module,
            'action' => $this->action,
            'label' => $this->label,
            'recipient_permission' => $this->recipient_permission,
            'notify_actor' => $this->notify_actor,
            'notify_target' => $this->notify_target,
        ];
    }
}
