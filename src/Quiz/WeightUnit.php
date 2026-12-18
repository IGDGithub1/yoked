<?php

declare(strict_types=1);

namespace Yoked\Quiz;

/**
 * How weights are shown. Saved on the account (`users.units`), not with the quiz answers.
 */
enum WeightUnit: string implements Choice
{
    case Pounds = 'lb';
    case Kilograms = 'kg';

    public function label(): string
    {
        return match ($this) {
            self::Pounds    => 'Pounds (lb)',
            self::Kilograms => 'Kilograms (kg)',
        };
    }

    /**
     * The account's `units` column.
     *
     * @return 'imperial'|'metric'
     */
    public function system(): string
    {
        return match ($this) {
            self::Pounds    => 'imperial',
            self::Kilograms => 'metric',
        };
    }

    public static function fromSystem(string $system): self
    {
        return $system === 'metric' ? self::Kilograms : self::Pounds;
    }
}
