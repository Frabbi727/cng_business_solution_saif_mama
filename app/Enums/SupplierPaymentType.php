<?php

namespace App\Enums;

enum SupplierPaymentType: string
{
    case Paid = 'paid';
    case Refunded = 'refunded';

    public function label(): string
    {
        return __('enums.supplier_payment_type.'.$this->value);
    }

    public function purpose(): PaymentPurpose
    {
        return $this === self::Paid ? PaymentPurpose::Payment : PaymentPurpose::Refund;
    }
}
