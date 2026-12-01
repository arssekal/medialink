<?php

namespace App\Enum;

enum CopyCondition: string
{
    case GOOD = 'GOOD';
    case DAMAGED = 'DAMAGED';
    case LOST = 'LOST';
}
