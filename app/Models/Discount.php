<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class Discount extends Model
{
    public const SENIOR_CEDULA = 'Senior Citizen — Cedula';

    public const SENIOR_PRICE = 500;

    public const SENIOR_AGE = 60;

    public function automatic(): bool
    {
        return $this->name === self::SENIOR_CEDULA;
    }

    protected $guarded = ['id'];

    protected $casts = ['final_price' => 'boolean', 'value' => 'integer'];

    public function label(): string
    {
        $value = number_format($this->value / 100, 2);
        if ($this->final_price) {
            return 'Pay ₱'.$value;
        }

        return $this->kind === 'fixed' ? '₱'.$value.' off' : $value.'% off';
    }

    public function appliesTo(string $type, int $fee): bool
    {
        return $fee > 0 && (! $this->service_type || $this->service_type === $type)
            && (! $this->final_price || $this->value < $fee);
    }

    public function total(string $type, int $fee): int
    {
        if (! $this->appliesTo($type, $fee)) {
            throw ValidationException::withMessages(['discount_id' => 'This discount does not apply to the service or fee.']);
        }
        if ($this->final_price) {
            return $this->value;
        }
        $deduction = $this->kind === 'fixed' ? $this->value : intdiv($fee * $this->value + 5000, 10000);

        return max(0, $fee - $deduction);
    }

    public static function choices(string $type, int $fee): array
    {
        return self::orderBy('name')->get()
            ->filter(fn (self $discount) => ! $discount->automatic() && $discount->appliesTo($type, $fee))
            ->mapWithKeys(fn (self $discount) => [$discount->id => $discount->name.' · '.($discount->final_price ? '' : $discount->label().' · ').'Pay ₱'.number_format($discount->total($type, $fee) / 100, 2)])
            ->all();
    }
}
