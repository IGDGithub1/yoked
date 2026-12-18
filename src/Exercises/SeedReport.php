<?php

declare(strict_types=1);

namespace Yoked\Exercises;

/** What one run of the Seeder changed. */
final readonly class SeedReport
{
    public function __construct(
        public int $exercises,
        public int $added,
        public int $updated,
        public int $removed,
        public int $aliases,
    ) {
    }

    public function summary(): string
    {
        return sprintf(
            '%d exercises (%d added, %d updated, %d removed), %d aliases.',
            $this->exercises,
            $this->added,
            $this->updated,
            $this->removed,
            $this->aliases,
        );
    }
}
