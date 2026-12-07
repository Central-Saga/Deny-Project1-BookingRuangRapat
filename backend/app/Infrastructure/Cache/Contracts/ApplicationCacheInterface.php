<?php

namespace App\Infrastructure\Cache\Contracts;

use Closure;
use DateInterval;
use DateTimeInterface;

/**
 * Kontrak Infrastructure Cache Adapter (Audit 496 Parameter ARC b6.9 - Issue #163).
 * Memisahkan interaksi facade Cache dari lapisan Service dan Controller.
 */
interface ApplicationCacheInterface
{
    /**
     * Mengambil data dari cache atau mengeksekusi callback secara fail-open.
     *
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
    ): mixed;

    public function put(string $key, mixed $value, DateTimeInterface|DateInterval|int $ttl): void;

    public function forget(string $key): void;

    /**
     * Menginvalidasi seluruh varian kunci cache ketersediaan booking secara terarah.
     */
    public function forgetBookingAvailability(): void;

    /**
     * Menginvalidasi seluruh varian kunci cache daftar ruangan secara terarah.
     */
    public function forgetRoomLists(): void;

    /**
     * Memeriksa kesiapan cache store (read/write) untuk health check.
     */
    public function ping(): bool;
}
