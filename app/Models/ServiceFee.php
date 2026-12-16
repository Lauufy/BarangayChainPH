<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceFee extends Model
{
    public static function catalog(): array
    {
        return array_values(config('barangay_services.services'));
    }

    protected $guarded = ['id'];
}
