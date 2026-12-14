<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class PaymentDates
{
    // SQLite stores the explicit offsets as text. PostgreSQL compares timestamptz directly.
    public static function column(string $column): string
    {
        return DB::getDriverName() === 'sqlite' ? "datetime({$column})" : $column;
    }

    public static function boundary(string $date, bool $after = false): string
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Manila');
        $utc = ($after ? $day->addDay() : $day)->utc();

        return $utc->format(DB::getDriverName() === 'sqlite' ? 'Y-m-d H:i:s' : 'Y-m-d H:i:sP');
    }
}
