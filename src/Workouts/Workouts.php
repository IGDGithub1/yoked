<?php

declare(strict_types=1);

namespace Yoked\Workouts;

use DateTimeImmutable;
use DateTimeZone;
use Yoked\Clock;
use Yoked\Db\Db;
use Yoked\Programs\Programs;
use Yoked\Quiz\WeightUnit;

/**
 * Logged workouts, as the gym screens read them: the current week with everything needed to
 * train offline, one workout, and an exercise's recent sets.
 */
final class Workouts
{
    /** An open workout finishes by itself this long after its last change. */
    public const int AUTO_FINISH_SECONDS = 4 * 3600;
    /** How many earlier workouts an exercise's history shows. */
    public const int HISTORY_WORKOUTS = 5;

    public function __construct(
        private readonly Db $db,
        private readonly Clock $clock,
        private readonly Programs $programs,
    ) {
    }

    /**
     * Finish the person's workouts left open 4 hours after their last change: the phone died,
     * or they forgot. The workout ends at its last logged set, or where it started.
     */
    public function finishStale(int $userId): void
    {
        $this->db->run(
            "UPDATE workouts w
             LEFT JOIN (
                 SELECT workout_id,
                        MAX(changed_at) AS last_changed,
                        MAX(CASE WHEN removed_at IS NULL THEN logged_at END) AS last_logged
                 FROM workout_sets GROUP BY workout_id
             ) s ON s.workout_id = w.id
             SET w.status = 'finished', w.auto_finished = 1,
                 w.finished_at = GREATEST(w.started_at, COALESCE(s.last_logged, w.started_at))
             WHERE w.user_id = ? AND w.status = 'open'
               AND GREATEST(w.changed_at, COALESCE(s.last_changed, w.changed_at), COALESCE(s.last_logged, w.changed_at)) < ?",
            [$userId, $this->clock->now()->modify('-' . self::AUTO_FINISH_SECONDS . ' seconds')->format('Y-m-d H:i:s.v')],
        );
    }

    /**
     * Everything the gym screens need, kept on the phone for training without a signal: the
     * active program, today's date and week, each exercise's kind and cues, last time for every
     * slot, the sets each exercise's bests are judged against, and any open workout.
     *
     * @param array<string, mixed> $user the users row
     * @return array<string, mixed>
     */
    public function gym(array $user): array
    {
        $userId = (int) $user['id'];
        $this->finishStale($userId);
        $timezone = new DateTimeZone((string) ($user['timezone'] ?? 'UTC'));
        $today = $this->clock->now()->setTimezone($timezone)->format('Y-m-d');
        $units = WeightUnit::fromSystem((string) ($user['units'] ?? 'imperial'))->value;

        $programId = $this->db->value(
            "SELECT id FROM programs WHERE user_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1",
            [$userId],
        );
        if ($programId === null) {
            return ['today' => $today, 'units' => $units, 'week' => null, 'program' => null,
                'exercises' => new \stdClass(), 'last' => new \stdClass(), 'bests' => new \stdClass(), 'open' => []];
        }
        $program = $this->programs->output((int) $programId);

        $slots = $this->db->all(
            'SELECT sl.id, sl.exercise_id FROM program_slots sl
             JOIN program_sessions se ON se.id = sl.session_id
             WHERE se.program_id = ?',
            [(int) $programId],
        );
        $exerciseIds = array_values(array_unique(array_map(static fn(array $s): int => (int) $s['exercise_id'], $slots)));
        // The warm-up machines too, so how to use one opens with no signal.
        $exercises = $this->exercises(array_values(array_unique([...$exerciseIds, ...$this->warmUpIds($program)])));
        $history = $this->sets($userId, $exerciseIds);

        // Last time: the newest finished workout with this slot, otherwise with this exercise.
        $last = [];
        foreach ($slots as $slot) {
            $found = $this->lastTime($history['rows'], 'slot_id', (int) $slot['id'])
                ?? $this->lastTime($history['rows'], 'exercise_id', (int) $slot['exercise_id']);
            if ($found !== null) {
                $last[(string) $slot['id']] = [
                    ...$found,
                    'source' => $found['slot_id'] === (int) $slot['id'] ? 'slot' : 'exercise',
                ];
            }
        }

        $bests = [];
        foreach ($exercises as $id => $exercise) {
            $frontier = $history['frontiers'][$id] ?? [];
            if ($frontier !== []) {
                $bests[$exercise['slug']] = array_map(static fn(SetValues $v): array => $v->toArray(), $frontier);
            }
        }

        $open = $this->db->all(
            "SELECT w.*, se.name AS session_name FROM workouts w JOIN program_sessions se ON se.id = w.session_id
             WHERE w.user_id = ? AND w.status = 'open' ORDER BY w.started_at",
            [$userId],
        );

        return [
            'today'     => $today,
            'units'     => $units,
            'week'      => self::weekOf(is_string($program['start_date'] ?? null) ? $program['start_date'] : null, $today),
            'program'   => $program,
            'exercises' => self::keyed(array_combine(
                array_map(static fn(array $e): string => $e['slug'], $exercises),
                array_map(static fn(array $e): array => array_diff_key($e, ['id' => 0]), $exercises),
            )),
            'last'      => self::keyed($last),
            'bests'     => self::keyed($bests),
            'open'      => array_map(fn(array $w): array => $this->workoutOutput($w, $history['best']), $open),
        ];
    }

    /**
     * One of the person's workouts, with its sets.
     *
     * @return array<string, mixed>|null
     */
    public function one(int $userId, string $clientId): ?array
    {
        $this->finishStale($userId);
        $workout = $this->db->one(
            'SELECT w.*, se.name AS session_name FROM workouts w JOIN program_sessions se ON se.id = w.session_id
             WHERE w.client_id = ? AND w.user_id = ?',
            [strtolower($clientId), $userId],
        );
        if ($workout === null) {
            return null;
        }
        $exerciseIds = array_map(
            static fn(array $r): int => (int) $r['exercise_id'],
            $this->db->all('SELECT DISTINCT exercise_id FROM workout_sets WHERE workout_id = ?', [(int) $workout['id']]),
        );
        return $this->workoutOutput($workout, $this->sets($userId, $exerciseIds)['best']);
    }

    /**
     * The person's recent sets of one exercise: the last five workouts with it, newest first,
     * and the one set to show as their best.
     *
     * @return array<string, mixed>
     */
    public function history(int $userId, int $exerciseId): array
    {
        $this->finishStale($userId);
        $exercise = $this->exercises([$exerciseId])[$exerciseId];
        $history = $this->sets($userId, [$exerciseId]);
        $byWorkout = [];
        foreach (array_reverse($history['rows']) as $row) {
            $byWorkout[(int) $row['workout_id']][] = $row;
        }
        $workouts = [];
        foreach (array_slice($byWorkout, 0, self::HISTORY_WORKOUTS, true) as $rows) {
            $first = $rows[0];
            $workouts[] = [
                'id'           => (string) $first['workout_client_id'],
                'date'         => (string) $first['done_on'],
                'session_name' => (string) $first['session_name'],
                'sets'         => array_map(static fn(array $r): array => self::setOutput($r, $history['best']), array_reverse($rows)),
            ];
        }
        $kind = SetKind::from($exercise['kind']);
        $top = Best::top($kind, array_map(static fn(array $r): SetValues => SetValues::fromRow($r), $history['rows']));
        return [
            'exercise' => ['slug' => $exercise['slug'], 'name' => $exercise['name'], 'kind' => $exercise['kind'], 'weight' => $exercise['weight']],
            'workouts' => $workouts,
            'best'     => $top?->toArray(),
        ];
    }

    /**
     * The week of a program a date falls in, 1 to 4, or null before the start or after the end.
     */
    public static function weekOf(?string $startDate, string $date): ?int
    {
        if ($startDate === null || $date < $startDate) {
            return null;
        }
        $days = (int) (new DateTimeImmutable($startDate))->diff(new DateTimeImmutable($date))->days;
        $week = intdiv($days, 7) + 1;
        return $week <= Sync::WEEKS ? $week : null;
    }

    /**
     * The library ids of the program's warm-up machines.
     *
     * @param array<string, mixed> $program
     * @return list<int>
     */
    private function warmUpIds(array $program): array
    {
        $slugs = [];
        foreach (is_array($program['sessions'] ?? null) ? $program['sessions'] : [] as $session) {
            $slug = is_array($session) && is_array($session['warm_up'] ?? null) ? ($session['warm_up']['slug'] ?? null) : null;
            if (is_string($slug)) {
                $slugs[$slug] = true;
            }
        }
        if ($slugs === []) {
            return [];
        }
        $slugs = array_keys($slugs);
        $ids = $this->db->all(
            'SELECT id FROM exercises WHERE slug IN (' . implode(',', array_fill(0, count($slugs), '?')) . ')',
            $slugs,
        );
        return array_map(static fn(array $r): int => (int) $r['id'], $ids);
    }

    /**
     * The exercises with these ids, as the gym screens show them.
     *
     * @param list<int> $ids
     * @return array<int, array{id: int, slug: string, name: string, kind: string, weight: string|null, cues: list<string>, instructions: list<string>}>
     */
    private function exercises(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->db->all(
            'SELECT id, slug, name, category, load_type, equipment, cues, instructions FROM exercises
             WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY name',
            $ids,
        );
        $out = [];
        foreach ($rows as $row) {
            $equipment = self::strings($row['equipment']);
            $kind = SetKind::for((string) $row['load_type'], (string) $row['category'], $equipment);
            $out[(int) $row['id']] = [
                'id'           => (int) $row['id'],
                'slug'         => (string) $row['slug'],
                'name'         => (string) $row['name'],
                'kind'         => $kind->value,
                'weight'       => $kind->weightMeans($equipment),
                'cues'         => self::strings($row['cues']),
                'instructions' => self::strings($row['instructions']),
            ];
        }
        return $out;
    }

    /**
     * Every set the person has logged of these exercises, oldest first, with whether each was a
     * best when it was logged and each exercise's frontier for judging the next one.
     *
     * @param list<int> $exerciseIds
     * @return array{rows: list<array<string, mixed>>, best: array<int, bool>, frontiers: array<int, list<SetValues>>}
     */
    private function sets(int $userId, array $exerciseIds): array
    {
        if ($exerciseIds === []) {
            return ['rows' => [], 'best' => [], 'frontiers' => []];
        }
        $rows = $this->db->all(
            'SELECT s.*, w.client_id AS workout_client_id, w.done_on, w.status AS workout_status, w.started_at,
                    se.name AS session_name, e.load_type, e.category, e.equipment
             FROM workout_sets s
             JOIN workouts w ON w.id = s.workout_id
             JOIN program_sessions se ON se.id = w.session_id
             JOIN exercises e ON e.id = s.exercise_id
             WHERE w.user_id = ? AND s.removed_at IS NULL
               AND s.exercise_id IN (' . implode(',', array_fill(0, count($exerciseIds), '?')) . ')
             ORDER BY s.logged_at, s.id',
            [$userId, ...$exerciseIds],
        );
        $best = [];
        $frontiers = [];
        foreach ($rows as $row) {
            $exerciseId = (int) $row['exercise_id'];
            $kind = SetKind::for((string) $row['load_type'], (string) $row['category'], self::strings($row['equipment']));
            $values = SetValues::fromRow($row);
            $frontier = $frontiers[$exerciseId] ?? [];
            $best[(int) $row['id']] = Best::isBest($kind, $values, $frontier);
            $frontier[] = $values;
            $frontiers[$exerciseId] = Best::frontier($kind, $frontier);
        }
        return ['rows' => $rows, 'best' => $best, 'frontiers' => $frontiers];
    }

    /**
     * The newest finished workout's sets for one slot or exercise, in set order.
     *
     * @param list<array<string, mixed>> $rows oldest first
     * @return array{workout: string, date: string, slot_id: int, sets: list<array<string, mixed>>}|null
     */
    private function lastTime(array $rows, string $column, int $id): ?array
    {
        $workoutId = null;
        $sets = [];
        foreach (array_reverse($rows) as $row) {
            if ((int) $row[$column] !== $id || $row['workout_status'] !== 'finished') {
                continue;
            }
            $workoutId ??= (int) $row['workout_id'];
            if ((int) $row['workout_id'] === $workoutId && ($sets === [] || (int) $sets[0]['slot_id'] === (int) $row['slot_id'])) {
                $sets[] = $row;
            }
        }
        if ($sets === []) {
            return null;
        }
        usort($sets, static fn(array $a, array $b): int => [(int) $a['set_number'], (string) $a['logged_at']] <=> [(int) $b['set_number'], (string) $b['logged_at']]);
        return [
            'workout' => (string) $sets[0]['workout_client_id'],
            'date'    => (string) $sets[0]['done_on'],
            'slot_id' => (int) $sets[0]['slot_id'],
            'sets'    => array_map(static fn(array $r): array => SetValues::fromRow($r)->toArray(), $sets),
        ];
    }

    /**
     * @param array<string, mixed> $workout a workouts row with session_name
     * @param array<int, bool> $best
     * @return array<string, mixed>
     */
    private function workoutOutput(array $workout, array $best): array
    {
        $rows = $this->db->all(
            'SELECT s.*, w.client_id AS workout_client_id FROM workout_sets s JOIN workouts w ON w.id = s.workout_id
             WHERE s.workout_id = ? AND s.removed_at IS NULL ORDER BY s.logged_at, s.id',
            [(int) $workout['id']],
        );
        return [
            'id'            => (string) $workout['client_id'],
            'program_id'    => (int) $workout['program_id'],
            'session_id'    => (int) $workout['session_id'],
            'session_name'  => (string) $workout['session_name'],
            'week'          => (int) $workout['week'],
            'done_on'       => (string) $workout['done_on'],
            'status'        => (string) $workout['status'],
            'auto_finished' => (bool) $workout['auto_finished'],
            'started_at'    => self::iso($workout['started_at']),
            'finished_at'   => self::iso($workout['finished_at']),
            'note'          => $workout['note'],
            'sets'          => array_map(static fn(array $r): array => self::setOutput($r, $best), $rows),
        ];
    }

    /**
     * @param array<string, mixed> $row a workout_sets row with workout_client_id
     * @param array<int, bool> $best
     * @return array<string, mixed>
     */
    private static function setOutput(array $row, array $best): array
    {
        return [
            'id'        => (string) $row['client_id'],
            'workout'   => (string) $row['workout_client_id'],
            'slot_id'   => (int) $row['slot_id'],
            'set'       => (int) $row['set_number'],
            ...SetValues::fromRow($row)->toArray(),
            'logged_at' => self::iso($row['logged_at']),
            'best'      => $best[(int) $row['id']] ?? false,
        ];
    }

    private static function iso(mixed $sql): ?string
    {
        return $sql === null ? null : str_replace(' ', 'T', (string) $sql) . 'Z';
    }

    /** @return list<string> */
    private static function strings(mixed $json): array
    {
        $value = json_decode((string) $json, true);
        return is_array($value) ? array_values(array_map('strval', $value)) : [];
    }

    /**
     * An object in JSON even when empty.
     *
     * @param array<string, mixed> $map
     * @return array<string, mixed>|\stdClass
     */
    private static function keyed(array $map): array|\stdClass
    {
        return $map === [] ? new \stdClass() : $map;
    }
}
