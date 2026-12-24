<?php

namespace App\Enums;

/**
 * What the money of a payment line was for.
 */
enum PaymentPurpose: string
{
    case Payment = 'payment';
    case ExtraCost = 'extra_cost';
    case Refund = 'refund';
}
