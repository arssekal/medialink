<?php

namespace App\Enum;

enum ReservationStatus: string
{
    case WAITING = 'WAITING';
    case IN_TRANSIT = 'IN_TRANSIT';
    case READY_FOR_PICKUP = 'READY_FOR_PICKUP';
    case FULFILLED = 'FULFILLED';
    case CANCELLED = 'CANCELLED';
    case EXPIRED = 'EXPIRED';
}
