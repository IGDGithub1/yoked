<?php

declare(strict_types=1);

namespace Yoked\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yoked\Quiz\WeightUnit;
use Yoked\Workouts\Band;
use Yoked\Workouts\Best;
use Yoked\Workouts\SetKind;
use Yoked\Workouts\SetValues;
use Yoked\Workouts\Workouts;

/** The rules of logging that need no database: what each exercise asks for, the checks, bests. */
final class WorkoutRulesTest extends TestCase
{
    public function testEveryProgrammableExerciseHasAKindAndTheSpecsCounts(): void
    {
        $file = json_decode((string) file_get_contents(__DIR__ . '/../database/seed/exercises.json'), true);
        self::assertIsArray($file);
        /** @var list<array{programmable?: bool, load_type: string, category: string, equipment: list<string>}> $rows */
        $rows = $file['exercises'] ?? $file;
        $counts = [];
        foreach ($rows as $e) {
            if ($e['programmable'] ?? false) {
                $kind = SetKind::for($e['load_type'], $e['category'], $e['equipment']);
                $key = $kind->value . '/' . ($kind->weightMeans($e['equipment']) ?? '-');
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }
        ksort($counts);
        // The table in docs/specs/02-gym-mode.md, "What each exercise asks for".
        self::assertSame([
            'assist_band/-'             => 1,
            'assist_weight/help'        => 1,
            'band_reps/-'               => 11,
            'cardio/-'                  => 11,
            'carry/per_hand'            => 2,
            'hold/-'                    => 3,
            'reps/-'                    => 42,
            'weight_reps/ball'          => 2,
            'weight_reps/machine'       => 38,
            'weight_reps/one_dumbbell'  => 34,
            'weight_reps/one_kettlebell' => 6,
            'weight_reps/plates_added'  => 4,
            'weight_reps/total'         => 23,
        ], $counts);
    }

    public function testTheKindDecidesWhatASetRecords(): void
    {
        self::assertSame(SetKind::WeightReps, SetKind::for('weight', 'strength', ['barbell']));
        self::assertSame(SetKind::BandReps, SetKind::for('band', 'strength', ['resistance_band']));
        self::assertSame(SetKind::Reps, SetKind::for('bodyweight', 'strength', []));
        self::assertSame(SetKind::AssistWeight, SetKind::for('assisted', 'strength', ['assisted_machine']));
        self::assertSame(SetKind::AssistBand, SetKind::for('assisted', 'strength', ['resistance_band', 'pull_up_bar']));
        self::assertSame(SetKind::Hold, SetKind::for('time', 'strength', []));
        self::assertSame(SetKind::Cardio, SetKind::for('time', 'cardio', ['rowing_machine']));
        self::assertSame(SetKind::Carry, SetKind::for('distance', 'strongman', ['dumbbell']));

        // The Smith machine has a bar, but its bars weigh different amounts: count the plates.
        self::assertSame('plates_added', SetKind::WeightReps->weightMeans(['smith_machine', 'barbell']));
        self::assertSame('total', SetKind::WeightReps->weightMeans(['trap_bar']));
        self::assertSame('one_dumbbell', SetKind::WeightReps->weightMeans(['dumbbell', 'bench']));
        self::assertSame('machine', SetKind::WeightReps->weightMeans(['cable']));
        self::assertSame('per_hand', SetKind::Carry->weightMeans(['dumbbell']));
        self::assertSame('help', SetKind::AssistWeight->weightMeans(['assisted_machine']));
        self::assertNull(SetKind::Reps->weightMeans(['barbell']));
        self::assertNull(SetKind::BandReps->weightMeans(['resistance_band']));
        self::assertFalse(SetKind::Cardio->hasBests());
    }

    /** @return iterable<string, array{SetKind, array<string, mixed>, string}> */
    public static function refusedSets(): iterable
    {
        yield 'no unit' => [SetKind::WeightReps, ['weight' => 60, 'reps' => 5], 'Say whether the weight is in lb or kg.'];
        yield 'unknown unit' => [SetKind::WeightReps, ['weight' => 60, 'unit' => 'stone', 'reps' => 5], 'Say whether the weight is in lb or kg.'];
        yield 'no weight' => [SetKind::WeightReps, ['unit' => 'kg', 'reps' => 5], 'Enter a weight from 0 to 700 kg, with at most two decimals.'];
        yield 'weight as text' => [SetKind::WeightReps, ['weight' => '60', 'unit' => 'kg', 'reps' => 5], 'Enter a weight from 0 to 700 kg, with at most two decimals.'];
        yield 'negative' => [SetKind::WeightReps, ['weight' => -1, 'unit' => 'kg', 'reps' => 5], 'Enter a weight from 0 to 700 kg, with at most two decimals.'];
        yield 'three decimals' => [SetKind::WeightReps, ['weight' => 20.125, 'unit' => 'kg', 'reps' => 5], 'Enter a weight from 0 to 700 kg, with at most two decimals.'];
        yield 'too heavy in lb' => [SetKind::WeightReps, ['weight' => 1500.5, 'unit' => 'lb', 'reps' => 5], 'Enter a weight from 0 to 1500 lb, with at most two decimals.'];
        yield 'no reps' => [SetKind::WeightReps, ['weight' => 60, 'unit' => 'kg'], 'Enter the reps, from 0 to 100.'];
        yield 'reps as a fraction' => [SetKind::Reps, ['reps' => 5.5], 'Enter the reps, from 0 to 100.'];
        yield 'negative reps' => [SetKind::Reps, ['reps' => -1], 'Enter the reps, from 0 to 100.'];
        yield 'reps left of 5' => [SetKind::Reps, ['reps' => 5, 'rir' => 5], 'Reps left is 0, 1, 2, 3 or 4 or more.'];
        yield 'no band' => [SetKind::BandReps, ['reps' => 12], 'Choose the band: light, medium, heavy or extra heavy.'];
        yield 'unknown band' => [SetKind::AssistBand, ['band' => 'purple', 'reps' => 6], 'Choose the band: light, medium, heavy or extra heavy.'];
        yield 'a weight on a band' => [SetKind::BandReps, ['band' => 'light', 'reps' => 12, 'weight' => 5], 'This exercise does not record a weight.'];
        yield 'a unit on bodyweight' => [SetKind::Reps, ['reps' => 12, 'unit' => 'kg'], 'This exercise does not record a weight.'];
        yield 'reps on a hold' => [SetKind::Hold, ['seconds' => 30, 'reps' => 1], 'This exercise does not record reps.'];
        yield 'reps left on a carry' => [SetKind::Carry, ['weight' => 20, 'unit' => 'kg', 'metres' => 40, 'rir' => 1], 'This exercise does not record reps left.'];
        yield 'a distance on cardio' => [SetKind::Cardio, ['seconds' => 600, 'metres' => 1000], 'This exercise does not record a distance.'];
        yield 'a band on weights' => [SetKind::WeightReps, ['weight' => 60, 'unit' => 'kg', 'reps' => 5, 'band' => 'light'], 'This exercise does not record a band.'];
        yield 'a hold of 0' => [SetKind::Hold, ['seconds' => 0], 'Enter a time of up to 10 minutes.'];
        yield 'a hold of 11 minutes' => [SetKind::Hold, ['seconds' => 660], 'Enter a time of up to 10 minutes.'];
        yield 'cardio of 4 hours' => [SetKind::Cardio, ['seconds' => 14400], 'Enter a time of up to 3 hours.'];
        yield 'a carry of 0 metres' => [SetKind::Carry, ['weight' => 20, 'unit' => 'kg', 'metres' => 0], 'Enter a distance from 1 to 1000 metres.'];
    }

    /** @param array<string, mixed> $input */
    #[DataProvider('refusedSets')]
    public function testASetIsRefusedWithAPlainReason(SetKind $kind, array $input, string $reason): void
    {
        self::assertSame($reason, SetValues::check($kind, $input));
    }

    public function testAGoodSetIsKept(): void
    {
        $set = SetValues::check(SetKind::WeightReps, ['weight' => 102.25, 'unit' => 'lb', 'reps' => 8, 'rir' => 2, 'band' => null]);
        self::assertInstanceOf(SetValues::class, $set);
        self::assertSame(['weight' => 102.25, 'unit' => 'lb', 'band' => null, 'reps' => 8, 'seconds' => null, 'metres' => null, 'rir' => 2], $set->toArray());
        self::assertEqualsWithDelta(46.38, $set->kilograms(), 0.01);

        self::assertInstanceOf(SetValues::class, SetValues::check(SetKind::WeightReps, ['weight' => 0, 'unit' => 'kg', 'reps' => 0]));
        self::assertInstanceOf(SetValues::class, SetValues::check(SetKind::WeightReps, ['weight' => 700, 'unit' => 'kg', 'reps' => 100]));
        self::assertInstanceOf(SetValues::class, SetValues::check(SetKind::AssistBand, ['band' => 'extra_heavy', 'reps' => 5]));
        self::assertInstanceOf(SetValues::class, SetValues::check(SetKind::Cardio, ['seconds' => 10800]));
        self::assertInstanceOf(SetValues::class, SetValues::check(SetKind::Carry, ['weight' => 24, 'unit' => 'kg', 'metres' => 40]));
    }

    public function testABestIsASetNoEarlierSetMatchesOrBeats(): void
    {
        $kg = static fn(float $weight, int $reps): SetValues => new SetValues($weight, WeightUnit::Kilograms, reps: $reps);
        $earlier = [$kg(60, 10), $kg(70, 5)];

        self::assertFalse(Best::isBest(SetKind::WeightReps, $kg(60, 10), []), 'the first set ever has nothing to beat');
        self::assertTrue(Best::isBest(SetKind::WeightReps, $kg(60, 11), $earlier), 'more reps');
        self::assertTrue(Best::isBest(SetKind::WeightReps, $kg(65, 8), $earlier), 'between the two');
        self::assertTrue(Best::isBest(SetKind::WeightReps, $kg(72.5, 1), $earlier), 'more weight');
        self::assertFalse(Best::isBest(SetKind::WeightReps, $kg(60, 10), $earlier), 'a repeat');
        self::assertFalse(Best::isBest(SetKind::WeightReps, $kg(65, 5), $earlier), 'beaten by 70 x 5');
        self::assertFalse(Best::isBest(SetKind::WeightReps, $kg(80, 0), $earlier), 'a failed rep');

        // Units are compared in kilograms, with room for rounding: 132.28 lb is 60 kg.
        $lb = new SetValues(132.28, WeightUnit::Pounds, reps: 10);
        self::assertFalse(Best::isBest(SetKind::WeightReps, $lb, $earlier));
        self::assertTrue(Best::isBest(SetKind::WeightReps, new SetValues(135, WeightUnit::Pounds, reps: 10), $earlier));

        // On an assisted machine, less help is progress.
        self::assertTrue(Best::isBest(SetKind::AssistWeight, $kg(20, 8), [$kg(25, 8)]));
        self::assertFalse(Best::isBest(SetKind::AssistWeight, $kg(30, 8), [$kg(25, 8)]));
        $band = static fn(Band $band, int $reps): SetValues => new SetValues(band: $band, reps: $reps);
        self::assertTrue(Best::isBest(SetKind::AssistBand, $band(Band::Light, 6), [$band(Band::Heavy, 6)]));
        self::assertTrue(Best::isBest(SetKind::BandReps, $band(Band::Heavy, 6), [$band(Band::Light, 6)]));
        self::assertFalse(Best::isBest(SetKind::BandReps, $band(Band::Light, 6), [$band(Band::Heavy, 6)]));

        self::assertTrue(Best::isBest(SetKind::Hold, new SetValues(seconds: 45), [new SetValues(seconds: 40)]));
        self::assertTrue(Best::isBest(SetKind::Carry, new SetValues(24, WeightUnit::Kilograms, metres: 50), [new SetValues(24, WeightUnit::Kilograms, metres: 40)]));
        self::assertFalse(Best::isBest(SetKind::Cardio, new SetValues(seconds: 1200), [new SetValues(seconds: 600)]), 'cardio time is not a best');
    }

    public function testTheFrontierKeepsOnlySetsNothingElseCovers(): void
    {
        $kg = static fn(float $weight, int $reps): SetValues => new SetValues($weight, WeightUnit::Kilograms, reps: $reps);
        $first = $kg(60, 10);
        $frontier = Best::frontier(SetKind::WeightReps, [$first, $kg(70, 5), $kg(60, 8), $kg(60, 10), $kg(65, 5)]);
        self::assertSame([[60.0, 10], [70.0, 5]], array_map(static fn(SetValues $s): array => [$s->weight, $s->reps], $frontier));
        self::assertSame($first, $frontier[0], 'of two equal sets, the first is kept');

        $top = Best::top(SetKind::WeightReps, $frontier);
        self::assertNotNull($top);
        self::assertSame([70.0, 5], [$top->weight, $top->reps]);
        self::assertSame(Band::Light, Best::top(SetKind::AssistBand, [new SetValues(band: Band::Heavy, reps: 8), new SetValues(band: Band::Light, reps: 3)])?->band);
        self::assertSame([], Best::frontier(SetKind::Cardio, [new SetValues(seconds: 600)]));
        self::assertNull(Best::top(SetKind::Hold, []));
    }

    public function testTheWeekOfTheProgram(): void
    {
        self::assertNull(Workouts::weekOf(null, '2027-01-04'));
        self::assertNull(Workouts::weekOf('2027-01-04', '2027-01-03'), 'before it starts');
        self::assertSame(1, Workouts::weekOf('2027-01-04', '2027-01-04'));
        self::assertSame(1, Workouts::weekOf('2027-01-04', '2027-01-10'));
        self::assertSame(2, Workouts::weekOf('2027-01-04', '2027-01-11'));
        self::assertSame(4, Workouts::weekOf('2027-01-04', '2027-01-31'));
        self::assertNull(Workouts::weekOf('2027-01-04', '2027-02-01'), 'after week 4');
        // Across the change to summer time, days still count whole.
        self::assertSame(2, Workouts::weekOf('2027-03-22', '2027-03-29'));
    }
}
