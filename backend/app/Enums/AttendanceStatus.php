<?php

namespace App\Enums;

enum AttendanceStatus: string
{
    case Present = 'present';
    case Late = 'late';
    case HalfDay = 'half_day';
    case Leave = 'leave';
    case Absent = 'absent';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
