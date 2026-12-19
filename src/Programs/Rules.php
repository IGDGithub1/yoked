<?php

declare(strict_types=1);

namespace Yoked\Programs;

use Yoked\Quiz\Cardio;
use Yoked\Quiz\Experience;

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
     */
    public function __construct(
        public int $sessions,
        public int $minutes,
        public array $volume,
        public Cardio $cardio,
        /** Days the person can train on that have no training session. */
        public int $freeDays = 7,
    ) {
    }

    /** @param array<string, Candidate> $candidates */
    public static function for(Brief $brief, array $candidates): self
    {
        [$low, $high] = self::BANDS[$brief->experience->value];
        $scale = min(1.0, $brief->days * $brief->minutes / self::FULL_VOLUME_MINUTES);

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
            if ($group->hasLowerLimit() && isset($trained[$group->value])) {
                // Rounded down to a half set.
                $min = floor($low * $scale * 2) / 2;
            }
            $volume[$group->value] = [
                'min' => $min,
                'max' => $high + (isset($focus[$group->value]) ? self::FOCUS_EXTRA : 0),
            ];
        }
        $freeDays = max(0, count(Schedule::available($brief->preferredDays)) - $brief->days);
        return new self($brief->days, $brief->minutes, $volume, $brief->cardio, $freeDays);
    }

    /** The longest a session's estimate may be. */
    public function secondsLimit(): int
    {
        return (int) floor($this->minutes * 60 * self::TIME_ALLOWANCE);
    }

    /**
     * The fewest and most separate cardio sessions: one or two, on the free days, when they were
     * asked for. The quiz makes sure there is a free day then.
     *
     * @return array{int, int}
     */
    public function cardioSessions(): array
    {
        if ($this->cardio !== Cardio::Sessions || $this->freeDays === 0) {
            return [0, 0];
        }
        return [1, min(self::MAX_CARDIO_SESSIONS, $this->freeDays)];
    }

    public static function experienceBand(Experience $experience): string
    {
        [$low, $high] = self::BANDS[$experience->value];
        return "{$low} to {$high}";
    }
}
