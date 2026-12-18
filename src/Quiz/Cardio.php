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
            self::None     => 'None',
            self::Finisher => 'A short finisher',
            self::Sessions => 'Separate sessions',
        };
    }
}
