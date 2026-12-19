<?php

declare(strict_types=1);

namespace Yoked\Programs;

use InvalidArgumentException;
use Yoked\Quiz\Cardio;
use Yoked\Quiz\DayRule;
use Yoked\Quiz\Experience;
use Yoked\Quiz\Focus;
use Yoked\Quiz\Goal;
use Yoked\Quiz\Limitation;
use Yoked\Quiz\Location;
use Yoked\Quiz\TrainingDays;
use Yoked\Quiz\Weekday;

/**
 * A complete set of quiz answers, typed: what a program is made from.
 *
 * The answers were checked by the quiz when they were saved and again when read, so a missing or
 * unknown required answer here is a bug, not something to tell the person.
 */
final readonly class Brief
{
    /**
     * @param list<Weekday> $preferredDays
     * @param list<string> $equipment
     * @param list<Limitation> $limitations
     * @param list<string> $excluded exercise slugs
     * @param list<string> $favourites exercise slugs
     * @param list<Focus> $focus
     */
    public function __construct(
        public Goal $goal,
        public Experience $experience,
        public int $days,
        public array $preferredDays,
        public int $minutes,
        public Location $location,
        public array $equipment,
        public array $limitations,
        public string $limitationsNote,
        public array $excluded,
        public array $favourites,
        public array $focus,
        public Cardio $cardio,
        public string $notes,
        public DayRule $dayRule = DayRule::Only,
    ) {
    }

    /** Whether the program can have cardio anywhere: cardio days, finishers or easy sessions. */
    public function wantsCardio(): bool
    {
        return $this->cardio !== Cardio::None || $this->goal->finisher() || $this->goal->cardioDays($this->days)[1] > 0;
    }

    /** @param array<string, mixed> $answers as Quiz::answers() returns them, complete */
    public static function fromAnswers(array $answers): self
    {
        $limitations = is_array($answers['limitations'] ?? null) ? $answers['limitations'] : [];
        $days = TrainingDays::fromAnswer($answers['preferred_days'] ?? null);
        return new self(
            Goal::from(self::string($answers, 'goal')),
            Experience::from(self::string($answers, 'experience')),
            self::int($answers, 'days_per_week'),
            $days->days,
            self::int($answers, 'session_minutes'),
            Location::from(self::string($answers, 'location')),
            self::strings($answers['equipment'] ?? []),
            array_map(static fn(string $l): Limitation => Limitation::from($l), self::strings($limitations['areas'] ?? [])),
            is_string($limitations['note'] ?? null) ? $limitations['note'] : '',
            self::strings($answers['excluded_exercises'] ?? []),
            self::strings($answers['favourite_exercises'] ?? []),
            array_map(static fn(string $f): Focus => Focus::from($f), self::strings($answers['focus'] ?? [])),
            Cardio::from(self::string($answers, 'cardio')),
            is_string($answers['notes'] ?? null) ? $answers['notes'] : '',
            $days->rule,
        );
    }

    /** @param array<string, mixed> $answers */
    private static function string(array $answers, string $key): string
    {
        $value = $answers[$key] ?? null;
        if (!is_string($value)) {
            throw new InvalidArgumentException("The answer to {$key} is missing.");
        }
        return $value;
    }

    /** @param array<string, mixed> $answers */
    private static function int(array $answers, string $key): int
    {
        $value = $answers[$key] ?? null;
        if (!is_int($value)) {
            throw new InvalidArgumentException("The answer to {$key} is missing.");
        }
        return $value;
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }
}
