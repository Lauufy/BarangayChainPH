<?php

namespace App\Http\Controllers\Shared;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\PaymentReceipt;
use Illuminate\Http\Request;

class PaymentReceiptController extends Controller
{
    public function show(Request $request, Payment $payment, PaymentReceipt $receipt)
    {
        return $receipt->download($payment, $request->user(), $request->boolean('print'));
    }
}
