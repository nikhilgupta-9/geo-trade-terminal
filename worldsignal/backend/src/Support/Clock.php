<?php

declare(strict_types=1);

namespace WorldSignal\Support;

use DateTimeImmutable;
use DateTimeZone;

/** Source of "now" in UTC. Tests replace it with a fixed time. */
class Clock
{
    private ?DateTimeImmutable $frozen = null;

    public function now(): DateTimeImmutable
    {
        return $this->frozen ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public function freeze(DateTimeImmutable|string $at): void
    {
        $this->frozen = is_string($at) ? new DateTimeImmutable($at, new DateTimeZone('UTC')) : $at->setTimezone(new DateTimeZone('UTC'));
    }

    public function advance(string $modifier): void
    {
        $this->frozen = $this->now()->modify($modifier);
    }

    public static function toDb(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public static function fromDb(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}
