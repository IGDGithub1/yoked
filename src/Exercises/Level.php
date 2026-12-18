<?php

declare(strict_types=1);

namespace Yoked\Exercises;

/**
 * The skill an exercise needs. An exercise with no level is not assumed to be easy.
 */
enum Level: string
{
    case Beginner = 'beginner';
    case Intermediate = 'intermediate';
    case Expert = 'expert';
}
