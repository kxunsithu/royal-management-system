<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class NotificationEvent extends Model
{
    use HasUuids;

    protected $fillable = [
        'key', 'module', 'action', 'label', 'recipient_permission', 'notify_actor', 'notify_target',
    ];

    protected function casts(): array
    {
        return ['notify_actor' => 'boolean', 'notify_target' => 'boolean'];
    }
}
