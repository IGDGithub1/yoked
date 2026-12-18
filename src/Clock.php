<?php

declare(strict_types=1);

namespace Yoked;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The current time, replaceable in tests.
 *
 * Everything is stored and compared in UTC. A user's own timezone only matters when deciding
 * which calendar day "today" is for them, and that conversion happens at the edge.
 */
class Clock
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    /** MySQL DATETIME format, UTC. */
    public function sql(int $offsetSeconds = 0): string
    {
        return $this->now()->modify(sprintf('%+d seconds', $offsetSeconds))->format('Y-m-d H:i:s');
    }

    public function timestamp(): int
    {
        return $this->now()->getTimestamp();
    }
}
