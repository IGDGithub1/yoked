<?php

declare(strict_types=1);

namespace Yoked\Tests;

use Yoked\Exercises\ExerciseRecord;
use Yoked\Exercises\InvalidSeed;
use Yoked\Exercises\Seeder;
use Yoked\Exercises\SeedFile;
use Yoked\Tests\Support\TestCase;

final class ExerciseLibraryTest extends TestCase
{
    /** @return list<array<string, mixed>> the seed file as plain rows */
    private static function seedRows(): array
    {
        $json = file_get_contents(dirname(__DIR__) . '/database/seed/exercises.json');
        self::assertIsString($json);
        $rows = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        self::assertIsArray($rows);
        /** @var list<array<string, mixed>> $rows */
        return $rows;
    }

    /** @return list<ExerciseRecord> */
    private static function seedRecords(): array
    {
        return SeedFile::load(dirname(__DIR__) . '/database/seed/exercises.json');
    }

    public function testTheTestDatabaseHoldsTheWholeLibrary(): void
    {
        $rows = self::seedRows();
        $programmable = count(array_filter($rows, static fn(array $r): bool => $r['programmable'] === true));
        $aliases = array_sum(array_map(static fn(array $r): int => is_array($r['aliases']) ? count($r['aliases']) : 0, $rows));

        self::assertSame(count($rows), (int) $this->db->value('SELECT COUNT(*) FROM exercises'));
        self::assertSame($programmable, (int) $this->db->value('SELECT COUNT(*) FROM exercises WHERE programmable = 1'));
        self::assertSame($aliases, (int) $this->db->value('SELECT COUNT(*) FROM exercise_aliases'));
        self::assertGreaterThan(150, $programmable);
    }

    public function testARowKeepsEveryFieldTheAppReads(): void
    {
        $row = $this->db->one('SELECT * FROM exercises WHERE slug = ?', ['back-squat']);
        self::assertNotNull($row);
        self::assertSame('Back Squat', $row['name']);
        self::assertSame('strength', $row['category']);
        self::assertSame('squat', $row['pattern']);
        self::assertSame('weight', $row['load_type']);
        self::assertSame('quadriceps', $row['primary_muscle']);
        self::assertSame(['barbell', 'rack'], json_decode((string) $row['equipment'], true));
        self::assertSame(1, (int) $row['programmable']);

        $alias = $this->db->one(
            'SELECT e.slug FROM exercise_aliases a JOIN exercises e ON e.id = a.exercise_id WHERE a.alias = ?',
            ['Pullups'],
        );
        self::assertSame(['slug' => 'pull-up'], $alias);
    }

    public function testSeedingAgainChangesNothing(): void
    {
        $this->rolledBack(function (): void {
            $report = (new Seeder($this->db))->seed(self::seedRecords());
            self::assertSame([0, 0, 0], [$report->added, $report->updated, $report->removed]);
        });
    }

    public function testAChangedFileAddsUpdatesAndRemovesByslug(): void
    {
        $squatId = $this->db->value('SELECT id FROM exercises WHERE slug = ?', ['back-squat']);
        $pullUpId = (int) $this->db->value('SELECT id FROM exercises WHERE slug = ?', ['pull-up']);

        $this->rolledBack(function () use ($squatId, $pullUpId): void {
            $rows = self::seedRows();
            $rows = array_values(array_filter($rows, static fn(array $r): bool => $r['slug'] !== 'pull-up'));
            foreach ($rows as &$row) {
                if ($row['slug'] === 'back-squat') {
                    $row['name'] = 'Barbell Back Squat';
                    $row['cues'] = ['Brace before you descend.', 'Drive the floor away.'];
                }
            }
            unset($row);
            $rows[] = [
                'slug' => 'test-press', 'name' => 'Test Press', 'category' => 'strength', 'pattern' => 'vertical_push',
                'level' => 'beginner', 'load_type' => 'weight', 'equipment' => ['dumbbell'],
                'primary_muscles' => ['shoulders'], 'secondary_muscles' => ['triceps'], 'aliases' => ['Pressy'],
                'programmable' => true, 'cues' => ['Stand tall.', 'Press straight up.'],
                'instructions' => ['Hold the dumbbells at your shoulders.', 'Press them straight up.', 'Lower them slowly.'],
                'source' => null,
            ];

            $report = (new Seeder($this->db))->seed(SeedFile::parse(json_encode($rows, JSON_THROW_ON_ERROR)));

            self::assertSame([1, 1, 1], [$report->added, $report->updated, $report->removed]);
            $squat = $this->db->one('SELECT id, name, cues FROM exercises WHERE slug = ?', ['back-squat']);
            self::assertNotNull($squat);
            self::assertSame($squatId, $squat['id'], 'an exercise keeps its id when it changes');
            self::assertSame('Barbell Back Squat', $squat['name']);
            self::assertSame(['Brace before you descend.', 'Drive the floor away.'], json_decode((string) $squat['cues'], true));
            self::assertNull($this->db->value('SELECT id FROM exercises WHERE slug = ?', ['pull-up']));
            self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM exercise_aliases WHERE exercise_id = ?', [$pullUpId]));
            self::assertSame('test-press', $this->db->value(
                'SELECT e.slug FROM exercise_aliases a JOIN exercises e ON e.id = a.exercise_id WHERE a.alias = ?',
                ['Pressy'],
            ));
        });
    }

    public function testAFailedSeedChangesNothing(): void
    {
        $records = self::seedRecords();
        $first = $records[0];
        // Two exercises with one name get past no check but the database's.
        $records[] = new ExerciseRecord(
            'a-copy', $first->name, $first->category, $first->pattern, $first->level, $first->loadType,
            [], null, [], [], false, [], [], null, null,
        );
        $before = (int) $this->db->value('SELECT COUNT(*) FROM exercises');

        try {
            (new Seeder($this->db))->seed($records);
            self::fail('A duplicate name should stop the seed.');
        } catch (\PDOException) {
        }

        self::assertSame($before, (int) $this->db->value('SELECT COUNT(*) FROM exercises'));
        self::assertNull($this->db->value('SELECT id FROM exercises WHERE slug = ?', ['a-copy']));
    }

    /**
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    private static function row(array $changes = []): array
    {
        return [...[
            'slug' => 'row-press', 'name' => 'Row Press', 'category' => 'strength', 'pattern' => 'horizontal_push',
            'level' => null, 'load_type' => 'weight', 'equipment' => ['barbell', 'bench'],
            'primary_muscles' => ['chest'], 'secondary_muscles' => ['triceps'], 'aliases' => [],
            'programmable' => false, 'cues' => [],
            'instructions' => ['Lie on the bench under the bar.', 'Lower the bar to your chest.', 'Press it back up.'],
            'source' => ['dataset' => 'test', 'id' => 'Row_Press'],
        ], ...$changes];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<string>
     */
    private static function problems(array $rows): array
    {
        try {
            SeedFile::parse(json_encode($rows, JSON_THROW_ON_ERROR));
        } catch (InvalidSeed $e) {
            return $e->problems;
        }
        self::fail('The file should have been refused.');
    }

    public function testAValidRowParses(): void
    {
        $records = SeedFile::parse(json_encode([self::row()], JSON_THROW_ON_ERROR));

        self::assertCount(1, $records);
        self::assertSame('Row Press', $records[0]->name);
        self::assertNull($records[0]->level);
        self::assertSame(['Lie on the bench under the bar.', 'Lower the bar to your chest.', 'Press it back up.'], $records[0]->instructions);
        self::assertSame('Row_Press', $records[0]->sourceId);
    }

    public function testEveryBadFieldIsReported(): void
    {
        $problems = self::problems([self::row([
            'slug' => 'Bad Slug',
            'pattern' => 'shove',
            'equipment' => ['barbell', 'barbell'],
            'primary_muscles' => ['chest'],
            'secondary_muscles' => ['chest'],
            'programmable' => 'yes',
        ])]);

        self::assertSame([
            'Bad Slug: slug must be lowercase letters and digits joined by single hyphens',
            'Bad Slug: pattern "shove" is not one of the known values',
            'Bad Slug: equipment lists barbell twice',
            'Bad Slug: secondary_muscles repeats the primary muscle chest',
            'Bad Slug: programmable must be true or false',
        ], $problems);
    }

    public function testMissingAndUnknownFieldsAreReported(): void
    {
        $row = self::row(['mechanic' => 'compound']);
        unset($row['cues']);

        self::assertSame(['row-press: missing field cues', 'row-press: unknown field mechanic'], self::problems([$row]));
    }

    public function testOnlyStrengthCoreAndCardioCanBeProgrammable(): void
    {
        $problems = self::problems([self::row(['category' => 'mobility', 'programmable' => true, 'cues' => ['Go slow.', 'Breathe out.']])]);

        self::assertSame(['row-press: a mobility exercise cannot be programmable'], $problems);
    }

    public function testProgrammableExercisesHaveTwoOrThreeShortCues(): void
    {
        $long = str_repeat('Slow ', 16) . 'down.';
        $problems = self::problems([
            self::row(['programmable' => true]),
            self::row(['slug' => 'a', 'name' => 'A', 'programmable' => true, 'cues' => ['Brace.', 'Lower slowly', 'brace.']]),
            self::row(['slug' => 'b', 'name' => 'B', 'cues' => ['One.', 'Two.', 'Three.', 'Four.']]),
            self::row(['slug' => 'c', 'name' => 'C', 'cues' => [$long]]),
        ]);

        self::assertSame([
            'row-press: a programmable exercise has 2 or 3 cues; there are 0',
            'a: the cue "Lower slowly" must be one line ending in a full stop',
            'a: the cue "brace." is there twice',
            'b: cues holds at most 3; there are 4',
            'c: cues is longer than 80 characters',
        ], $problems);

        // An exercise programs never use may have none.
        self::assertCount(1, SeedFile::parse(json_encode([self::row()], JSON_THROW_ON_ERROR)));
    }

    public function testProgrammableExercisesHaveThreeToSixShortSteps(): void
    {
        $cues = ['Brace.', 'Press up.'];
        $long = str_repeat('Lower the bar slowly ', 12) . 'to your chest.';
        $problems = self::problems([
            self::row(['programmable' => true, 'cues' => $cues, 'instructions' => ['Lie down.', 'Press.']]),
            self::row(['slug' => 'a', 'name' => 'A', 'programmable' => true, 'cues' => $cues,
                'instructions' => ['Lie down.', $long, 'Press it up', 'lie down.']]),
            self::row(['slug' => 'b', 'name' => 'B', 'source' => ['dataset' => 'test', 'id' => 'B', 'instructions' => ['Press.']]]),
        ]);

        self::assertSame([
            'row-press: a programmable exercise has 3 to 6 steps; there are 2',
            'a: step 2 is longer than 250 characters',
            'a: step 3 must be one line ending in a full stop',
            'a: step 4 repeats an earlier step',
            'b: source.instructions has moved to instructions',
        ], $problems);

        // An exercise programs never use keeps its dataset's steps, however long, or has none.
        $records = SeedFile::parse(json_encode([
            self::row(['instructions' => [$long, 'Press it up']]),
            self::row(['slug' => 'c', 'name' => 'C', 'instructions' => []]),
        ], JSON_THROW_ON_ERROR));
        self::assertCount(2, $records);
    }

    public function testBandAndAssistedExercisesNeedSomethingToLogWith(): void
    {
        $problems = self::problems([
            self::row(['load_type' => 'band', 'equipment' => ['bench']]),
            self::row(['slug' => 'a', 'name' => 'A', 'load_type' => 'assisted', 'equipment' => ['pull_up_bar']]),
            self::row(['slug' => 'b', 'name' => 'B', 'load_type' => 'band', 'equipment' => ['resistance_band']]),
            self::row(['slug' => 'c', 'name' => 'C', 'load_type' => 'assisted', 'equipment' => ['pull_up_bar', 'resistance_band']]),
            self::row(['slug' => 'd', 'name' => 'D', 'load_type' => 'assisted', 'equipment' => ['assisted_machine']]),
        ]);

        self::assertSame([
            'row-press: a band exercise needs resistance_band in its equipment',
            'a: an assisted exercise needs assisted_machine or resistance_band in its equipment',
        ], $problems);
    }

    public function testNamesAndAliasesMustPointAtOneExercise(): void
    {
        $problems = self::problems([
            self::row(['aliases' => ['Floor Press']]),
            self::row(['slug' => 'row-press-2', 'name' => 'ROW PRESS']),
            self::row(['slug' => 'floor-press', 'name' => 'Floor Press', 'aliases' => ['Bench Thing']]),
            self::row(['slug' => 'other', 'name' => 'Other', 'aliases' => ['bench thing']]),
        ]);

        self::assertSame([
            'row-press-2: the name "ROW PRESS" is also the name of row-press',
            'row-press: the alias "Floor Press" is the name of floor-press',
            'other: the alias "bench thing" is also an alias of floor-press',
        ], $problems);
    }

    public function testAFileThatIsNotAListIsRefused(): void
    {
        $this->expectException(InvalidSeed::class);
        $this->expectExceptionMessage('The file must hold a list of exercises.');

        SeedFile::parse('{"slug": "x"}');
    }
}
