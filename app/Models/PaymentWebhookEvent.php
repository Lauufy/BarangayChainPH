<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentWebhookEvent extends Model
{
    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['event_key', 'payment_id', 'event_type'];

    protected function casts(): array
    {
        return ['processed_at' => 'immutable_datetime'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
