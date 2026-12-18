<?php

declare(strict_types=1);

namespace Yoked\Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use Yoked\Clock;

final class FrozenClock extends Clock
{
    private DateTimeImmutable $now;

    public function __construct(string $now)
    {
        $this->now = new DateTimeImmutable($now, new DateTimeZone('UTC'));
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function advance(string $modifier): void
    {
        $this->now = $this->now->modify($modifier);
    }
}
