<?php

declare(strict_types=1);

namespace Yoked\Quiz;

enum Cardio: string implements Choice
{
    case None = 'none';
    case Finisher = 'finisher';
    case Sessions = 'sessions';

    public function label(): string
    {
        return match ($this) {
            self::None     => 'No cardio',
            self::Finisher => 'A short finish at the end of some sessions',
            self::Sessions => 'Easy sessions on my free days',
        };
    }
}
