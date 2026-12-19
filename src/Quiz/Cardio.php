<?php

declare(strict_types=1);

namespace Yoked\Quiz;

/**
 * Cardio on top of what the goal already includes: none, a short finish at the end of some
 * lifting sessions, or optional easy sessions on free days.
 */
enum Cardio: string implements Choice
{
    case None = 'none';
    case Finisher = 'finisher';
    case Sessions = 'sessions';

    public function label(): string
    {
        return match ($this) {
            self::None     => 'No extra cardio',
            self::Finisher => 'A short finish at the end of some sessions',
            self::Sessions => 'Easy sessions on my free days',
        };
    }
}
