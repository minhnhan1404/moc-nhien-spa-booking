<?php

namespace App\Enums;

enum VoucherDiscountType: string
{
    case Fixed = 'fixed';
    case Percent = 'percent';
}
