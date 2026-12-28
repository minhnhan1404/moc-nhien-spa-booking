<?php

namespace App\Enums;

enum VoucherRedemptionStatus: string
{
    case Reserved = 'reserved';
    case Confirmed = 'confirmed';
    case Released = 'released';
}
