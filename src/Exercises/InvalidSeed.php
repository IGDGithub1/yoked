<?php

declare(strict_types=1);

namespace Yoked\Exercises;

use RuntimeException;

/**
 * The seed file broke one or more rules. Lists every problem found, so one run shows them all.
 */
final class InvalidSeed extends RuntimeException
{
    private const int SHOWN = 25;

    /** @param list<string> $problems */
    public function __construct(public readonly array $problems)
    {
        $lines = array_map(static fn(string $p): string => "  - {$p}", array_slice($problems, 0, self::SHOWN));
        if (count($problems) > self::SHOWN) {
            $lines[] = sprintf('  ... and %d more.', count($problems) - self::SHOWN);
        }
        parent::__construct(sprintf(
            "The exercise seed file has %d problem%s. Nothing was changed. Fix the file and run it again.\n%s",
            count($problems),
            count($problems) === 1 ? '' : 's',
            implode("\n", $lines),
        ));
    }
}
