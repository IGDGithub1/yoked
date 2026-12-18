<?php

declare(strict_types=1);

namespace Yoked\Quiz;

enum Goal: string implements Choice
{
    case Muscle = 'muscle';
    case Strength = 'strength';
    case FatLoss = 'fat_loss';
    case General = 'general';

    public function label(): string
    {
        return match ($this) {
            self::Muscle   => 'Build muscle',
            self::Strength => 'Get stronger',
            self::FatLoss  => 'Lose fat and keep muscle',
            self::General  => 'General fitness',
        };
    }
}
