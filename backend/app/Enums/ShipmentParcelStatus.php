<?php

namespace App\Enums;

enum ShipmentParcelStatus: string
{
    case Loaded = 'loaded';
    case InTransit = 'in_transit';
    case Unloaded = 'unloaded';
    case Received = 'received';
    case Removed = 'removed';
}
