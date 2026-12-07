<?php

namespace App\Infrastructure\Cache;

use App\Infrastructure\Cache\Contracts\ApplicationCacheInterface;
use Closure;
use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Implementasi Laravel untuk Infrastructure Cache Adapter (Audit 496 b6.9 - Issue #163).
 * Seluruh pemanggilan Cache:: dipusatkan di lapisan infrastruktur ini dengan pola fail-open
 * dan invalidasi terarah tanpa flush global.
 */
class LaravelApplicationCache implements ApplicationCacheInterface
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function rememberFailOpen(
        string $key,
        DateTimeInterface|DateInterval|int $ttl,
        Closure $callback,
        string $context = 'AppCache'
    ): mixed {
        try {
            return Cache::remember($key, $ttl, $callback);
        } catch (\Throwable $e) {
            Log::warning("{$context} Cache fail-open fallback to DB: ".$e->getMessage());

            return $callback();
        }
    }

    public function put(string $key, mixed $value, DateTimeInterface|DateInterval|int $ttl): void
    {
        try {
            Cache::put($key, $value, $ttl);
        } catch (\Throwable $e) {
            Log::warning('AppCache put fail-open: '.$e->getMessage());
        }
    }

    public function forget(string $key): void
    {
        try {
            Cache::forget($key);
        } catch (\Throwable $e) {
            Log::warning('AppCache forget fail-open: '.$e->getMessage());
        }
    }

    public function forgetBookingAvailability(): void
    {
        $this->forget('booking_availability');

        foreach ([10, 15, 25, 50, 100] as $limit) {
            for ($page = 1; $page <= 10; $page++) {
                $this->forget("booking_availability_p{$page}_l{$limit}");
            }
        }
    }

    public function forgetRoomLists(): void
    {
        foreach ([10, 15, 25, 50, 100] as $limit) {
            for ($page = 1; $page <= 10; $page++) {
                $this->forget("rooms_list_admin_p{$page}_l{$limit}");
                $this->forget("rooms_list_public_p{$page}_l{$limit}");
            }
        }
    }

    public function ping(): bool
    {
        Cache::store()->set('health_check', 'ok', 10);

        return Cache::store()->get('health_check') === 'ok';
    }
}
