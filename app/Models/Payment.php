<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $dateFormat = 'Y-m-d H:i:sP';

    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'amount_received' => 'decimal:2',
            'change' => 'decimal:2',
            'paid_at' => 'immutable_datetime',
            'waived_at' => 'immutable_datetime',
            'refunded_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }

    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    public function hasReceipt(): bool
    {
        return $this->status === PaymentStatus::Paid && $this->paid_at !== null
            && filled($this->method) && ($this->method === 'cash' || filled($this->xendit_payment_id));
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function paidDate(): ?string
    {
        return $this->paid_at?->timezone('Asia/Manila')->format('M j, Y g:i A');
    }
}
