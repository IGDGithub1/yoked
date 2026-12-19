<?php

declare(strict_types=1);

namespace Yoked\Quiz;

/**
 * What someone trains for. It sets the rep ranges and, for some goals, how many of the training
 * days are cardio days.
 */
enum Goal: string implements Described
{
    case Muscle = 'muscle';
    case Tone = 'tone';
    case Strength = 'strength';
    case FatLoss = 'fat_loss';
    case Endurance = 'endurance';
    case General = 'general';

    /**
     * Cardio days by training days a week, as [fewest, most]: these days are part of the
     * program and count among the days a week. The coach chooses within the range.
     */
    private const array CARDIO_DAYS = [
        'fat_loss'  => [2 => [0, 1], 3 => [1, 1], 4 => [1, 2], 5 => [2, 2], 6 => [2, 3]],
        'endurance' => [2 => [1, 1], 3 => [2, 2], 4 => [2, 2], 5 => [3, 3], 6 => [4, 4]],
        'general'   => [2 => [0, 0], 3 => [1, 1], 4 => [1, 1], 5 => [1, 2], 6 => [2, 2]],
    ];

    public function label(): string
    {
        return match ($this) {
            self::Muscle    => 'Build muscle',
            self::Tone      => 'Tone up',
            self::Strength  => 'Get stronger',
            self::FatLoss   => 'Lose weight',
            self::Endurance => 'Improve my cardio',
            self::General   => 'All-round fitness',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Muscle    => 'Add size. Works best eating a little more.',
            self::Tone      => 'Leaner and firmer, without bulking up.',
            self::Strength  => 'Lift heavier, built around a few big lifts.',
            self::FatLoss   => 'Lifting to keep muscle, plus cardio days.',
            self::Endurance => 'Build your fitness, with lifting to stay strong.',
            self::General   => 'A bit of everything, for health.',
        };
    }

    /** @return array{int, int} */
    public function cardioDays(int $days): array
    {
        return self::CARDIO_DAYS[$this->value][$days] ?? [0, 0];
    }

    /** Whether the goal itself includes a short cardio finish at the end of lifting sessions. */
    public function finisher(): bool
    {
        return $this === self::Tone;
    }
}
