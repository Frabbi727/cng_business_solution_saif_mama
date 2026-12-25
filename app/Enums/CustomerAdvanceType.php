<?php

namespace App\Enums;

enum CustomerAdvanceType: string
{
    case Received = 'received';
    case Returned = 'returned';

    public function label(): string
    {
        return __('enums.customer_advance_type.'.$this->value);
    }

    public function purpose(): PaymentPurpose
    {
        return $this === self::Received ? PaymentPurpose::Payment : PaymentPurpose::Refund;
    }
}
