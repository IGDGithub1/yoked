<?php

declare(strict_types=1);

namespace Yoked\Quiz;

/**
 * How long someone has trained consistently. Code picks the week-to-week scheme from it.
 */
enum Experience: string implements Choice
{
    case Beginner = 'beginner';
    case Intermediate = 'intermediate';
    case Advanced = 'advanced';

    public function label(): string
    {
        return match ($this) {
            self::Beginner     => 'Under 6 months',
            self::Intermediate => '6 months to 2 years',
            self::Advanced     => 'Over 2 years',
        };
    }
}
