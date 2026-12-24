<?php

namespace App\Enums;

/**
 * What one tap on Save did.
 */
enum OperationType: string
{
    case MoneyEntry = 'money_entry';
    case Correction = 'correction';
    case Deletion = 'deletion';
    case DayClose = 'day_close';
    case DayReopen = 'day_reopen';
}
