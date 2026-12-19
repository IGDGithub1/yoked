<?php

declare(strict_types=1);

namespace Yoked\Tests;

use PHPUnit\Framework\TestCase;
use Yoked\Exercises\Category;
use Yoked\Exercises\Equipment;
use Yoked\Exercises\LoadType;
use Yoked\Exercises\Pattern;
use Yoked\Programs\Effort;
use Yoked\Programs\Week;
use Yoked\Programs\WeekScheme;
use Yoked\Quiz\Experience;
use Yoked\Quiz\Goal;

/**
 * Which last sets go to failure, and that free weights always stop short (src/Programs/Effort.php).
 */
final class EffortTest extends TestCase
{
    public function testFreeWeightsNeverGoBelowOneRep(): void
    {
        $build = WeekScheme::for(Experience::Intermediate)[1];
        $push = new Week(3, 'Push', '', 0, false);
        self::assertSame(1, Effort::rir(0, $push, [Equipment::Dumbbell]));
        self::assertSame(1, Effort::rir(0, $push, [Equipment::SmithMachine]));
        self::assertSame(1, Effort::rir(0, $push, [Equipment::Barbell, Equipment::Rack]));
        self::assertSame(0, Effort::rir(0, $push, [Equipment::CableTower]));
        self::assertSame(0, Effort::rir(0, $push, []), 'bodyweight');
        self::assertSame(2, Effort::rir(1, $build, [Equipment::Dumbbell]), "the week's floor first");
        self::assertNull(Effort::rir(null, $build, [Equipment::Treadmill]));
    }

    public function testMachinesAndCablesGoAllOutOnTheLastSet(): void
    {
        [$calibrate, , $push, $lighter] = WeekScheme::for(Experience::Intermediate);

        self::assertTrue(self::allOut([Equipment::CableTower]));
        self::assertTrue(self::allOut([Equipment::Selectorized]));
        self::assertTrue(self::allOut([Equipment::PlateLoaded]));
        self::assertTrue(self::allOut([Equipment::LegPress]), 'a calf press on the leg press');
        self::assertTrue(self::allOut([Equipment::AssistedMachine], load: LoadType::Assisted, pattern: Pattern::VerticalPull));
        self::assertTrue(self::allOut([Equipment::Selectorized], pattern: Pattern::HorizontalPush), 'a machine press');
        self::assertTrue(self::allOut([Equipment::CableTower], goal: Goal::Tone));
        self::assertTrue(self::allOut([Equipment::CableTower], week: $push));

        self::assertFalse(self::allOut([Equipment::Dumbbell]), 'free weights');
        self::assertFalse(self::allOut([Equipment::SmithMachine]));
        self::assertFalse(self::allOut([Equipment::Dumbbell, Equipment::CableTower]), 'free weights win');
        self::assertFalse(self::allOut([Equipment::ResistanceBand], load: LoadType::Band));
        self::assertFalse(self::allOut([]), 'bodyweight');
        self::assertFalse(self::allOut([Equipment::LegPress], pattern: Pattern::Squat), 'the leg press itself');
        self::assertFalse(self::allOut([Equipment::HackSquat], pattern: Pattern::Squat));
        self::assertFalse(self::allOut([Equipment::PlateLoaded], pattern: Pattern::Hinge), 'a hip thrust');
        self::assertFalse(self::allOut([Equipment::CableTower], category: Category::Core, pattern: Pattern::Flexion));
        self::assertFalse(self::allOut([Equipment::CableTower], rir: null), 'no effort target');
        self::assertFalse(self::allOut([Equipment::CableTower], week: $calibrate), 'week 1 finds the weights');
        self::assertFalse(self::allOut([Equipment::CableTower], week: $lighter));
        foreach ([Goal::Strength, Goal::FatLoss, Goal::Endurance, Goal::General] as $goal) {
            self::assertFalse(self::allOut([Equipment::CableTower], goal: $goal), $goal->value);
        }
        self::assertFalse(Effort::lastSetAllOut(null, $push, 1, Category::Strength, Pattern::Isolation, LoadType::Weight, [Equipment::CableTower]));

        // Beginners: from week 2 too, and their hardest week is the fourth.
        $beginner = WeekScheme::for(Experience::Beginner);
        self::assertSame([false, true, true, true], array_map(static fn($w): bool => self::allOut([Equipment::CableTower], week: $w), $beginner));
    }

    /** @param list<Equipment> $equipment */
    private static function allOut(
        array $equipment,
        Goal $goal = Goal::Muscle,
        ?Week $week = null,
        Pattern $pattern = Pattern::Isolation,
        Category $category = Category::Strength,
        LoadType $load = LoadType::Weight,
        ?int $rir = 1,
    ): bool {
        $week ??= WeekScheme::for(Experience::Intermediate)[1];
        return Effort::lastSetAllOut($goal, $week, $rir, $category, $pattern, $load, $equipment);
    }
}
