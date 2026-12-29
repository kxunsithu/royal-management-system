<?php

namespace App\Enums;

enum CashClosingStatus: string
{
    case Draft = 'draft';
    case Closed = 'closed';
    case Approved = 'approved';
    case Voided = 'voided';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function canTransitionTo(self $to): bool
    {
        if ($this === $to) return false;

        return match ($this) {
            self::Draft => in_array($to, [self::Closed, self::Voided], true),
            self::Closed => in_array($to, [self::Approved, self::Voided], true),
            self::Approved, self::Voided => false,
        };
    }
}
