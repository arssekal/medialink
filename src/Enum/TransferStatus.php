<?php

namespace App\Enum;

enum TransferStatus: string
{
    case IN_TRANSIT = 'IN_TRANSIT';
    case RECEIVED = 'RECEIVED';
    case CANCELLED = 'CANCELLED';
}
