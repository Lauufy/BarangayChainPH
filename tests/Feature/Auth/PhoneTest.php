<?php

namespace Tests\Feature\Auth;

use App\Support\Phone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhoneTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('phoneNumbers')]
    public function test_normalizes_only_valid_philippine_mobile_numbers(mixed $input, ?string $expected): void
    {
        $this->assertSame($expected, Phone::normalize($input));
    }

    public static function phoneNumbers(): array
    {
        return [
            'national prefix removed' => ['9171234567', '+639171234567'],
            'leading zero removed' => ['09171234567', '+639171234567'],
            'international formatting removed' => ['+63 917-123-4567', '+639171234567'],
            'too short' => ['917123456', null],
            'wrong mobile prefix' => ['+63212345678', null],
            'overlong number' => ['91712345678', null],
            'letters do not become a valid number' => ['9171234567 ext', null],
            'array data is invalid' => [['9171234567'], null],
            'empty' => ['', null],
            'null' => [null, null],
        ];
    }
}
