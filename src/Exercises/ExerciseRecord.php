<?php

declare(strict_types=1);

namespace Yoked\Exercises;

/**
 * One exercise as the seed file describes it, already checked by SeedFile.
 */
final readonly class ExerciseRecord
{
    /**
     * @param list<Equipment> $equipment      everything the exercise needs; empty means none
     * @param list<Muscle>    $secondaryMuscles never includes $primaryMuscle
     * @param list<string>    $aliases        other names that find this exercise
     * @param list<string>    $cues           short coaching points for the gym screen
     * @param list<string>    $instructions   the step-by-step instructions, if any
     */
    public function __construct(
        public string $slug,
        public string $name,
        public Category $category,
        public Pattern $pattern,
        public ?Level $level,
        public LoadType $loadType,
        public array $equipment,
        public ?Muscle $primaryMuscle,
        public array $secondaryMuscles,
        public array $aliases,
        public bool $programmable,
        public array $cues,
        public array $instructions,
        public ?string $sourceDataset,
        public ?string $sourceId,
    ) {
    }
}
