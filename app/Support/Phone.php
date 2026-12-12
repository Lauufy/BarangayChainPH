<?php

namespace App\Support;

use Closure;

class Phone
{
    public const MOBILE_ERROR = 'Enter 10 mobile digits starting with 9, for example 9171234567.';

    public const NATIONAL_PATTERN = '9[0-9]{9}';

    /**
     * Turns 9171234567, 09171234567 or +639171234567 into +639171234567.
     * Returns null when it is not a valid Philippine mobile number.
     */
    public static function normalize(mixed $input): ?string
    {
        if (! is_string($input)) {
            return null;
        }

        $number = preg_replace('/[\s()-]+/', '', $input);

        return preg_match('/\A(?:0|\+?63)?('.self::NATIONAL_PATTERN.')\z/', $number, $matches)
            ? '+63'.$matches[1]
            : null;
    }

    public static function national(mixed $input): string
    {
        $normalized = self::normalize($input);

        return $normalized === null ? (is_string($input) ? $input : '') : substr($normalized, 3);
    }

    // Keep unchanged stored numbers as-is, including older non-mobile contact values.
    public static function forValidation(mixed $input, ?string $current = null): mixed
    {
        $normalized = self::normalize($input);

        return $normalized !== null && $normalized === self::normalize($current)
            ? $current
            : ($normalized ?? $input);
    }

    public static function rule(?string $current = null): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($current): void {
            if ($value !== $current && self::normalize($value) === null) {
                $fail(self::MOBILE_ERROR);
            }
        };
    }
}
