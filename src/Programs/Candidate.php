<?php

declare(strict_types=1);

namespace Yoked\Programs;

/**
 * An exercise a program may use, with what the prompt and the checks need to know about it.
 */
final readonly class Candidate
{
    /**
     * @param list<string> $equipment
     * @param list<string> $secondary
     */
    public function __construct(
        public int $id,
        public string $slug,
        public string $name,
        public string $category,
        public string $pattern,
        public ?string $level,
        public string $loadType,
        public array $equipment,
        public ?string $primary,
        public array $secondary,
    ) {
    }

    public function isCardio(): bool
    {
        return $this->category === 'cardio';
    }

    /** A multi-joint lift: a squat, hinge, lunge, push or pull. */
    public function isCompound(): bool
    {
        return in_array($this->pattern, ['squat', 'hinge', 'lunge', 'horizontal_push', 'horizontal_pull', 'vertical_push', 'vertical_pull'], true);
    }

    public function isIsolation(): bool
    {
        return $this->pattern === 'isolation';
    }

    /** A squat, hinge or lunge: the lifts that need a fresh, braced trunk most. */
    public function isLowerCompound(): bool
    {
        return in_array($this->pattern, ['squat', 'hinge', 'lunge'], true);
    }

    public function isCore(): bool
    {
        return $this->category === 'core';
    }

    /**
     * An easy stability exercise for the trunk, such as a dead bug, bird dog or plank: what
     * opens a lifting session, to switch the bracing on without tiring it.
     */
    public function isWakeUp(): bool
    {
        return $this->isCore() && $this->level === 'beginner'
            && in_array($this->pattern, ['anti_extension', 'anti_rotation', 'anti_lateral_flexion'], true);
    }

    /** What a set's target counts: reps, seconds held or worked, or metres carried. */
    public function unit(): Unit
    {
        return Unit::forLoadType($this->loadType);
    }

    /** The group this exercise trains directly, if it is one that is counted. */
    public function primaryGroup(): ?MuscleGroup
    {
        return $this->primary === null ? null : MuscleGroup::of($this->primary);
    }

    /**
     * The groups this exercise trains as a secondary muscle, leaving out its primary group.
     *
     * @return list<MuscleGroup>
     */
    public function secondaryGroups(): array
    {
        $primary = $this->primaryGroup();
        $groups = [];
        foreach ($this->secondary as $muscle) {
            $group = MuscleGroup::of($muscle);
            if ($group !== null && $group !== $primary && !in_array($group, $groups, true)) {
                $groups[] = $group;
            }
        }
        return $groups;
    }
}
