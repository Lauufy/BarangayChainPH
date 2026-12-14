<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceFee extends Model
{
    protected $fillable = ['service_type', 'amount', 'updated_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'revision' => 'integer'];
    }
}
