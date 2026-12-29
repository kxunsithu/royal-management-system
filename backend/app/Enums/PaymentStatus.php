<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Voided = 'voided';
    case Refunded = 'refunded';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function canTransitionTo(self $to): bool
    {
        if ($this === $to) return false;

        return match ($this) {
            self::Pending => in_array($to, [self::Confirmed, self::Voided], true),
            self::Confirmed => in_array($to, [self::Refunded, self::Voided], true),
            self::Voided, self::Refunded => false,
        };
    }
}
