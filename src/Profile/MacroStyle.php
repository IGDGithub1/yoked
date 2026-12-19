<?php

declare(strict_types=1);

namespace Yoked\Profile;

use Yoked\Quiz\Described;

/** How the calories are split between protein, carbs and fat. */
enum MacroStyle: string implements Described
{
    case Balanced = 'balanced';
    case Protein = 'protein';
    case LowCarb = 'low_carb';
    case Own = 'own';

    public function label(): string
    {
        return match ($this) {
            self::Balanced => 'Balanced, worked out for you',
            self::Protein  => 'Higher protein',
            self::LowCarb  => 'Lower carb',
            self::Own      => 'My own numbers',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Balanced => 'Plenty of protein, and the rest split sensibly.',
            self::Protein  => 'More protein, a little less fat.',
            self::LowCarb  => 'A quarter of your calories from carbs, more from fat.',
            self::Own      => 'Type in your calories, protein, carbs and fat.',
        };
    }
}
