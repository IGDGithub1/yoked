<?php

declare(strict_types=1);

namespace Yoked\Profile;

use Yoked\Quiz\Choice;

/** Other rules someone eats by. Groundwork: meal prep and the coach will use them. */
enum DietNeed: string implements Choice
{
    case Halal = 'halal';
    case Kosher = 'kosher';
    case GlutenFree = 'gluten_free';
    case DairyFree = 'dairy_free';

    public function label(): string
    {
        return match ($this) {
            self::Halal      => 'Halal',
            self::Kosher     => 'Kosher',
            self::GlutenFree => 'Gluten-free',
            self::DairyFree  => 'Dairy-free',
        };
    }
}
