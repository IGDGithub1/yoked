<?php

declare(strict_types=1);

namespace Yoked\Quiz;

/** A part of the body that hurts or limits what someone can do. */
enum Limitation: string implements Choice
{
    case LowerBack = 'lower_back';
    case Knees = 'knees';
    case Shoulders = 'shoulders';
    case Elbows = 'elbows';
    case Wrists = 'wrists';
    case Hips = 'hips';
    case Neck = 'neck';

    public function label(): string
    {
        return match ($this) {
            self::LowerBack => 'Lower back',
            self::Knees     => 'Knees',
            self::Shoulders => 'Shoulders',
            self::Elbows    => 'Elbows',
            self::Wrists    => 'Wrists',
            self::Hips      => 'Hips',
            self::Neck      => 'Neck',
        };
    }
}
