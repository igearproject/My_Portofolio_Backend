<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

class ContentCache
{
    /**
     * How long public content stays cached, in seconds.
     */
    public const TTL = 300;

    /**
     * Cache keys are versioned so that all public content can be invalidated
     * at once without flushing unrelated cache entries (sessions, limits...).
     */
    public static function version(): int
    {
        return (int) Cache::get('content:version', 1);
    }

    public static function invalidate(): void
    {
        Cache::forever('content:version', self::version() + 1);
    }

    public static function remember(string $key, Closure $callback, int $ttl = self::TTL)
    {
        return Cache::remember('content:v'.self::version().':'.$key, $ttl, $callback);
    }
}
