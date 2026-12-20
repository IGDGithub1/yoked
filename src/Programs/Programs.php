<?php

declare(strict_types=1);

namespace Yoked\Programs;

use DateTimeImmutable;
use DateTimeZone;
use Yoked\Clock;
use Yoked\Db\Db;
use Yoked\Exercises\Category;
use Yoked\Exercises\Equipment;
use Yoked\Exercises\LoadType;
use Yoked\Exercises\Muscle;
use Yoked\Exercises\Pattern;
use Yoked\Quiz\DayRule;
use Yoked\Quiz\Experience;
use Yoked\Quiz\Goal;
use Yoked\Quiz\Questions;
use Yoked\Quiz\Weekday;

/**
 * Programs: made, saved, read and started.
 *
 * A program is a week of sessions; the four weeks are worked out from it when it is read, by
 * the scheme for the experience it was made for.
 */
final class Programs
{
    /** A program still generating after this long is taken to have died with its request. */
    public const int TIMEOUT_SECONDS = 900;

    private const array MESSAGES = [
        'too_few_exercises' => 'There are too few exercises for your equipment and exclusions. Tick more equipment or remove some exclusions, then try again.',
        'unavailable'       => 'Your coach could not be reached. Try again in a few minutes.',
        'timed_out'         => 'Making your program took too long. Try again.',
    ];
    private const string FAILED = 'We could not make a program from these answers. Try again, or change an answer.';
    private const string REVISION_FAILED = 'We could not revise your program from that note. Try again, or say it differently.';

    public function __construct(
        private readonly Db $db,
        private readonly Clock $clock,
    ) {
    }

    /**
     * A new program, generating, made from $answers (or revising $revisesId with $note).
     *
     * @param array<string, mixed> $answers
     */
    public function create(int $userId, array $answers, ?int $revisesId = null, ?string $note = null): int
    {
        return $this->db->insert(
            "INSERT INTO programs (user_id, status, answers, quiz_version, revises_id, revision_note, prompt_version, created_at, updated_at)
             VALUES (?, 'generating', ?, ?, ?, ?, ?, ?, ?)",
            [
                $userId,
                json_encode($answers, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                Questions::VERSION,
                $revisesId,
                $note,
                Prompt::VERSION,
                $this->clock->sql(),
                $this->clock->sql(),
            ],
        );
    }

    /** @return array<string, mixed>|null the program row */
    public function find(int $id): ?array
    {
        $this->expire();
        return $this->db->one('SELECT * FROM programs WHERE id = ?', [$id]);
    }

    /** The user's program that is being made right now, if there is one. */
    public function generating(int $userId): ?int
    {
        $this->expire();
        $id = $this->db->value("SELECT id FROM programs WHERE user_id = ? AND status = 'generating' ORDER BY id DESC LIMIT 1", [$userId]);
        return $id === null ? null : (int) $id;
    }

    /**
     * What the person sees: their newest program that is being made, a draft or active, and the
     * newest failure if it came after that one.
     *
     * @return array{program: array<string, mixed>|null, failure: array{code: string, message: string, revision: bool}|null}
     */
    public function current(int $userId): array
    {
        $this->expire();
        $latest = $this->db->one(
            "SELECT id FROM programs WHERE user_id = ? AND status IN ('generating', 'draft', 'active') ORDER BY id DESC LIMIT 1",
            [$userId],
        );
        $latestId = $latest === null ? 0 : (int) $latest['id'];
        $failed = $this->db->one(
            "SELECT id, failure, revises_id FROM programs WHERE user_id = ? AND status = 'failed' AND id > ? ORDER BY id DESC LIMIT 1",
            [$userId, $latestId],
        );
        return [
            'program' => $latest === null ? null : $this->output($latestId),
            'failure' => $failed === null ? null : self::failure((string) $failed['failure'], $failed['revises_id'] !== null),
        ];
    }

    /**
     * Save a checked draft: put its sessions on days, store them, and retire older drafts.
     * Returns false, saving nothing, if the program is no longer generating (it timed out).
     *
     * @param array<string, Candidate> $candidates
     */
    public function saveDraft(int $programId, Draft $draft, Brief $brief, array $candidates): bool
    {
        return $this->db->tx(function () use ($programId, $draft, $brief, $candidates): bool {
            $row = $this->db->one('SELECT user_id, status FROM programs WHERE id = ? FOR UPDATE', [$programId]);
            if ($row === null || $row['status'] !== 'generating') {
                return false;
            }

            $days = Schedule::trainingDays(count($draft->sessions), $brief->preferredDays, $brief->dayRule);
            $groups = array_map(static function (DraftSession $session) use ($candidates): array {
                $groups = [];
                if ($session->isCardio()) {
                    return [];
                }
                foreach ($session->slots as $slot) {
                    $candidate = $candidates[$slot->exercise];
                    $group = $candidate->isCardio() ? null : $candidate->primaryGroup();
                    if ($group !== null) {
                        $groups[$group->value] = $group->value;
                    }
                }
                return array_values($groups);
            }, $draft->sessions);
            $assigned = Schedule::assign($days, $groups);
            // Easy sessions and the bonus: on the picked days left over with "only", otherwise
            // on any day left over, picked days first.
            $picked = array_map(static fn(Weekday $d): int => $d->iso(), $brief->preferredDays);
            $allowed = $brief->dayRule === DayRule::Only ? Schedule::available($brief->preferredDays) : range(1, 7);
            $cardioDays = Schedule::cardioDays(count($draft->cardioSessions), $days, $allowed, $picked);
            $bonusDay = $draft->bonus === null ? null : Schedule::bonusDay($days, [...$days, ...$cardioDays], $picked);

            /** @var list<array{session: DraftSession, weekday: int, optional: bool, week: int|null}> $all */
            $all = [];
            foreach ($draft->sessions as $i => $session) {
                $all[] = ['session' => $session, 'weekday' => $assigned[$i], 'optional' => false, 'week' => null];
            }
            foreach ($draft->cardioSessions as $i => $session) {
                // The validator allows no more easy sessions than there are free days, so every
                // one has a day. Never put one on a day the rule does not allow.
                if (isset($cardioDays[$i])) {
                    $all[] = ['session' => $session, 'weekday' => $cardioDays[$i], 'optional' => true, 'week' => null];
                }
            }
            if ($draft->bonus !== null && $bonusDay !== null) {
                $all[] = ['session' => $draft->bonus, 'weekday' => $bonusDay, 'optional' => true, 'week' => WeekScheme::hardest($brief->experience)];
            }
            $order = static fn(array $e): array => [$e['optional'], $e['week'] !== null, $e['weekday']];
            usort($all, static fn(array $a, array $b): int => $order($a) <=> $order($b));
            // Letters in order: the training days by day, then easy sessions, then the bonus.
            foreach ($all as $i => $entry) {
                $all[$i]['code'] = chr(ord('A') + $i);
            }
            usort($all, static fn(array $a, array $b): int => $a['weekday'] <=> $b['weekday']);

            foreach ($all as $position => $entry) {
                $session = $entry['session'];
                $sessionId = $this->db->insert(
                    'INSERT INTO program_sessions (program_id, position, code, kind, optional, only_week, name, focus, weekday)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $programId,
                        $position + 1,
                        $entry['code'],
                        $session->isCardio() ? 'cardio' : 'training',
                        $entry['optional'] ? 1 : 0,
                        $entry['week'],
                        trim($session->name),
                        trim($session->focus),
                        $entry['weekday'],
                    ],
                );
                foreach ($session->slots as $j => $slot) {
                    $candidate = $candidates[$slot->exercise];
                    $this->db->insert(
                        'INSERT INTO program_slots (session_id, position, exercise_id, sets, target_unit, target_min, target_max, rir,
                            rest_seconds, superset, note, reason)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [
                            $sessionId,
                            $j + 1,
                            $candidate->id,
                            $slot->sets,
                            $candidate->unit()->value,
                            $slot->targetMin,
                            $slot->targetMax,
                            $slot->rir,
                            $slot->rest,
                            $slot->superset,
                            $slot->note,
                            $slot->reason,
                        ],
                    );
                }
            }

            $now = $this->clock->sql();
            $this->db->run(
                "UPDATE programs SET status = 'draft', rationale = ?, finished_at = ?, updated_at = ? WHERE id = ?",
                [trim($draft->rationale), $now, $now, $programId],
            );
            $this->db->run(
                "UPDATE programs SET status = 'archived', updated_at = ? WHERE user_id = ? AND status = 'draft' AND id <> ?",
                [$now, (int) $row['user_id'], $programId],
            );
            return true;
        });
    }

    /** Mark a program that could not be made. $code is one word; $detail is for the logs. */
    public function fail(int $programId, string $code, string $detail): void
    {
        $now = $this->clock->sql();
        $this->db->run(
            "UPDATE programs SET status = 'failed', failure = ?, error = ?, finished_at = ?, updated_at = ?
             WHERE id = ? AND status = 'generating'",
            [$code, mb_substr($detail, 0, 60000), $now, $now, $programId],
        );
    }

    /** Start a draft on $startDate (a Monday). Any active program and other drafts are archived. */
    public function start(int $programId, string $startDate): void
    {
        $this->db->tx(function () use ($programId, $startDate): void {
            $row = $this->db->one('SELECT user_id FROM programs WHERE id = ? FOR UPDATE', [$programId]);
            if ($row === null) {
                return;
            }
            $now = $this->clock->sql();
            $this->db->run(
                "UPDATE programs SET status = 'archived', updated_at = ? WHERE user_id = ? AND status IN ('active', 'draft') AND id <> ?",
                [$now, (int) $row['user_id'], $programId],
            );
            $this->db->run(
                "UPDATE programs SET status = 'active', start_date = ?, started_at = ?, updated_at = ? WHERE id = ?",
                [$startDate, $now, $now, $programId],
            );
        });
    }

    /**
     * Run a program again: a copy with the same sessions and exercises, and new slot ids, started
     * on $startDate. The program it copies is archived; its logs stay with its own slots, and
     * "last time" finds them through the exercise. Returns the new program's id.
     */
    public function repeat(int $programId, string $startDate): int
    {
        $old = $this->db->one('SELECT user_id FROM programs WHERE id = ?', [$programId]);
        if ($old === null) {
            throw new \LogicException("No program {$programId}.");
        }
        return $this->copy($programId, (int) $old['user_id'], $startDate);
    }

    /**
     * Copy a program to $userId, with new session and slot ids, and start it on $startDate. Any
     * program of theirs that was active is archived. Returns the copy's id.
     */
    public function copy(int $programId, int $userId, string $startDate): int
    {
        return $this->db->tx(function () use ($programId, $userId, $startDate): int {
            $old = $this->db->one('SELECT * FROM programs WHERE id = ? FOR UPDATE', [$programId]);
            if ($old === null) {
                throw new \LogicException("No program {$programId}.");
            }
            $now = $this->clock->sql();
            $id = $this->db->insert(
                "INSERT INTO programs (user_id, status, answers, quiz_version, prompt_version, rationale, created_at, finished_at, updated_at)
                 VALUES (?, 'draft', ?, ?, ?, ?, ?, ?, ?)",
                [$userId, (string) $old['answers'], (int) $old['quiz_version'], (string) $old['prompt_version'],
                    $old['rationale'], $now, $now, $now],
            );
            $sessions = $this->db->all('SELECT * FROM program_sessions WHERE program_id = ? ORDER BY position', [$programId]);
            foreach ($sessions as $session) {
                $sessionId = $this->db->insert(
                    'INSERT INTO program_sessions (program_id, position, code, kind, optional, only_week, name, focus, weekday)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, $session['position'], $session['code'], $session['kind'], $session['optional'], $session['only_week'],
                        $session['name'], $session['focus'], $session['weekday']],
                );
                $this->db->run(
                    'INSERT INTO program_slots (session_id, position, exercise_id, sets, target_unit, target_min, target_max, rir,
                        rest_seconds, superset, note, reason)
                     SELECT ?, position, exercise_id, sets, target_unit, target_min, target_max, rir, rest_seconds, superset, note, reason
                     FROM program_slots WHERE session_id = ? ORDER BY position',
                    [$sessionId, (int) $session['id']],
                );
            }
            $this->start($id, $startDate);
            return $id;
        });
    }

    /**
     * Whether a started program's four weeks are over, in the person's time zone.
     *
     * @param array<string, mixed> $program the programs row
     */
    public function isOver(array $program, string $timezone): bool
    {
        if ($program['start_date'] === null) {
            return false;
        }
        $today = $this->clock->now()->setTimezone(new DateTimeZone($timezone))->format('Y-m-d');
        $end = (new DateTimeImmutable((string) $program['start_date']))->modify('+' . (7 * WeekScheme::WEEKS) . ' days');
        return $today >= $end->format('Y-m-d');
    }

    /**
     * The Monday a program starting "this" or "next" week begins on, in the person's time zone.
     */
    public function startDate(string $week, string $timezone): string
    {
        $today = $this->clock->now()->setTimezone(new DateTimeZone($timezone));
        $monday = $today->modify('monday this week');
        return ($week === 'next' ? $monday->modify('+7 days') : $monday)->format('Y-m-d');
    }

    /**
     * A saved program as Claude would have written it, for a revision.
     */
    public function draftOf(int $programId): ?Draft
    {
        $program = $this->db->one('SELECT rationale FROM programs WHERE id = ?', [$programId]);
        if ($program === null) {
            return null;
        }
        $sessions = [];
        $easy = [];
        $bonus = null;
        foreach ($this->sessions($programId) as $session) {
            $slots = array_map(static fn(array $s): DraftSlot => new DraftSlot(
                (string) $s['slug'],
                (int) $s['sets'],
                (int) $s['target_min'],
                (int) $s['target_max'],
                $s['rir'] === null ? null : (int) $s['rir'],
                (int) $s['rest_seconds'],
                $s['superset'] === null ? null : (string) $s['superset'],
                $s['note'] === null ? null : (string) $s['note'],
                (string) $s['reason'],
            ), $session['slots']);
            $kind = $session['kind'] === 'cardio' ? DraftSession::CARDIO : DraftSession::LIFTING;
            $draft = new DraftSession($session['name'], $session['focus'], $slots, $kind);
            if ($session['only_week'] !== null) {
                $bonus = $draft;
            } elseif ($session['optional']) {
                $easy[] = $draft;
            } else {
                $sessions[] = $draft;
            }
        }
        return new Draft((string) $program['rationale'], $sessions, $easy, $bonus);
    }

    /**
     * A program as the API returns it.
     *
     * @return array<string, mixed>
     */
    public function output(int $programId): array
    {
        $row = $this->db->one('SELECT * FROM programs WHERE id = ?', [$programId]);
        if ($row === null) {
            return [];
        }
        $answers = json_decode((string) $row['answers'], true);
        $answers = is_array($answers) ? $answers : [];
        $experience = Experience::tryFrom((string) ($answers['experience'] ?? '')) ?? Experience::Beginner;
        $goal = Goal::tryFrom((string) ($answers['goal'] ?? ''));
        $start = $row['start_date'] === null ? null : new DateTimeImmutable((string) $row['start_date'], new DateTimeZone('UTC'));
        $have = self::known($answers['equipment'] ?? null);
        $machines = $this->warmUpMachines();

        $sessions = [];
        /** @var array<int, array{category: Category, pattern: Pattern, load: LoadType, equipment: list<Equipment>}> $kinds */
        $kinds = [];
        foreach ($this->sessions($programId) as $session) {
            $estimate = [];
            $slots = [];
            foreach ($session['slots'] as $s) {
                $unit = Unit::from((string) $s['target_unit']);
                $kinds[(int) $s['id']] = [
                    'category'  => Category::from((string) $s['category']),
                    'pattern'   => Pattern::from((string) $s['pattern']),
                    'load'      => LoadType::from((string) $s['load_type']),
                    'equipment' => self::equipment((string) $s['equipment']),
                ];
                $estimate[] = [
                    'sets'     => (int) $s['sets'],
                    'unit'     => $unit,
                    'max'      => (int) $s['target_max'],
                    'rest'     => (int) $s['rest_seconds'],
                    'superset' => $s['superset'] === null ? null : (string) $s['superset'],
                ];
                $slots[] = [
                    'id'           => (int) $s['id'],
                    'position'     => (int) $s['position'],
                    'exercise'     => [
                        'slug'     => (string) $s['slug'],
                        'name'     => (string) $s['exercise_name'],
                        'category' => (string) $s['category'],
                    ],
                    'sets'         => (int) $s['sets'],
                    'target'       => ['unit' => $unit->value, 'min' => (int) $s['target_min'], 'max' => (int) $s['target_max']],
                    'rir'          => $s['rir'] === null ? null : (int) $s['rir'],
                    'rest_seconds' => (int) $s['rest_seconds'],
                    'superset'     => $s['superset'],
                    'note'         => $s['note'],
                    'reason'       => (string) $s['reason'],
                ];
            }
            // Easy cardio is its own warm-up; everything else gets one, a cardio bonus included.
            $easy = $session['kind'] === 'cardio' && $session['optional'] && $session['only_week'] === null;
            $machine = $easy ? null : WarmUp::machine($have, $session['kind'] === 'cardio', array_map(
                static fn(array $s): array => [
                    'slug'   => (string) $s['slug'],
                    // A finisher such as rope jumping says nothing about what the day trains.
                    'muscle' => $s['category'] === 'cardio' ? null : Muscle::tryFrom((string) $s['primary_muscle']),
                ],
                $session['slots'],
            ));
            $sessions[] = [
                'id'        => $session['id'],
                'code'      => $session['code'],
                'kind'      => $session['kind'],
                'optional'  => $session['optional'],
                'only_week' => $session['only_week'],
                'name'      => $session['name'],
                'focus'     => $session['focus'],
                'weekday'   => $session['weekday'],
                'minutes'   => Estimate::minutes(Estimate::seconds($estimate, warmUp: !$easy)),
                // The machine for the warm-up; null for easy cardio (none) or with no machine (a brisk walk).
                'warm_up'   => $machine !== null && isset($machines[$machine]) ? ['slug' => $machine, 'name' => $machines[$machine]] : null,
                'slots'     => $slots,
            ];
        }

        $workouts = $this->workouts($programId);
        $weeks = [];
        if ($sessions !== []) {
            foreach (WeekScheme::for($experience) as $week) {
                $monday = $start?->modify('+' . (($week->number - 1) * 7) . ' days');
                $targets = [];
                foreach ($sessions as $session) {
                    $cardioDay = $session['kind'] === 'cardio' && !$session['optional'];
                    foreach ($session['slots'] as $slot) {
                        $target = $slot['target'];
                        // Optional sessions are the same every week (the bonus has only its one week).
                        $planned = match (true) {
                            $cardioDay => $week->cardio($slot['sets'], Unit::from($target['unit']), $target['min'], $target['max']),
                            $session['optional'] => ['sets' => $slot['sets'], 'min' => $target['min'], 'max' => $target['max']],
                            default => ['sets' => $week->sets($slot['sets']), 'min' => $target['min'], 'max' => $target['max']],
                        };
                        $kind = $kinds[$slot['id']];
                        $targets[] = [
                            'slot_id' => $slot['id'],
                            ...$planned,
                            'rir'     => Effort::rir($slot['rir'], $week, $kind['equipment']),
                            // The last set goes to failure (machines and cables; see Effort).
                            'all_out' => Effort::lastSetAllOut($goal, $week, $slot['rir'], $kind['category'], $kind['pattern'], $kind['load'], $kind['equipment']),
                        ];
                    }
                }
                // The bonus session is in its one week only.
                $thisWeek = array_filter($sessions, static fn(array $s): bool => $s['only_week'] === null || $s['only_week'] === $week->number);
                $weeks[] = [
                    'number'      => $week->number,
                    'label'       => $week->label,
                    'note'        => $week->note,
                    'cardio_note' => $week->cardioNote,
                    'deload'      => $week->deload,
                    'starts_on'   => $monday?->format('Y-m-d'),
                    'days'        => array_values(array_map(static fn(array $s): array => [
                        'session_id' => $s['id'],
                        'date'       => $monday?->modify('+' . ($s['weekday'] - 1) . ' days')->format('Y-m-d'),
                        'workout'    => $workouts[$s['id']][$week->number] ?? null,
                    ], $thisWeek)),
                    'targets'     => $targets,
                ];
            }
        }

        return [
            'id'            => (int) $row['id'],
            'status'        => (string) $row['status'],
            'rationale'     => $row['rationale'],
            'revises_id'    => $row['revises_id'] === null ? null : (int) $row['revises_id'],
            'revision_note' => $row['revision_note'],
            'start_date'    => $row['start_date'],
            'created_at'    => self::iso($row['created_at']),
            'finished_at'   => self::iso($row['finished_at']),
            'started_at'    => self::iso($row['started_at']),
            'answers'       => $answers === [] ? new \stdClass() : $answers,
            'failure'       => $row['status'] === 'failed'
                ? self::failure((string) $row['failure'], $row['revises_id'] !== null)
                : null,
            'sessions'      => $sessions,
            'weeks'         => $weeks,
        ];
    }

    /** @return array{code: string, message: string, revision: bool} */
    public static function failure(string $code, bool $revision): array
    {
        return [
            'code'     => $code,
            'message'  => self::MESSAGES[$code] ?? ($revision ? self::REVISION_FAILED : self::FAILED),
            'revision' => $revision,
        ];
    }

    /**
     * Sessions in order, each with its slots and their exercises.
     *
     * @return list<array{id: int, code: string, kind: string, optional: bool, only_week: int|null, name: string, focus: string, weekday: int, slots: list<array<string, mixed>>}>
     */
    private function sessions(int $programId): array
    {
        $sessions = $this->db->all('SELECT * FROM program_sessions WHERE program_id = ? ORDER BY position', [$programId]);
        $slots = $this->db->all(
            'SELECT sl.*, e.slug, e.name AS exercise_name, e.category, e.pattern, e.load_type, e.equipment, e.primary_muscle
             FROM program_slots sl
             JOIN program_sessions se ON se.id = sl.session_id
             JOIN exercises e ON e.id = sl.exercise_id
             WHERE se.program_id = ?
             ORDER BY se.position, sl.position',
            [$programId],
        );
        $bySession = [];
        foreach ($slots as $slot) {
            $bySession[(int) $slot['session_id']][] = $slot;
        }
        return array_map(static fn(array $s): array => [
            'id'        => (int) $s['id'],
            'code'      => (string) $s['code'],
            'kind'      => (string) $s['kind'],
            'optional'  => (bool) $s['optional'],
            'only_week' => $s['only_week'] === null ? null : (int) $s['only_week'],
            'name'      => (string) $s['name'],
            'focus'     => (string) $s['focus'],
            'weekday'   => (int) $s['weekday'],
            'slots'     => $bySession[(int) $s['id']] ?? [],
        ], $sessions);
    }

    /**
     * The warm-up machines' names, by slug, as the library has them.
     *
     * @return array<string, string>
     */
    private function warmUpMachines(): array
    {
        $slugs = array_keys(WarmUp::MACHINES);
        $rows = $this->db->all(
            'SELECT slug, name FROM exercises WHERE slug IN (' . implode(',', array_fill(0, count($slugs), '?')) . ')',
            $slugs,
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['slug']] = (string) $row['name'];
        }
        return $out;
    }

    /**
     * An exercise's equipment from its JSON column.
     *
     * @return list<Equipment>
     */
    private static function equipment(string $json): array
    {
        return self::known(json_decode($json, true));
    }

    /**
     * Equipment from a list of values, such as the answers'. Anything the app no longer knows is left out.
     *
     * @return list<Equipment>
     */
    private static function known(mixed $values): array
    {
        if (!is_array($values)) {
            return [];
        }
        $out = [];
        foreach ($values as $value) {
            $item = is_string($value) ? Equipment::tryFrom($value) : null;
            if ($item !== null) {
                $out[] = $item;
            }
        }
        return $out;
    }

    /**
     * The workout to show for each session in each week: one being done, otherwise the newest
     * finished. (Two phones working offline could each have started one.) With its times and how
     * many sets it has, for the Today card.
     *
     * @return array<int, array<int, array{id: string, status: string, done_on: string, started_at: string|null, finished_at: string|null, sets: int}>>
     */
    private function workouts(int $programId): array
    {
        $rows = $this->db->all(
            "SELECT w.client_id, w.session_id, w.week, w.status, w.done_on, w.started_at, w.finished_at,
                    (SELECT COUNT(*) FROM workout_sets s WHERE s.workout_id = w.id AND s.removed_at IS NULL) AS sets
             FROM workouts w WHERE w.program_id = ?
             ORDER BY w.status = 'open', w.done_on, w.started_at",
            [$programId],
        );
        $out = [];
        foreach ($rows as $row) {
            // Later rows win: open ones come last, then the newest.
            $out[(int) $row['session_id']][(int) $row['week']] = [
                'id'          => (string) $row['client_id'],
                'status'      => (string) $row['status'],
                'done_on'     => (string) $row['done_on'],
                'started_at'  => self::iso($row['started_at']),
                'finished_at' => self::iso($row['finished_at']),
                'sets'        => (int) $row['sets'],
            ];
        }
        return $out;
    }

    /** Programs left generating past the timeout have failed. */
    private function expire(): void
    {
        $now = $this->clock->sql();
        $this->db->run(
            "UPDATE programs SET status = 'failed', failure = 'timed_out', finished_at = ?, updated_at = ?
             WHERE status = 'generating' AND created_at < ?",
            [$now, $now, $this->clock->sql(-self::TIMEOUT_SECONDS)],
        );
    }

    private static function iso(mixed $sql): ?string
    {
        return $sql === null ? null : str_replace(' ', 'T', (string) $sql) . 'Z';
    }
}
