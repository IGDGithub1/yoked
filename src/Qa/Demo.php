<?php

declare(strict_types=1);

namespace Yoked\Qa;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use Yoked\Clock;
use Yoked\Db\Db;
use Yoked\Programs\Programs;
use Yoked\Programs\WeekScheme;
use Yoked\Workouts\Band;
use Yoked\Workouts\SetKind;
use Yoked\Workouts\Sync;

/**
 * The preview on dev: a demo account with a copy of someone's program, already under way, so
 * the gym screens can be tried before the program's own start date. QaRoutes registers it on
 * dev only.
 *
 * The demo account is the person's email with "+demo" ("sam+demo@example.com"), with their
 * password, name, units and time zone. Making it again replaces its program and everything
 * logged. The sets it logs for past weeks are made up: plausible numbers that rise a little each
 * week, so "last time" and "best yet" have something to show. On a day the program rests, the
 * copy's days move round the week so that one falls today (see trainToday()).
 */
final class Demo
{
    /** Where the copy starts: this week, last week (week 1 logged), or four weeks ago (all logged). */
    public const array STAGES = ['week1' => 0, 'week2' => 1, 'finished' => 4];

    private const string SUFFIX = '+demo';
    private const string NAME_SUFFIX = ' (demo)';

    public function __construct(
        private readonly Db $db,
        private readonly Programs $programs,
        private readonly Sync $sync,
        private readonly Clock $clock,
    ) {
    }

    /** The demo account's email for $email. A demo account's own email is its own. */
    public static function emailFor(string $email): string
    {
        if (self::isDemo($email)) {
            return $email;
        }
        [$local, $domain] = explode('@', $email, 2) + [1 => ''];
        return $local . self::SUFFIX . '@' . $domain;
    }

    public static function isDemo(string $email): bool
    {
        return str_ends_with(explode('@', $email, 2)[0], self::SUFFIX);
    }

    /** The email of the account a demo account belongs to. */
    public static function ownerEmail(string $email): string
    {
        if (!self::isDemo($email)) {
            return $email;
        }
        [$local, $domain] = explode('@', $email, 2) + [1 => ''];
        return substr($local, 0, -strlen(self::SUFFIX)) . '@' . $domain;
    }

    /**
     * Make or reset the demo account for $user with a copy of $programId, at $stage (a key of
     * STAGES). Returns the demo account's id.
     *
     * @param array<string, mixed> $user the person's own users row, never a demo account's
     */
    public function make(array $user, int $programId, string $stage): int
    {
        $weeksDone = self::STAGES[$stage] ?? throw new LogicException("No stage {$stage}.");
        if (self::isDemo((string) $user['email'])) {
            throw new LogicException('A demo account is made from its owner, not from itself.');
        }
        $timezone = (string) $user['timezone'];
        $demoId = $this->account($user);

        $monday = $this->programs->startDate('this', $timezone);
        $start = (new DateTimeImmutable($monday))->modify('-' . (7 * $weeksDone) . ' days')->format('Y-m-d');
        $copy = $this->programs->copy($programId, $demoId, $start);
        // A fresh start: the demo's earlier programs go, and their workouts with them.
        $this->db->run('DELETE FROM programs WHERE user_id = ? AND id <> ?', [$demoId, $copy]);
        if ($weeksDone < WeekScheme::WEEKS) {
            $this->trainToday($copy, $timezone);
        }

        $this->logWeeks($demoId, $copy, $weeksDone, (string) $user['units'], $timezone);
        return $demoId;
    }

    /**
     * On a day the program rests, move every session of the copy round the week by the same
     * number of days, so that its first training day falls today: the Today card then has a
     * session to show. The order of the days and the gaps between them stay as they are.
     * Positions follow the days, as they do in a generated program.
     */
    private function trainToday(int $programId, string $timezone): void
    {
        $today = (int) $this->clock->now()->setTimezone(new DateTimeZone($timezone))->format('N');
        $sessions = $this->db->all('SELECT id, weekday, optional FROM program_sessions WHERE program_id = ? ORDER BY position', [$programId]);
        $training = array_map(
            static fn(array $s): int => (int) $s['weekday'],
            array_values(array_filter($sessions, static fn(array $s): bool => !(bool) $s['optional'])),
        );
        if ($training === [] || in_array($today, $training, true)) {
            return;
        }
        $shift = ($today - $training[0] + 7) % 7;
        $days = [];
        foreach ($sessions as $s) {
            $days[(int) $s['id']] = ((int) $s['weekday'] - 1 + $shift) % 7 + 1;
        }
        asort($days);
        // Out of the way first: (program_id, position) is unique.
        $this->db->run('UPDATE program_sessions SET position = position + 100 WHERE program_id = ?', [$programId]);
        $position = 0;
        foreach ($days as $id => $weekday) {
            $this->db->run('UPDATE program_sessions SET weekday = ?, position = ? WHERE id = ?', [$weekday, ++$position, $id]);
        }
    }

    /** @param array<string, mixed> $user */
    private function account(array $user): int
    {
        $email = (string) $user['email'];
        $source = $this->db->one('SELECT password_hash FROM users WHERE id = ?', [(int) $user['id']]);
        if ($source === null) {
            throw new LogicException('No such user.');
        }
        $name = mb_substr((string) $user['display_name'], 0, 80 - mb_strlen(self::NAME_SUFFIX)) . self::NAME_SUFFIX;
        $values = [$name, (string) $source['password_hash'], (string) $user['units'], (string) $user['timezone']];
        $demo = $this->db->one('SELECT id FROM users WHERE email = ?', [self::emailFor($email)]);
        if ($demo !== null) {
            $demoId = (int) $demo['id'];
            $this->db->run(
                "UPDATE users SET display_name = ?, password_hash = ?, units = ?, timezone = ?, status = 'active' WHERE id = ?",
                [...$values, $demoId],
            );
        } else {
            $demoId = $this->db->insert(
                'INSERT INTO users (email, display_name, password_hash, units, timezone) VALUES (?, ?, ?, ?, ?)',
                [self::emailFor($email), ...$values],
            );
        }
        // The quiz answers too: without them the app would open at the quiz.
        $this->db->run('DELETE FROM quiz_answers WHERE user_id = ?', [$demoId]);
        $this->db->run(
            'INSERT INTO quiz_answers (user_id, version, answers) SELECT ?, version, answers FROM quiz_answers WHERE user_id = ?',
            [$demoId, (int) $user['id']],
        );
        // And the profile, with the weights it reads the weight now from.
        $this->db->run('DELETE FROM profile_answers WHERE user_id = ?', [$demoId]);
        $this->db->run(
            'INSERT INTO profile_answers (user_id, version, answers) SELECT ?, version, answers FROM profile_answers WHERE user_id = ?',
            [$demoId, (int) $user['id']],
        );
        $this->db->run('DELETE FROM body_weights WHERE user_id = ?', [$demoId]);
        $this->db->run(
            'INSERT INTO body_weights (user_id, on_date, kg, changed_at) SELECT ?, on_date, kg, changed_at FROM body_weights WHERE user_id = ?',
            [$demoId, (int) $user['id']],
        );
        return $demoId;
    }

    /** Log every required session of the first $weeks weeks, on its planned day, and finish it. */
    private function logWeeks(int $userId, int $programId, int $weeks, string $units, string $timezone): void
    {
        if ($weeks === 0) {
            return;
        }
        $program = $this->programs->output($programId);
        $kinds = [];
        foreach ($this->db->all(
            'SELECT sl.id, e.load_type, e.category, e.equipment
             FROM program_slots sl
             JOIN program_sessions se ON se.id = sl.session_id
             JOIN exercises e ON e.id = sl.exercise_id
             WHERE se.program_id = ?',
            [$programId],
        ) as $row) {
            $equipment = json_decode((string) $row['equipment'], true);
            $equipment = is_array($equipment) ? array_values(array_map('strval', $equipment)) : [];
            $kind = SetKind::for((string) $row['load_type'], (string) $row['category'], $equipment);
            $kinds[(int) $row['id']] = [$kind, $kind->weightMeans($equipment)];
        }
        $sessions = [];
        foreach ($program['sessions'] as $session) {
            $sessions[$session['id']] = $session;
        }

        $changes = [];
        foreach (array_slice($program['weeks'], 0, $weeks) as $w => $week) {
            $targets = [];
            foreach ($week['targets'] as $t) {
                $targets[$t['slot_id']] = $t;
            }
            foreach ($week['days'] as $day) {
                $session = $sessions[$day['session_id']];
                if ($session['optional']) {
                    continue;
                }
                // Six in the evening, the person's time, then three minutes a set.
                $time = new DateTimeImmutable($day['date'] . ' 18:00', new DateTimeZone($timezone));
                $at = static fn(int $minutes): string => $time->modify("+{$minutes} minutes")
                    ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
                $workout = self::uuid();
                $changes[] = ['type' => 'start', 'id' => $workout, 'at' => $at(0), 'session_id' => $session['id'],
                    'week' => $week['number'], 'date' => $day['date']];
                $minutes = 0;
                foreach ($session['slots'] as $slot) {
                    [$kind, $means] = $kinds[$slot['id']];
                    $target = $targets[$slot['id']];
                    for ($n = 1; $n <= $target['sets']; $n++) {
                        $minutes += 3;
                        $changes[] = ['type' => 'set', 'id' => self::uuid(), 'at' => $at($minutes), 'workout' => $workout,
                            'slot_id' => $slot['id'], 'set' => $n, 'logged_at' => $at($minutes),
                            ...self::values($kind, $means, $target, $slot['target']['unit'], $n, $w, $units)];
                    }
                }
                $changes[] = ['type' => 'finish', 'id' => $workout, 'at' => $at($minutes + 2), 'note' => null];
            }
        }

        foreach ($this->sync->apply($userId, $changes) as $result) {
            if ($result['status'] !== 'saved') {
                throw new LogicException('A made-up set was refused: ' . ($result['error'] ?? ''));
            }
        }
    }

    /**
     * Made-up numbers for set $n of week $w (from 0): weights by what they mean, rising a step a
     * week; reps from the top of the range, one fewer each set.
     *
     * @param array{sets: int, min: int, max: int} $target
     * @return array<string, int|float|string|null>
     */
    private static function values(SetKind $kind, ?string $means, array $target, string $unit, int $n, int $w, string $units): array
    {
        $lb = $units !== 'metric';
        $step = $lb ? 5 : 2.5;
        $base = match ($means) {
            'total' => $lb ? 65 : 30,
            'plates_added' => $lb ? 45 : 20,
            'one_dumbbell' => $lb ? 20 : 10,
            'one_kettlebell' => $lb ? 25 : 12,
            'per_hand' => $lb ? 30 : 14,
            'ball' => $lb ? 10 : 5,
            'help' => $lb ? 60 : 25,
            default => $lb ? 50 : 22.5,
        };
        $weight = $means === 'help' ? max($step, $base - $w * $step) : $base + $w * $step;
        $band = $kind === SetKind::AssistBand
            ? ($w < 2 ? Band::Heavy : Band::Medium)
            : ($w < 2 ? Band::Medium : Band::Heavy);
        $reps = $unit === 'reps' ? max($target['min'], min($target['max'], $target['max'] - $n + $w)) : 10;
        $seconds = $unit === 'seconds' ? min($target['max'], $target['min'] + 5 * $w) : 30;
        $metres = $unit === 'metres' ? $target['min'] : 20;

        return [
            'weight' => $kind->weight() ? $weight : null,
            'unit' => $kind->weight() ? ($lb ? 'lb' : 'kg') : null,
            'band' => $kind->band() ? $band->value : null,
            'reps' => $kind->reps() ? $reps : null,
            'seconds' => $kind->seconds() ? $seconds : null,
            'metres' => $kind->metres() ? $metres : null,
            'rir' => null,
        ];
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
