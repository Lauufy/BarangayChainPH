<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['reviewed_at' => 'datetime', 'amount' => 'integer'];

    public static function managementStats(): object
    {
        $start = now('Asia/Manila')->startOfDay()->utc();
        $query = static::query();
        // PostgreSQL accepts an explicit offset. SQLite stores UTC without it.
        $format = $query->getConnection()->getDriverName() === 'pgsql' ? 'Y-m-d H:i:sP' : 'Y-m-d H:i:s';

        return $query->toBase()->selectRaw("
            COUNT(*) FILTER (WHERE status = 'for_verification') AS pending,
            COUNT(*) FILTER (WHERE status = 'paid') AS received,
            COALESCE(SUM(amount) FILTER (WHERE status = 'paid' AND reviewed_at >= ? AND reviewed_at < ?), 0) AS today,
            COALESCE(SUM(amount) FILTER (WHERE status = 'paid'), 0) AS collected
        ", [$start->format($format), $start->copy()->addDay()->format($format)])->first();
    }

    public function methodLabel(): string
    {
        return $this->method_name ?? ($this->method === 'cash' ? 'Cash' : 'QR payment');
    }

    public function confirmedAt(): string
    {
        return $this->reviewed_at?->timezone('Asia/Manila')->format('M j, Y g:i A') ?? 'Unavailable';
    }

    public function issueReceipt(): void
    {
        if ($this->status === 'paid' && ! $this->receipt_number) {
            $this->update(['receipt_number' => 'RCP-'.str_pad($this->id, 8, '0', STR_PAD_LEFT)]);
        }
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class, 'service_request_id');
    }
}
