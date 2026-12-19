<?php

declare(strict_types=1);

namespace Yoked\Profile;

use Yoked\Quiz\Choice;

/** How someone eats. Groundwork: meal prep and the coach will use it. */
enum Diet: string implements Choice
{
    case Everything = 'everything';
    case Vegetarian = 'vegetarian';
    case Vegan = 'vegan';
    case Pescatarian = 'pescatarian';

    public function label(): string
    {
        return match ($this) {
            self::Everything  => 'I eat everything',
            self::Vegetarian  => 'Vegetarian',
            self::Vegan       => 'Vegan',
            self::Pescatarian => 'Pescatarian',
        };
    }
}
