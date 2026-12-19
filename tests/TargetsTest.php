<?php

declare(strict_types=1);

namespace Yoked\Tests;

use PHPUnit\Framework\TestCase;
use Yoked\Profile\Targets;

/**
 * Calorie and macro targets from the profile (src/Profile/Targets.php), worked by hand.
 *
 * The person in most of these: a man of 40 (born 1987, the year 2027), 180 cm, 90 kg, on his
 * feet some of the day (×1.3), training four days a week (+0.2). Resting: 900 + 1,125 − 200 + 5
 * = 1,830 kcal. Daily: 1,830 × 1.5 = 2,745 kcal. His weight at a BMI of 27 is 87.48 kg, lower
 * than 90, so protein is worked from that.
 */
final class TargetsTest extends TestCase
{
    private const int YEAR = 2027;

    public function testTheSpecsWorkedExample(): void
    {
        // docs/specs/profile.md: male, 45, 180 cm, 90 kg, mostly sitting, training 4 days,
        // gaining gently, balanced. Resting 1,805; daily 1,805 × 1.4 = 2,527; gaining 0.15% of
        // 90 kg a week is 148.5 kcal a day, so 2,675.5, to 2,680.
        $t = self::targets(['birth_year' => 1982, 'movement' => 'sitting', 'target_weight' => 95.0, 'pace' => 'gently']);
        self::assertSame(
            ['calories' => 2680, 'protein' => 155, 'carbs' => 315, 'fat' => 90, 'resting' => 1805, 'daily' => 2527, 'kg_per_week' => 0.14],
            array_diff_key($t->toArray(), ['style' => 0]),
        );
    }

    public function testKeepingTheWeightEatsWhatTheDayBurns(): void
    {
        $t = self::targets([]);
        self::assertSame(1830, $t->resting);
        self::assertSame(2745, $t->daily);
        self::assertSame(2750, $t->calories);
        self::assertSame(155, $t->protein, '1.8 g a kg of 87.48 kg is 157.5, to the nearest 5');
        self::assertSame(90, $t->fat, '30% of 2,750 kcal is 91.7 g');
        self::assertSame(330, $t->carbs, 'what is left: 2,750 − 620 − 810 = 1,320 kcal');
        self::assertSame(0.0, $t->kgPerWeek);
    }

    public function testLosingTakesTheGivenShareOfBodyWeightAWeek(): void
    {
        // Half a percent of 90 kg is 0.45 kg a week: 3,465 kcal, or 495 a day.
        $t = self::targets(['target_weight' => 80.0, 'pace' => 'steadily']);
        self::assertSame(2250, $t->calories);
        self::assertSame(-0.45, $t->kgPerWeek);
        self::assertSame(175, $t->protein, 'more protein while losing: 2 g a kg of 87.48');
        self::assertSame(75, $t->fat);
        self::assertSame(220, $t->carbs);

        // A quarter of a percent, gently.
        $gently = self::targets(['target_weight' => 80.0, 'pace' => 'gently']);
        self::assertSame(2500, $gently->calories, '2,745 − 247.5');
        self::assertSame(-0.22, $gently->kgPerWeek);
    }

    public function testGainingAddsLessThanLosingTakes(): void
    {
        // 0.15% of 90 kg a week: 148.5 kcal a day.
        $t = self::targets(['target_weight' => 95.0, 'pace' => 'gently']);
        self::assertSame(2890, $t->calories);
        self::assertSame(0.13, $t->kgPerWeek);
        self::assertSame(155, $t->protein);
        self::assertSame(95, $t->fat);
        self::assertSame(355, $t->carbs);

        // 0.3% steadily: 297 kcal a day.
        self::assertSame(3040, self::targets(['target_weight' => 95.0, 'pace' => 'steadily'])->calories);
    }

    public function testATargetWithinAKilogramIsKeepingAndNeedsNoPace(): void
    {
        $t = self::targets(['target_weight' => 89.2]);
        self::assertSame(2750, $t->calories);
        self::assertSame(155, $t->protein, 'keeping, so 1.8 g a kg, not 2');

        $t = self::targets(['target_weight' => 90.8, 'pace' => 'steadily']);
        self::assertSame(2750, $t->calories, 'a pace left from before is ignored');
    }

    public function testCaloriesNeverGoBelowResting(): void
    {
        // A woman of 70, 150 cm, 50 kg, mostly sitting, not training, aiming for 40 kg steadily.
        // Resting: 500 + 937.5 − 350 − 161 = 926.5. Daily: × 1.2 = 1,111.8. Less 275 would be
        // 836.8, under resting.
        $t = self::targets([
            'sex' => 'female', 'birth_year' => 1957, 'height' => 150.0, 'weight' => 50.0,
            'target_weight' => 40.0, 'pace' => 'steadily', 'movement' => 'sitting',
        ], trainingDays: 0);
        self::assertSame(927, $t->resting);
        self::assertSame(1112, $t->daily);
        self::assertSame(930, $t->calories);
        self::assertSame(100, $t->protein, 'her own weight is under a BMI of 27, so 2 g a kg of 50');
        self::assertSame(30, $t->fat, '30% of 930 is 31 g; the floor is 0.6 g a kg, 30 g');
        self::assertSame(65, $t->carbs);
        self::assertSame(-0.17, $t->kgPerWeek, 'slower than she asked for, and the numbers say so');
    }

    public function testEachSexHasItsOwnConstant(): void
    {
        self::assertSame(1830, self::targets(['sex' => 'male'])->resting);
        self::assertSame(1664, self::targets(['sex' => 'female'])->resting);
        self::assertSame(1747, self::targets(['sex' => 'unsaid'])->resting, 'halfway between');
    }

    public function testMovementAndTrainingDaysRaiseTheDay(): void
    {
        self::assertSame(2196, self::targets(['movement' => 'sitting'], trainingDays: 0)->daily);
        self::assertSame(2379, self::targets([], trainingDays: 0)->daily);
        self::assertSame(2654, self::targets(['movement' => 'most'], trainingDays: 0)->daily);
        self::assertSame(2928, self::targets([], trainingDays: 6)->daily, '1.3 + 0.3');
    }

    public function testProteinForAHeavierPersonComesFromTheirWeightAtABmiOf27(): void
    {
        // 175 cm: 27 × 1.75² = 82.69 kg. 1.8 g a kg of that is 148.8; of 130 kg it would be 234.
        $t = self::targets(['height' => 175.0, 'weight' => 130.0]);
        self::assertSame(150, $t->protein);
    }

    public function testHigherProteinTradesSomeFat(): void
    {
        $t = self::targets(['macros' => ['style' => 'protein']]);
        self::assertSame(2750, $t->calories);
        self::assertSame(190, $t->protein, '2.2 g a kg of 87.48 is 192.5');
        self::assertSame(75, $t->fat, '25% of 2,750 is 76.4 g');
        self::assertSame(330, $t->carbs);
        self::assertSame('protein', $t->style->value);
    }

    public function testLowerCarbIsAQuarterOfTheCaloriesAndFatTakesTheRest(): void
    {
        $t = self::targets(['macros' => ['style' => 'low_carb']]);
        self::assertSame(2750, $t->calories);
        self::assertSame(155, $t->protein);
        self::assertSame(160, $t->fat, '(2,750 − 620 − 687.5) / 9 = 160.3');
        self::assertSame(175, $t->carbs);
    }

    public function testOwnNumbersAreUsedAsTyped(): void
    {
        $own = ['calories' => 2400, 'protein' => 180, 'carbs' => 240, 'fat' => 80];
        $t = self::targets(['macros' => ['style' => 'own', 'own' => $own]]);
        self::assertSame($own, ['calories' => $t->calories, 'protein' => $t->protein, 'carbs' => $t->carbs, 'fat' => $t->fat]);
        self::assertSame(2745, $t->daily, 'what the day burns is still worked out');
        self::assertSame(-0.31, $t->kgPerWeek);
        self::assertNull(Targets::from(self::answers(['macros' => ['style' => 'own']]), self::YEAR, 4), 'own, with no numbers');
    }

    public function testMacrosAddUpToTheCaloriesWithinRounding(): void
    {
        foreach (['balanced', 'protein', 'low_carb'] as $style) {
            foreach ([[], ['target_weight' => 80.0, 'pace' => 'steadily'], ['target_weight' => 95.0, 'pace' => 'gently']] as $goal) {
                $t = self::targets(['macros' => ['style' => $style]] + $goal);
                $sum = 4 * $t->protein + 4 * $t->carbs + 9 * $t->fat;
                self::assertLessThanOrEqual(35, abs($sum - $t->calories), "{$style}: {$sum} for {$t->calories}");
            }
        }
    }

    public function testNoTargetsUntilTheAnswersTheyNeedAreIn(): void
    {
        foreach (['sex', 'birth_year', 'height', 'weight', 'target_weight', 'movement', 'macros'] as $id) {
            $answers = self::answers([]);
            unset($answers[$id]);
            self::assertNull(Targets::from($answers, self::YEAR, 4), "without {$id}");
        }
        $moving = self::answers(['target_weight' => 80.0]);
        self::assertNull(Targets::from($moving, self::YEAR, 4), 'a target, but no pace');
    }

    public function testToArrayIsWhatTheAppGets(): void
    {
        self::assertSame([
            'calories'    => 2250,
            'protein'     => 175,
            'carbs'       => 220,
            'fat'         => 75,
            'style'       => 'balanced',
            'resting'     => 1830,
            'daily'       => 2745,
            'kg_per_week' => -0.45,
        ], self::targets(['target_weight' => 80.0, 'pace' => 'steadily'])->toArray());
    }

    /** @param array<string, mixed> $changes */
    private static function targets(array $changes, int $trainingDays = 4): Targets
    {
        $targets = Targets::from(self::answers($changes), self::YEAR, $trainingDays);
        self::assertNotNull($targets);
        return $targets;
    }

    /**
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    private static function answers(array $changes): array
    {
        return $changes + [
            'units'         => 'kg',
            'sex'           => 'male',
            'birth_year'    => 1987,
            'height'        => 180.0,
            'weight'        => 90.0,
            'target_weight' => 'none',
            'movement'      => 'some',
            'macros'        => ['style' => 'balanced'],
        ];
    }
}
