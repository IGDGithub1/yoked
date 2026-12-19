<?php

declare(strict_types=1);

namespace Yoked\Tests\Support;

use Yoked\Quiz\Questions;

/**
 * Hand-written quiz answers and a program that meets every rule for them, for tests to start
 * from and break one rule at a time.
 */
final class ProgramFixtures
{
    /**
     * Complete answers: building muscle, 6 months to 2 years, three hours a week in a commercial
     * gym, no cardio.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function answers(array $overrides = []): array
    {
        return [
            'goal'            => 'muscle',
            'experience'      => 'intermediate',
            'days_per_week'   => 3,
            'session_minutes' => 60,
            'location'        => 'commercial_gym',
            'equipment'       => array_map(static fn($e): string => $e->value, Questions::equipmentChoices()),
            'cardio'          => 'none',
            'units'           => 'kg',
            ...$overrides,
        ];
    }

    /**
     * A three-day full-body program that passes the Validator for answers(). Each session opens
     * with a core wake-up.
     *
     * @return array{rationale: string, sessions: list<array<string, mixed>>, cardio_sessions: list<array<string, mixed>>, bonus_session: array<string, mixed>|null}
     */
    public static function program(): array
    {
        return [
            'rationale'       => 'Three full-body sessions a week train every major muscle three times, with the big lifts first while you are fresh.',
            'sessions'        => [
                self::session('Full body: squat and bench', 'Squat, bench press and a row', [
                    self::slot('dead-bug', 2, 6, 8, 3, 30),
                    self::slot('back-squat', 3, 6, 10, 2, 150, 'Brace before each rep.'),
                    self::slot('barbell-bench-press', 3, 6, 10, 2, 120),
                    self::slot('seated-cable-row', 3, 8, 12, 2, 90),
                    self::slot('romanian-deadlift', 3, 8, 10, 2, 120),
                    self::slot('db-lateral-raise', 3, 12, 15, 1, 60),
                    self::slot('cable-crunch', 2, 10, 15, 1, 60),
                ]),
                self::session('Full body: press and pull', 'Leg press, incline press and pulldowns', [
                    self::slot('bird-dog', 1, 6, 8, 3, 30),
                    self::slot('leg-press', 3, 10, 12, 2, 120),
                    self::slot('incline-db-press', 3, 8, 12, 2, 90),
                    self::slot('lat-pulldown', 3, 8, 12, 2, 90),
                    self::slot('machine-hip-thrust', 3, 8, 12, 2, 90),
                    self::slot('db-curl', 2, 10, 12, 1, 60, null, 'A'),
                    self::slot('triceps-pushdown', 2, 10, 12, 1, 60, null, 'A'),
                ]),
                self::session('Full body: lunge and row', 'Lunges, dumbbell press and rows', [
                    self::slot('dead-bug', 2, 6, 8, 3, 30),
                    self::slot('reverse-lunge', 3, 8, 12, 2, 90),
                    self::slot('db-bench-press', 3, 8, 12, 2, 90),
                    self::slot('chest-supported-row', 3, 8, 12, 2, 90),
                    self::slot('lying-leg-curls', 3, 10, 12, 1, 60),
                    self::slot('face-pull', 3, 12, 15, 1, 60),
                    self::slot('plank', 2, 30, 45, null, 60),
                ]),
            ],
            'cardio_sessions' => [],
            'bonus_session'   => null,
        ];
    }

    /**
     * A four-day program for improving cardio: two full-body lifting sessions and two cardio
     * days, one steady and one of intervals. Passes for answers() with goal endurance and 4 days.
     *
     * @return array{rationale: string, sessions: list<array<string, mixed>>, cardio_sessions: list<array<string, mixed>>, bonus_session: array<string, mixed>|null}
     */
    public static function cardioProgram(): array
    {
        return [
            'rationale'       => 'Two cardio days build your fitness, one steady and one of intervals, and two full-body sessions keep you strong.',
            'sessions'        => [
                self::session('Full body: squat and press', 'Squat, dumbbell press and a row', [
                    self::slot('dead-bug', 2, 6, 8, 3, 30),
                    self::slot('back-squat', 3, 8, 10, 2, 120),
                    self::slot('db-bench-press', 3, 8, 12, 2, 90),
                    self::slot('seated-cable-row', 3, 10, 12, 2, 90),
                    self::slot('plank', 2, 30, 45, null, 60),
                ]),
                self::session('Steady row', 'A long, even row', [
                    self::slot('rower', 1, 1500, 1800, null, 30, 'You should be able to talk, just.'),
                ], 'cardio'),
                self::session('Full body: hinge and pull', 'Romanian deadlift, incline press and pulldowns', [
                    self::slot('bird-dog', 1, 6, 8, 3, 30),
                    self::slot('romanian-deadlift', 3, 8, 10, 2, 120),
                    self::slot('incline-db-press', 3, 8, 12, 2, 90),
                    self::slot('lat-pulldown', 3, 10, 12, 2, 90),
                ]),
                self::session('Bike intervals', 'Hard minutes with easy recovery', [
                    self::slot('upright-bike', 8, 45, 60, null, 90, 'Hard enough that talking is difficult.'),
                ], 'cardio'),
            ],
            'cardio_sessions' => [],
            'bonus_session'   => null,
        ];
    }

    /**
     * @param list<array<string, mixed>> $exercises
     * @return array<string, mixed>
     */
    public static function session(string $name, string $focus, array $exercises, ?string $kind = 'lifting'): array
    {
        return ['name' => $name, ...($kind === null ? [] : ['kind' => $kind]), 'focus' => $focus, 'exercises' => $exercises];
    }

    /** @return array<string, mixed> */
    public static function slot(
        string $exercise,
        int $sets,
        int $min,
        int $max,
        ?int $rir,
        int $rest,
        ?string $note = null,
        ?string $superset = null,
    ): array {
        return [
            'exercise'     => $exercise,
            'sets'         => $sets,
            'target_min'   => $min,
            'target_max'   => $max,
            'rir'          => $rir,
            'rest_seconds' => $rest,
            'superset'     => $superset,
            'note'         => $note,
            'reason'       => 'A staple that suits your goal.',
        ];
    }
}
