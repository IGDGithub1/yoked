<?php

declare(strict_types=1);

namespace Yoked\Quiz;

use Yoked\Exercises\Equipment;

/**
 * Where someone trains. It only fills in the starting equipment list, which they then adjust.
 */
enum Location: string implements Choice
{
    case CommercialGym = 'commercial_gym';
    case HomeGym = 'home_gym';
    case Minimal = 'minimal';

    public function label(): string
    {
        return match ($this) {
            self::CommercialGym => 'A commercial gym',
            self::HomeGym       => 'A home gym',
            self::Minimal       => 'Minimal equipment',
        };
    }

    /** @return list<Equipment> */
    public function equipment(): array
    {
        return match ($this) {
            self::CommercialGym => Questions::equipmentChoices(),
            self::HomeGym => [
                Equipment::Barbell,
                Equipment::Plate,
                Equipment::Dumbbell,
                Equipment::Kettlebell,
                Equipment::Rack,
                Equipment::Bench,
                Equipment::InclineBench,
                Equipment::PullUpBar,
                Equipment::Box,
                Equipment::ResistanceBand,
            ],
            self::Minimal => [Equipment::ResistanceBand, Equipment::PullUpBar],
        };
    }
}
