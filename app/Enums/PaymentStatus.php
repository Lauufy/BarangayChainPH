<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Expired = 'expired';
    case Waived = 'waived';
    case Refunded = 'refunded';

    public function permitsIssuance(): bool
    {
        return in_array($this, [self::Paid, self::Waived], true);
    }
}
