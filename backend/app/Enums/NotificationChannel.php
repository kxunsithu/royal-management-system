<?php

namespace App\Enums;

enum NotificationChannel: string
{
    case Database = 'database';
    case Broadcast = 'broadcast';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
