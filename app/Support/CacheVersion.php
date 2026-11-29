<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class CacheVersion
{
    private static function key(string $namespace): string
    {
        return "cache:version:{$namespace}";
    }

    public static function get(string $namespace): string
    {
        return (string) Cache::get(self::key($namespace), '1');
    }

    public static function bump(string $namespace): void
    {
        Cache::forever(self::key($namespace), (string) Str::uuid());
    }

    public static function remember(string $namespace, string $key, int $seconds, Closure $callback): mixed
    {
        $version = self::get($namespace);

        return Cache::remember("{$key}.v{$version}", $seconds, $callback);
    }
}
