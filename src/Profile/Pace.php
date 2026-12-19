<?php

declare(strict_types=1);

namespace Yoked\Profile;

use Yoked\Quiz\Choice;

/**
 * How fast to move towards a target weight, as a share of body weight a week. Gaining is slower
 * than losing: past about a third of a percent a week, most of what is gained is fat.
 */
enum Pace: string implements Choice
{
    case Gently = 'gently';
    case Steadily = 'steadily';

    public function label(): string
    {
        return match ($this) {
            self::Gently   => 'Gently',
            self::Steadily => 'Steadily',
        };
    }

    /** Percent of body weight a week. */
    public function percentAWeek(bool $losing): float
    {
        return match ($this) {
            self::Gently   => $losing ? 0.25 : 0.15,
            self::Steadily => $losing ? 0.5 : 0.3,
        };
    }
}
