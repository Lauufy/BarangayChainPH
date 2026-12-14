<?php

namespace App\Support;

use Illuminate\Support\Carbon;

final class PermitExpiry
{
    public static function presets(): array
    {
        return [
            3 => '3 months',
            6 => '6 months',
            12 => '1 year',
        ];
    }

    public static function rules(): array
    {
        return [
            'required',
            'date',
            'after:today',
            'before_or_equal:'.now()->addYears(5)->toDateString(),
        ];
    }

    public static function parse(string $date): Carbon
    {
        return Carbon::parse($date, config('app.timezone'))->endOfDay();
    }
}
