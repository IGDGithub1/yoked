<?php

declare(strict_types=1);

namespace Yoked\Programs;

use Yoked\Quiz\Cardio;
use Yoked\Quiz\DayRule;
use Yoked\Quiz\Experience;
use Yoked\Quiz\Goal;

/**
 * The fixed rules a program must meet, worked out for one person.
 *
 * The prompt states these to Claude and the Validator checks them, from this one place, so the
 * two cannot disagree.
 */
final readonly class Rules
{
    public const int WARM_UP_SECONDS = 300;
    public const int SETUP_SECONDS = 90;
    public const int REP_SET_SECONDS = 45;
    /** A session may run this much over the chosen length. */
    public const float TIME_ALLOWANCE = 1.10;

    public const int MIN_SETS = 1;
    public const int MAX_SETS = 6;
    /** Cardio may have more sets: rounds of intervals. */
    public const int MAX_CARDIO_SETS = 10;
    /** The core wake-up that opens a lifting session: a set or two, to switch the bracing on. */
    public const int MAX_WAKE_UP_SETS = 2;
    public const int MIN_REST = 30;
    public const int MAX_REST = 300;
    public const int MAX_RIR = 4;
    public const int MIN_EXERCISES = 2;
    public const int MAX_EXERCISES = 10;
    public const int MAX_CARDIO_EXERCISES = 4;
    public const int MAX_CARDIO_SESSIONS = 2;

    /** @var list<string> */
    public const array SUPERSET_LABELS = ['A', 'B', 'C', 'D'];
    public const int MAX_SUPERSET = 3;

    public const int NAME_LENGTH = 40;
    public const int FOCUS_LENGTH = 100;
    public const int NOTE_LENGTH = 160;
    public const int RATIONALE_WORDS = 140;
    public const int RATIONALE_LENGTH = 1000;

    /** Weekly hard sets per group: the lower and upper limits by experience. */
    private const array BANDS = [
        'beginner'     => [6, 12],
        'intermediate' => [8, 16],
        'advanced'     => [10, 20],
    ];
    /** A focus area may have this many more sets than the upper limit. */
    public const int FOCUS_EXTRA = 4;
    /** Lower limits apply in full from this many training minutes a week, and scale down below it. */
    private const int FULL_VOLUME_MINUTES = 180;

    /**
     * @param array<string, array{min: float|null, max: int}> $volume group => weekly limits
     * @param array{int, int} $cardioDays
     */
    public function __construct(
        /** Training days a week: every session in `sessions`, lifting and cardio days alike. */
        public int $sessions,
        public int $minutes,
        public array $volume,
        public Cardio $cardio,
        /** Days an easy cardio session could go on: days allowed that have no session. */
        public int $freeDays = 7,
        public Goal $goal = Goal::Muscle,
        /** How many of the training days are cardio days, fewest and most. */
        public array $cardioDays = [0, 0],
        /** Whether an optional bonus session goes in the hardest week. */
        public bool $bonus = false,
        /** Whether lifting sessions open with a core wake-up (there is an exercise for it). */
        public bool $wakeUp = true,
        /** Whether there is any cardio exercise to use. */
        public bool $hasCardio = true,
    ) {
    }

    /** @param array<string, Candidate> $candidates */
    public static function for(Brief $brief, array $candidates): self
    {
        $hasCardio = false;
        $wakeUp = false;
        foreach ($candidates as $candidate) {
            $hasCardio = $hasCardio || $candidate->isCardio();
            $wakeUp = $wakeUp || $candidate->isWakeUp();
        }
        $cardioDays = $hasCardio ? $brief->goal->cardioDays($brief->days) : [0, 0];

        [$low, $high] = self::BANDS[$brief->experience->value];
        // Cardio days do no lifting: the lower limits scale with the fewest lifting days.
        $liftingDays = $brief->days - $cardioDays[1];
        $scale = min(1.0, $liftingDays * $brief->minutes / self::FULL_VOLUME_MINUTES);

        $focus = [];
        foreach ($brief->focus as $area) {
            foreach (MuscleGroup::forFocus($area) as $group) {
                $focus[$group->value] = true;
            }
        }
        $trained = [];
        foreach ($candidates as $candidate) {
            $group = $candidate->isCardio() ? null : $candidate->primaryGroup();
            if ($group !== null) {
                $trained[$group->value] = true;
            }
        }

        $volume = [];
        foreach (MuscleGroup::cases() as $group) {
            $min = null;
            // Improving cardio keeps lifting light: no lower limits, only upper ones.
            if ($group->hasLowerLimit() && isset($trained[$group->value]) && $brief->goal !== Goal::Endurance) {
                // Rounded down to a half set.
                $min = floor($low * $scale * 2) / 2;
            }
            $volume[$group->value] = [
                'min' => $min,
                'max' => $high + (isset($focus[$group->value]) ? self::FOCUS_EXTRA : 0),
            ];
        }
        // Only the days picked: easy sessions go on picked days without a session. Otherwise
        // they may go on any day without one.
        $allowed = $brief->dayRule === DayRule::Only ? count(Schedule::available($brief->preferredDays)) : 7;
        $freeDays = max(0, $allowed - $brief->days);
        // A bonus session in the hardest week: past the first six months, when sessions may go
        // on other days (or any day works), and a day is left after the most easy sessions.
        $bonus = $brief->experience !== Experience::Beginner
            && ($brief->dayRule !== DayRule::Only || $brief->preferredDays === [])
            && 7 - $brief->days - self::extras($brief->cardio, $freeDays, $hasCardio)[1] >= 1;
        return new self($brief->days, $brief->minutes, $volume, $brief->cardio, $freeDays, $brief->goal, $cardioDays, $bonus, $wakeUp, $hasCardio);
    }

    /** The longest a session's estimate may be. */
    public function secondsLimit(): int
    {
        return (int) floor($this->minutes * 60 * self::TIME_ALLOWANCE);
    }

    /**
     * The fewest and most optional easy cardio sessions: one or two, on free days, when they were
     * asked for. With only the days picked, the quiz makes sure there is a free day then.
     *
     * @return array{int, int}
     */
    public function cardioSessions(): array
    {
        return self::extras($this->cardio, $this->freeDays, $this->hasCardio);
    }

    /** Whether lifting sessions end with a cardio finisher: asked for, or part of the goal. */
    public function finishers(): bool
    {
        return $this->hasCardio && ($this->cardio === Cardio::Finisher || $this->goal->finisher());
    }

    /** @return array{int, int} */
    private static function extras(Cardio $cardio, int $freeDays, bool $hasCardio): array
    {
        if ($cardio !== Cardio::Sessions || $freeDays === 0 || !$hasCardio) {
            return [0, 0];
        }
        return [1, min(self::MAX_CARDIO_SESSIONS, $freeDays)];
    }

    public static function experienceBand(Experience $experience): string
    {
        [$low, $high] = self::BANDS[$experience->value];
        return "{$low} to {$high}";
    }
}
