<?php

declare(strict_types=1);

namespace Yoked\Programs;

use RuntimeException;

/** The person's equipment and exclusions leave too few exercises to build a program from. */
final class TooFewExercises extends RuntimeException
{
    public function __construct(public readonly int $count)
    {
        parent::__construct("Only {$count} strength and core exercises are possible with this equipment.");
    }
}
