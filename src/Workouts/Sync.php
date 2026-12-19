<?php

declare(strict_types=1);

namespace Yoked\Workouts;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use PDOException;
use Yoked\Clock;
use Yoked\Db\Db;
use Yoked\Food\FoodChanges;
use Yoked\LocalDate;
use Yoked\Programs\WeekScheme;

/**
 * Applies the changes a phone has queued: start a workout, log or change a set, remove a set,
 * finish a workout; and for food (applied by FoodChanges), add or change a food, remove one, star
 * or unstar a favourite, record a weight. The phone keeps each change until the server says it is saved, so a change
 * may arrive more than once, late, or after a newer one from another phone:
 *
 * - The phone makes every id (a UUID). A change for an id the server already has is applied
 *   only if it is newer, so sending it again changes nothing.
 * - Each change carries the time it was made on the phone, never taken as later than the
 *   server's clock. An older change never overwrites a newer one.
 * - A removed set stays removed, whatever arrives for it afterwards.
 *
 * Each change is applied on its own and answered "saved" or "refused" with a reason. Saved
 * includes a change the server ignored because it already had it or something newer: either
 * way the phone can let it go.
 */
final class Sync
{
    public const int MAX_CHANGES = 200;
    public const int MAX_SET_NUMBER = 20;
    public const int NOTE_LENGTH = 500;
    public const int WEEKS = WeekScheme::WEEKS;

    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';
    private const string TIME = '/^(\d{4}-\d{2}-\d{2})T\d{2}:\d{2}:\d{2}(\.\d{1,6})?(Z|[+-]\d{2}:\d{2})$/';
    public const string NOT_YOURS = 'That was not saved: it belongs to another account.';

    public function __construct(
        private readonly Db $db,
        private readonly Clock $clock,
        private readonly FoodChanges $food,
    ) {
    }

    /**
     * @param list<mixed> $changes
     * @return list<array{id: string|null, status: 'saved'|'refused', error?: string}>
     */
    public function apply(int $userId, array $changes): array
    {
        $results = [];
        foreach ($changes as $change) {
            $id = is_array($change) && is_string($change['id'] ?? null) ? strtolower($change['id']) : null;
            $error = is_array($change) ? $this->retried(fn(): ?string => $this->one($userId, $change)) : 'A change must be an object.';
            $results[] = $error === null
                ? ['id' => $id, 'status' => 'saved']
                : ['id' => $id, 'status' => 'refused', 'error' => $error];
        }
        return $results;
    }

    /**
     * @param array<mixed> $change
     * @return string|null null when saved, or why not
     */
    private function one(int $userId, array $change): ?string
    {
        $id = is_string($change['id'] ?? null) ? strtolower($change['id']) : '';
        if (preg_match(self::UUID, $id) !== 1) {
            return 'A change needs an id.';
        }
        $at = $this->time($change['at'] ?? null);
        if ($at === null) {
            return 'A change needs the time it was made.';
        }
        return match ($change['type'] ?? null) {
            'start'       => $this->start($userId, $id, $at, $change),
            'set'         => $this->set($userId, $id, $at, $change),
            'remove'      => $this->remove($userId, $id, $at),
            'finish'      => $this->finish($userId, $id, $at, $change),
            'food'        => $this->food->entry($userId, $id, $at, $change),
            'food_remove' => $this->food->remove($userId, $id, $at),
            'favourite'   => $this->food->favourite($userId, $at, $change),
            'weight'      => $this->food->weight($userId, $at, $change),
            default       => 'That kind of change is not known.',
        };
    }

    /** @param array<mixed> $change */
    private function start(int $userId, string $id, string $at, array $change): ?string
    {
        $existing = $this->db->one('SELECT user_id FROM workouts WHERE client_id = ?', [$id]);
        if ($existing !== null) {
            return (int) $existing['user_id'] === $userId ? null : self::NOT_YOURS;
        }
        $sessionId = $change['session_id'] ?? null;
        $week = $change['week'] ?? null;
        $date = LocalDate::parse($change['date'] ?? null);
        if (!is_int($sessionId) || !is_int($week) || $week < 1 || $week > self::WEEKS || $date === null) {
            return 'A workout needs its session, its week (1 to ' . self::WEEKS . ') and the date.';
        }
        $session = $this->db->one(
            'SELECT se.program_id, se.only_week, p.user_id, p.start_date
             FROM program_sessions se JOIN programs p ON p.id = se.program_id
             WHERE se.id = ?',
            [$sessionId],
        );
        if ($session === null || (int) $session['user_id'] !== $userId || $session['start_date'] === null) {
            return 'That session is not in a program you have started.';
        }
        if ($session['only_week'] !== null && (int) $session['only_week'] !== $week) {
            return "That session is in week {$session['only_week']} only.";
        }
        $this->db->insert(
            "INSERT INTO workouts (user_id, program_id, session_id, week, client_id, done_on, status, started_at, changed_at)
             VALUES (?, ?, ?, ?, ?, ?, 'open', ?, ?)",
            [$userId, (int) $session['program_id'], $sessionId, $week, $id, $date, $at, $at],
        );
        return null;
    }

    /** @param array<mixed> $change */
    private function set(int $userId, string $id, string $at, array $change): ?string
    {
        $workoutId = is_string($change['workout'] ?? null) ? strtolower($change['workout']) : '';
        $workout = preg_match(self::UUID, $workoutId) === 1
            ? $this->db->one('SELECT id, user_id, session_id, auto_finished, finished_at FROM workouts WHERE client_id = ?', [$workoutId])
            : null;
        if ($workout === null || (int) $workout['user_id'] !== $userId) {
            return 'The workout for this set was not saved, so the set could not be.';
        }
        $slot = is_int($change['slot_id'] ?? null) ? $this->db->one(
            'SELECT sl.id, sl.exercise_id, e.load_type, e.category, e.equipment
             FROM program_slots sl JOIN exercises e ON e.id = sl.exercise_id
             WHERE sl.id = ? AND sl.session_id = ?',
            [$change['slot_id'], (int) $workout['session_id']],
        ) : null;
        if ($slot === null) {
            return "That exercise is not in this workout's session.";
        }
        $number = $change['set'] ?? null;
        if (!is_int($number) || $number < 1 || $number > self::MAX_SET_NUMBER) {
            return 'A set number is from 1 to ' . self::MAX_SET_NUMBER . '.';
        }
        $equipment = json_decode((string) $slot['equipment'], true);
        $kind = SetKind::for((string) $slot['load_type'], (string) $slot['category'], is_array($equipment) ? array_values(array_map('strval', $equipment)) : []);
        $values = SetValues::check($kind, $change);
        if (is_string($values)) {
            return $values;
        }
        $loggedAt = $this->time($change['logged_at'] ?? null);
        if ($loggedAt === null) {
            return 'A set needs the time it was logged.';
        }

        return $this->db->tx(function () use ($userId, $id, $at, $workout, $slot, $number, $values, $loggedAt): ?string {
            $existing = $this->db->one(
                'SELECT s.workout_id, s.slot_id, s.changed_at, s.removed_at, w.user_id
                 FROM workout_sets s JOIN workouts w ON w.id = s.workout_id
                 WHERE s.client_id = ? FOR UPDATE',
                [$id],
            );
            $columns = [
                $values->weight, $values->unit?->value, $values->band?->value,
                $values->reps, $values->seconds, $values->metres, $values->rir,
            ];
            if ($existing !== null) {
                if ((int) $existing['user_id'] !== $userId) {
                    return self::NOT_YOURS;
                }
                if ((int) $existing['workout_id'] !== (int) $workout['id'] || (int) $existing['slot_id'] !== (int) $slot['id']) {
                    return 'A set cannot move to another workout or exercise.';
                }
                if ($existing['removed_at'] !== null || (string) $existing['changed_at'] >= $at) {
                    return null;
                }
                $this->db->run(
                    'UPDATE workout_sets SET set_number = ?, weight = ?, weight_unit = ?, band = ?, reps = ?, seconds = ?,
                        metres = ?, rir = ?, logged_at = ?, changed_at = ?
                     WHERE client_id = ?',
                    [$number, ...$columns, $loggedAt, $at, $id],
                );
            } else {
                $this->db->insert(
                    'INSERT INTO workout_sets (workout_id, slot_id, exercise_id, set_number, client_id, weight, weight_unit, band,
                        reps, seconds, metres, rir, logged_at, changed_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [(int) $workout['id'], (int) $slot['id'], (int) $slot['exercise_id'], $number, $id, ...$columns, $loggedAt, $at],
                );
            }
            // A workout the server finished by itself ends with its last set, however late the set arrives.
            if ((int) $workout['auto_finished'] === 1 && $loggedAt > (string) $workout['finished_at']) {
                $this->db->run('UPDATE workouts SET finished_at = ? WHERE id = ?', [$loggedAt, (int) $workout['id']]);
            }
            return null;
        });
    }

    private function remove(int $userId, string $id, string $at): ?string
    {
        $set = $this->db->one(
            'SELECT s.removed_at, w.user_id FROM workout_sets s JOIN workouts w ON w.id = s.workout_id WHERE s.client_id = ?',
            [$id],
        );
        if ($set === null) {
            // Never saved, so there is nothing to remove.
            return null;
        }
        if ((int) $set['user_id'] !== $userId) {
            return self::NOT_YOURS;
        }
        if ($set['removed_at'] === null) {
            $this->db->run(
                'UPDATE workout_sets SET removed_at = ?, changed_at = GREATEST(changed_at, ?) WHERE client_id = ?',
                [$at, $at, $id],
            );
        }
        return null;
    }

    /** @param array<mixed> $change */
    private function finish(int $userId, string $id, string $at, array $change): ?string
    {
        $note = $change['note'] ?? null;
        if ($note !== null && !is_string($note)) {
            return 'The note must be text.';
        }
        $note = $note === null ? null : trim($note);
        if ($note !== null && mb_strlen($note) > self::NOTE_LENGTH) {
            return 'Keep the note to ' . self::NOTE_LENGTH . ' characters.';
        }
        $note = $note === '' ? null : $note;

        return $this->db->tx(function () use ($userId, $id, $at, $note): ?string {
            $workout = $this->db->one('SELECT id, user_id, status, auto_finished, changed_at FROM workouts WHERE client_id = ? FOR UPDATE', [$id]);
            if ($workout === null) {
                return 'That workout was not saved, so it cannot be finished.';
            }
            if ((int) $workout['user_id'] !== $userId) {
                return self::NOT_YOURS;
            }
            if ($workout['status'] === 'open' || (int) $workout['auto_finished'] === 1) {
                // The person's own finish: its time replaces the one the server guessed.
                $this->db->run(
                    "UPDATE workouts SET status = 'finished', auto_finished = 0, finished_at = ?, note = ?,
                        changed_at = GREATEST(changed_at, ?)
                     WHERE id = ?",
                    [$at, $note, $at, (int) $workout['id']],
                );
            } elseif ($at > (string) $workout['changed_at']) {
                // Finished already: a newer finish changes the note.
                $this->db->run('UPDATE workouts SET note = ?, changed_at = ? WHERE id = ?', [$note, $at, (int) $workout['id']]);
            }
            return null;
        });
    }

    /**
     * Run $fn, and once more if two requests raced to insert the same id: the second run finds
     * the row the first one made.
     *
     * @param Closure(): ?string $fn
     */
    private function retried(Closure $fn): ?string
    {
        try {
            return $fn();
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000' || !str_contains($e->getMessage(), 'Duplicate')) {
                throw $e;
            }
            return $fn();
        }
    }

    /**
     * A time the phone sent, as stored: UTC to the millisecond, and never later than now, so a
     * phone whose clock runs fast cannot lock its own later changes out.
     */
    private function time(mixed $value): ?string
    {
        if (!is_string($value) || preg_match(self::TIME, $value, $m) !== 1) {
            return null;
        }
        try {
            $time = new DateTimeImmutable($value);
        } catch (Exception) {
            return null;
        }
        if ($time->format('Y-m-d') !== $m[1]) {
            // A date that does not exist, such as 30 February, rolled over.
            return null;
        }
        $time = $time->setTimezone(new DateTimeZone('UTC'));
        $now = $this->clock->now();
        return ($time > $now ? $now : $time)->format('Y-m-d H:i:s.v');
    }
}
