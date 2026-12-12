<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'employee_id',
    'department',
    'position',
    'employment_type',
    'office',
    'date_hired',
    'hire_year',
    'photo_path',
])]
class EmployeeProfile extends Model
{
    public const MIN_HIRE_YEAR = 1000;

    protected function casts(): array
    {
        return [
            'date_hired' => 'date',
            'hire_year' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
