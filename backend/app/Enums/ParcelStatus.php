<?php

namespace App\Enums;

enum ParcelStatus: string
{
    case Pending = 'pending';
    case Received = 'received';
    case Processing = 'processing';
    case InTransit = 'in_transit';
    case ArrivedAtBranch = 'arrived_at_branch';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Returned = 'returned';
    case Cancelled = 'cancelled';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function canTransitionTo(self $to): bool
    {
        if ($this === $to) return true;

        return match ($this) {
            self::Pending => in_array($to, [self::Received, self::Cancelled], true),
            self::Received => in_array($to, [self::Processing, self::Cancelled], true),
            self::Processing => in_array($to, [self::InTransit, self::ArrivedAtBranch, self::OutForDelivery, self::Cancelled], true),
            self::InTransit => in_array($to, [self::Processing, self::ArrivedAtBranch, self::OutForDelivery, self::Failed, self::Returned], true),
            self::ArrivedAtBranch => in_array($to, [self::Processing, self::InTransit, self::OutForDelivery, self::Delivered, self::Returned, self::Cancelled], true),
            self::OutForDelivery => in_array($to, [self::Processing, self::Delivered, self::Failed, self::Returned], true),
            self::Failed => in_array($to, [self::Processing, self::OutForDelivery, self::Returned, self::Cancelled], true),
            self::Returned => in_array($to, [self::Processing, self::Cancelled], true),
            self::Delivered, self::Cancelled => false,
        };
    }
}
