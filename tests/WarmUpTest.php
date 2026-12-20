<?php

declare(strict_types=1);

namespace Yoked\Tests;

use PHPUnit\Framework\TestCase;
use Yoked\Exercises\Category;
use Yoked\Exercises\Equipment;
use Yoked\Exercises\LoadType;
use Yoked\Exercises\Muscle;
use Yoked\Exercises\SeedFile;
use Yoked\Programs\WarmUp;

/**
 * The machine each session warms up on (src/Programs/WarmUp.php).
 */
final class WarmUpTest extends TestCase
{
    private const ALL = [
        Equipment::Treadmill, Equipment::UprightBike, Equipment::RecumbentBike,
        Equipment::Rower, Equipment::Elliptical, Equipment::StairMachine,
    ];

    public function testEveryMachineIsACardioExerciseInTheLibrary(): void
    {
        $library = [];
        foreach (SeedFile::load(dirname(__DIR__) . '/database/seed/exercises.json') as $record) {
            $library[$record->slug] = $record;
        }
        foreach (WarmUp::MACHINES as $slug => $equipment) {
            $record = $library[$slug] ?? null;
            self::assertNotNull($record, "{$slug} is not in the library");
            self::assertSame(Category::Cardio, $record->category, $slug);
            self::assertSame(LoadType::Time, $record->loadType, $slug);
            self::assertSame([$equipment], $record->equipment, $slug);
            self::assertNotSame([], $record->instructions, "{$slug} has steps for the sheet");
        }
    }

    public function testLegDaysWarmUpOnABike(): void
    {
        $legs = self::slots(Muscle::Abdominals, Muscle::Quadriceps, Muscle::Hamstrings, Muscle::Glutes, Muscle::Calves);
        self::assertSame('upright-bike', WarmUp::machine(self::ALL, false, $legs));
        self::assertSame('recumbent-bike', WarmUp::machine(self::without(Equipment::UprightBike), false, $legs));
        self::assertSame('elliptical', WarmUp::machine([Equipment::Elliptical, Equipment::Rower, Equipment::Treadmill], false, $legs));

        // Two leg exercises to one upper one still counts as legs.
        $mostly = self::slots(Muscle::Quadriceps, Muscle::Hamstrings, Muscle::Chest);
        self::assertSame('upright-bike', WarmUp::machine(self::ALL, false, $mostly));
    }

    public function testOtherDaysWarmUpOnTheRower(): void
    {
        $upper = self::slots(Muscle::Abdominals, Muscle::Chest, Muscle::Lats, Muscle::Shoulders, Muscle::Biceps);
        $full = self::slots(Muscle::Abdominals, Muscle::Quadriceps, Muscle::Chest, Muscle::MiddleBack, Muscle::Hamstrings);
        $core = self::slots(Muscle::Abdominals, Muscle::Abdominals);
        foreach ([$upper, $full, $core] as $slots) {
            self::assertSame('rower', WarmUp::machine(self::ALL, false, $slots));
        }
        self::assertSame('elliptical', WarmUp::machine(self::without(Equipment::Rower), false, $upper));
        self::assertSame('treadmill', WarmUp::machine([Equipment::Treadmill, Equipment::UprightBike], false, $upper));
        self::assertSame('stair-machine', WarmUp::machine([Equipment::StairMachine, Equipment::Barbell], false, $full));
    }

    public function testWithNoMachineItIsABriskWalk(): void
    {
        $have = [Equipment::Dumbbell, Equipment::Bench, Equipment::JumpRope, Equipment::BattleRopes];
        self::assertNull(WarmUp::machine($have, false, self::slots(Muscle::Quadriceps)));
        self::assertNull(WarmUp::machine([], false, self::slots(Muscle::Chest)));
    }

    public function testCardioWarmsUpOnTheMachineItUses(): void
    {
        $bike = [['slug' => 'upright-bike', 'muscle' => null]];
        self::assertSame('upright-bike', WarmUp::machine(self::ALL, true, $bike));
        $row = [['slug' => 'jumping-jack', 'muscle' => null], ['slug' => 'rower', 'muscle' => null]];
        self::assertSame('rower', WarmUp::machine(self::ALL, true, $row));
        // A run, or ropes at home: a brisk walk first, whatever machines there are.
        self::assertNull(WarmUp::machine(self::ALL, true, [['slug' => 'running', 'muscle' => null]]));
        self::assertNull(WarmUp::machine(self::ALL, true, [['slug' => 'battle-ropes', 'muscle' => null]]));
    }

    /** @return list<array{slug: string, muscle: Muscle|null}> */
    private static function slots(Muscle ...$muscles): array
    {
        return array_map(static fn(Muscle $m): array => ['slug' => 'any', 'muscle' => $m], array_values($muscles));
    }

    /** @return list<Equipment> */
    private static function without(Equipment $gone): array
    {
        return array_values(array_filter(self::ALL, static fn(Equipment $e): bool => $e !== $gone));
    }
}
