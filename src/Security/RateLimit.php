<?php

declare(strict_types=1);

namespace Yoked\Security;

use Yoked\Clock;
use Yoked\Db\Db;

/**
 * Fixed-window counters in the database. Good enough for sign-in attempts.
 */
final class RateLimit
{
    public function __construct(
        private readonly Db $db,
        private readonly Clock $clock,
    ) {
    }

    /** Count one hit against $bucket. Returns false once $max hits land inside the window. */
    public function hit(string $bucket, int $max, int $windowSeconds): bool
    {
        $windowFloor = $this->clock->sql(-$windowSeconds);
        $now = $this->clock->sql();

        // One statement, so two simultaneous requests cannot both read "under the limit".
        $this->db->run(
            'INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE
                hits = IF(window_start < ?, 1, hits + 1),
                window_start = IF(window_start < ?, ?, window_start)',
            [$bucket, $now, $windowFloor, $windowFloor, $now],
        );
        $hits = (int) $this->db->value('SELECT hits FROM rate_limits WHERE bucket = ?', [$bucket]);
        return $hits <= $max;
    }

    public function clear(string $bucket): void
    {
        $this->db->run('DELETE FROM rate_limits WHERE bucket = ?', [$bucket]);
    }
}
