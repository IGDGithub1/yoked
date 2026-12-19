<?php

declare(strict_types=1);

namespace Yoked\Profile;

use Yoked\Quiz\Choice;

/** The nine major food allergens. Groundwork: meal prep and the coach will use them. */
enum Allergen: string implements Choice
{
    case Peanuts = 'peanuts';
    case TreeNuts = 'tree_nuts';
    case Milk = 'milk';
    case Eggs = 'eggs';
    case Fish = 'fish';
    case Shellfish = 'shellfish';
    case Soy = 'soy';
    case Wheat = 'wheat';
    case Sesame = 'sesame';

    public function label(): string
    {
        return match ($this) {
            self::Peanuts   => 'Peanuts',
            self::TreeNuts  => 'Tree nuts',
            self::Milk      => 'Milk',
            self::Eggs      => 'Eggs',
            self::Fish      => 'Fish',
            self::Shellfish => 'Shellfish',
            self::Soy       => 'Soy',
            self::Wheat     => 'Wheat',
            self::Sesame    => 'Sesame',
        };
    }
}
