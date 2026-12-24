<?php

declare(strict_types=1);

namespace WorldSignal\Security;

use WorldSignal\Database\Database;
use WorldSignal\Support\Clock;

/**
 * Fixed-window counters in MySQL (no Redis on shared hosting).
 * hit() counts an attempt; tooMany() checks without counting; clear() resets a bucket.
 */
final class RateLimiter
{
    public function __construct(
        private readonly Database $db,
        private readonly Clock $clock,
    ) {
    }

    /** Counts one hit and returns the total in the current window. */
    public function hit(string $key, int $windowSeconds): int
    {
        $window = $this->windowStart($windowSeconds);
        $this->db->run(
            'INSERT INTO rate_limits (bucket_key, window_start, hits) VALUES (:k, :w, 1)
             ON DUPLICATE KEY UPDATE hits = hits + 1',
            ['k' => self::key($key), 'w' => $window],
        );

        return $this->count($key, $windowSeconds);
    }

    public function count(string $key, int $windowSeconds): int
    {
        return (int) $this->db->run(
            'SELECT hits FROM rate_limits WHERE bucket_key = :k AND window_start = :w',
            ['k' => self::key($key), 'w' => $this->windowStart($windowSeconds)],
        )->fetchColumn();
    }

    public function tooMany(string $key, int $max, int $windowSeconds): bool
    {
        return $this->count($key, $windowSeconds) >= $max;
    }

    /** Seconds until the current window ends. */
    public function retryAfter(int $windowSeconds): int
    {
        $now = $this->clock->now()->getTimestamp();

        return max(1, $windowSeconds - ($now % $windowSeconds));
    }

    public function clear(string $key): void
    {
        $this->db->run('DELETE FROM rate_limits WHERE bucket_key = :k', ['k' => self::key($key)]);
    }

    /** Housekeeping: drop windows older than a day. */
    public function prune(): int
    {
        return $this->db->run(
            'DELETE FROM rate_limits WHERE window_start < :cutoff',
            ['cutoff' => Clock::toDb($this->clock->now()->modify('-1 day'))],
        )->rowCount();
    }

    private function windowStart(int $windowSeconds): string
    {
        $now = $this->clock->now()->getTimestamp();

        return gmdate('Y-m-d H:i:s', $now - ($now % $windowSeconds));
    }

    /** Long keys (e.g. containing an email) are hashed to fit the column. */
    private static function key(string $key): string
    {
        return strlen($key) <= 120 ? $key : substr($key, 0, 50) . ':' . hash('sha256', $key);
    }
}
