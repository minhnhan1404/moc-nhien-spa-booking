<?php

namespace App\Enums;

enum PaymentType: string
{
    case Deposit = 'deposit';
    case Refund = 'refund';
}
