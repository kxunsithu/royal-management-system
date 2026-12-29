<?php

namespace App\Enums;

enum DutySessionStatus: string
{
    case Active = 'active';
    case Ended = 'ended';
    case Cancelled = 'cancelled';
}
