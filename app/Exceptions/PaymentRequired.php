<?php

namespace App\Exceptions;

final class PaymentRequired extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Resolve the service fee first. Issuance requires a paid or waived fee with no pending refund.');
    }
}
