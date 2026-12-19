<?php

declare(strict_types=1);

namespace Yoked\Profile;

use DateTimeZone;
use Yoked\Clock;
use Yoked\Db\Db;

/**
 * Body weight, at most one a day on the person's own calendar. A new weight for a day replaces
 * that day's, unless it was entered earlier than the one stored (a phone sending late).
 */
final class BodyWeights
{
    public function __construct(
        private readonly Db $db,
        private readonly Clock $clock,
    ) {
    }

    /** @return array{kg: float, on_date: string}|null */
    public function latest(int $userId): ?array
    {
        $row = $this->db->one(
            'SELECT kg, on_date FROM body_weights WHERE user_id = ? ORDER BY on_date DESC LIMIT 1',
            [$userId],
        );
        return $row === null ? null : ['kg' => (float) $row['kg'], 'on_date' => (string) $row['on_date']];
    }

    /** Save the weight for a day. $changedAt is MySQL DATETIME(3), UTC; now when not given. */
    public function record(int $userId, string $date, float $kg, ?string $changedAt = null): void
    {
        $changedAt ??= $this->clock->now()->format('Y-m-d H:i:s.v');
        $this->db->run(
            'INSERT INTO body_weights (user_id, on_date, kg, changed_at) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                kg = IF(changed_at <= ?, ?, kg),
                changed_at = GREATEST(changed_at, ?)',
            [$userId, $date, number_format($kg, 2, '.', ''), $changedAt, $changedAt, number_format($kg, 2, '.', ''), $changedAt],
        );
    }

    /** Today's date for someone in $timezone. */
    public function today(string $timezone): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone($timezone))->format('Y-m-d');
    }
}
