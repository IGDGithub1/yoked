<?php

declare(strict_types=1);

namespace Yoked\Tests;

use Yoked\Http\Response;
use Yoked\Tests\Support\TestCase;
use Yoked\Tests\Support\TestClient;
use Yoked\Workouts\Sync;

/**
 * The food log on the server: foods, favourites and weights through the sync queue, a day, and
 * the usuals. The clock stands at Monday 4 January 2027, noon UTC.
 */
final class FoodTest extends TestCase
{
    private const array OATS = [
        'name' => 'Porridge oats', 'serving' => '40 g', 'serving_g' => 40,
        'calories' => 150, 'protein' => 5, 'carbs' => 24, 'fibre' => 4, 'fat' => 3,
    ];
    private const array BANANA = [
        'name' => 'Banana', 'serving' => '1 medium', 'serving_g' => 118,
        'calories' => 105, 'protein' => 1.3, 'carbs' => 27, 'fibre' => 3.1, 'fat' => 0.4,
    ];
    private const array CAKE = [
        'name' => 'Birthday cake', 'serving' => '1 slice', 'serving_g' => null,
        'calories' => 350, 'protein' => null, 'carbs' => null, 'fibre' => null, 'fat' => null,
    ];

    private TestClient $browser;

    public function testFoodNeedsASignedInUser(): void
    {
        $b = $this->browser();
        $b->get('session');
        self::assertSame(401, $b->get('food/day')->status);
        self::assertSame(401, $b->get('food/usuals')->status);
        self::assertSame(401, $b->post('food/search', ['query' => 'an apple'])->status);
        self::assertSame(401, $b->get('food/barcode/5000112637922')->status);
    }

    public function testAnEmptyDay(): void
    {
        $this->signIn();
        $day = $this->day();
        self::assertSame('2027-01-04', $day['date']);
        self::assertSame('2027-01-04', $day['today']);
        self::assertSame(['breakfast' => [], 'lunch' => [], 'dinner' => [], 'snacks' => []], $day['meals']);
        self::assertSame(['calories' => 0, 'protein' => 0, 'carbs' => 0, 'fibre' => 0, 'fat' => 0], $day['totals']);
        self::assertNull($day['weight']);
        self::assertNull($day['targets'], 'no targets until the profile is done');
        self::assertStringContainsString('"meals":{"breakfast":[]', $this->browser->get('food/day')->body, 'an object, even when empty');

        self::assertSame('2026-12-25', $this->day('2026-12-25')['date']);
        self::assertSame(400, $this->browser->get('food/day', ['date' => '2027-02-30'])->status);
        self::assertSame(400, $this->browser->get('food/day', ['date' => 'yesterday'])->status);
    }

    public function testTheDayHasTheTargetsOnceTheProfileIsDone(): void
    {
        $this->signIn();
        $this->browser->put('profile', ['answers' => [
            'units' => 'kg', 'sex' => 'male', 'birth_year' => 1987, 'height' => 180, 'weight' => 90,
            'target_weight' => 80, 'pace' => 'steadily', 'movement' => 'some', 'macros' => ['style' => 'balanced'],
        ]]);
        $targets = $this->day()['targets'];
        self::assertIsArray($targets);
        self::assertSame(1880, $targets['calories'], 'as the profile test works it out');
    }

    public function testTodayIsThePersonsOwn(): void
    {
        $this->signIn();
        $this->db->run("UPDATE users SET timezone = 'Pacific/Auckland'");
        // Noon in London is one in the morning of the next day in Auckland.
        self::assertSame('2027-01-05', $this->day()['today']);
        self::assertSame('2027-01-05', $this->day()['date']);
        // And it can be logged for, though UTC is still on the 4th.
        self::assertSame([], $this->refused([$this->food(self::uuid(), ['date' => '2027-01-05'])]));
    }

    public function testFoodsAddUpByMeal(): void
    {
        $this->signIn();
        [$oats, $banana, $cake, $more] = [self::uuid(), self::uuid(), self::uuid(), self::uuid()];
        $this->sync([
            $this->food($oats, ['amount' => 1.5]),
            $this->food($banana, ['food' => self::BANANA, 'amount' => 59, 'unit' => 'g', 'source' => 'search']),
            $this->food($cake, ['food' => self::CAKE, 'meal' => 'snacks', 'source' => 'quick']),
            $this->food($more, ['meal' => 'lunch', 'source' => 'usual', 'at' => '2027-01-04T11:01:00.000Z']),
            $this->food(self::uuid(), ['date' => '2027-01-03']),
        ]);

        $day = $this->day();
        self::assertSame([$oats, $banana], array_column($day['meals']['breakfast'], 'id'), 'in the order they were added');
        self::assertSame([$more], array_column($day['meals']['lunch'], 'id'));
        self::assertSame([], $day['meals']['dinner']);
        self::assertSame([$cake], array_column($day['meals']['snacks'], 'id'));

        $first = $day['meals']['breakfast'][0];
        self::assertSame([
            'id' => $oats, 'meal' => 'breakfast', 'food' => self::OATS, 'amount' => 1.5, 'unit' => 'serving',
            // Whole numbers arrive as JSON integers.
            'eaten' => ['calories' => 225, 'protein' => 7.5, 'carbs' => 36, 'fibre' => 6, 'fat' => 4.5],
            'source' => 'hand', 'reference' => null, 'favourite' => false,
        ], $first);
        // Half the banana's 118 g serving.
        self::assertSame(['calories' => 52.5, 'protein' => 0.7, 'carbs' => 13.5, 'fibre' => 1.6, 'fat' => 0.2], $day['meals']['breakfast'][1]['eaten']);
        // Unknown macros count as nothing.
        self::assertSame(['calories' => 350, 'protein' => null, 'carbs' => null, 'fibre' => null, 'fat' => null], $day['meals']['snacks'][0]['eaten']);
        self::assertSame(['calories' => 777.5, 'protein' => 13.2, 'carbs' => 73.5, 'fibre' => 11.6, 'fat' => 7.7], $day['totals']);
    }

    public function testAFoodIsSavedOnceHoweverOftenItIsSent(): void
    {
        $this->signIn();
        $id = self::uuid();
        $change = $this->food($id);
        $this->sync([$change, $change]);
        $this->sync([$change]);
        self::assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM food_entries'));

        // A newer change wins; an older one that arrives late changes nothing.
        $this->sync([$this->food($id, ['amount' => 2, 'meal' => 'lunch', 'at' => '2027-01-04T11:30:00.000Z'])]);
        $this->sync([$this->food($id, ['amount' => 3, 'at' => '2027-01-04T11:15:00.000Z'])]);
        $entry = $this->day()['meals']['lunch'][0];
        self::assertSame([2, 'lunch'], [$entry['amount'], $entry['meal']]);
        self::assertSame('2027-01-04 11:00:00.000', $this->db->value('SELECT logged_at FROM food_entries'), 'when it was first added');

        // A phone whose clock runs fast is taken as sending now.
        $this->sync([$this->food($id, ['amount' => 4, 'meal' => 'lunch', 'at' => '2027-01-04T18:00:00.000Z'])]);
        self::assertSame(4, $this->day()['meals']['lunch'][0]['amount']);
        self::assertSame('2027-01-04 12:00:00.000', $this->db->value('SELECT changed_at FROM food_entries'));
    }

    public function testARemovedFoodStaysRemoved(): void
    {
        $this->signIn();
        $id = self::uuid();
        $this->sync([$this->food($id), ['type' => 'food_remove', 'id' => $id, 'at' => '2027-01-04T11:10:00.000Z']]);
        self::assertSame([], $this->day()['meals']['breakfast']);

        $this->sync([$this->food($id, ['amount' => 2, 'at' => '2027-01-04T11:20:00.000Z'])]);
        self::assertSame([], $this->day()['meals']['breakfast'], 'a later change cannot bring it back');
        self::assertSame(['calories' => 0, 'protein' => 0, 'carbs' => 0, 'fibre' => 0, 'fat' => 0], $this->day()['totals']);

        // Removing a food the server never had is fine: there is nothing to remove.
        self::assertSame([], $this->refused([['type' => 'food_remove', 'id' => self::uuid(), 'at' => '2027-01-04T12:00:00.000Z']]));
    }

    public function testAFoodCanOnlyBeChangedByItsOwner(): void
    {
        $this->signIn();
        $id = self::uuid();
        $this->sync([$this->food($id)]);

        $this->makeUser('alex@example.com', 'another good password', 'Alex');
        $this->browser = $this->browser();
        $this->browser->signIn('alex@example.com', 'another good password');
        self::assertSame([Sync::NOT_YOURS, Sync::NOT_YOURS], $this->refused([
            $this->food($id, ['amount' => 9, 'at' => '2027-01-04T11:30:00.000Z']),
            ['type' => 'food_remove', 'id' => $id, 'at' => '2027-01-04T11:30:00.000Z'],
        ]));
        self::assertSame([], $this->day()['meals']['breakfast']);
        self::assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM food_entries WHERE amount = 1 AND removed_at IS NULL'));
    }

    public function testEveryFoodChangeIsChecked(): void
    {
        $this->signIn();
        $food = static fn(array $over): array => [...self::OATS, ...$over];
        $errors = $this->refused([
            $this->food(self::uuid(), ['date' => '2027-02-30']),
            $this->food(self::uuid(), ['date' => '2027-01-06']),
            $this->food(self::uuid(), ['date' => '1999-12-31']),
            $this->food(self::uuid(), ['meal' => 'brunch']),
            $this->food(self::uuid(), ['food' => 'oats']),
            $this->food(self::uuid(), ['food' => $food(['name' => "  \n "])]),
            $this->food(self::uuid(), ['food' => $food(['name' => str_repeat('a', 201)])]),
            $this->food(self::uuid(), ['food' => $food(['serving' => ''])]),
            $this->food(self::uuid(), ['food' => $food(['serving_g' => 0])]),
            $this->food(self::uuid(), ['food' => $food(['calories' => null])]),
            $this->food(self::uuid(), ['food' => $food(['calories' => '150'])]),
            $this->food(self::uuid(), ['food' => $food(['protein' => -1])]),
            $this->food(self::uuid(), ['food' => $food(['fat' => 1001])]),
            $this->food(self::uuid(), ['unit' => 'cups']),
            $this->food(self::uuid(), ['amount' => 0]),
            $this->food(self::uuid(), ['amount' => 101]),
            $this->food(self::uuid(), ['amount' => 0.001]),
            $this->food(self::uuid(), ['food' => self::CAKE, 'amount' => 100, 'unit' => 'g']),
            $this->food(self::uuid(), ['amount' => 10001, 'unit' => 'g']),
            $this->food(self::uuid(), ['source' => 'magic']),
            $this->food(self::uuid(), ['reference' => '12345']),
            ['type' => 'favourite', 'id' => self::uuid(), 'at' => '2027-01-04T12:00:00.000Z', 'food' => self::OATS],
            ['type' => 'weight', 'id' => self::uuid(), 'at' => '2027-01-04T12:00:00.000Z', 'date' => '2027-01-04', 'kg' => 29],
            ['type' => 'weight', 'id' => self::uuid(), 'at' => '2027-01-04T12:00:00.000Z', 'kg' => 80],
        ]);
        self::assertSame([
            'Say which day, as YYYY-MM-DD.',
            'That day is still to come.',
            'That day is too long ago.',
            'A food goes in breakfast, lunch, dinner or snacks.',
            'A food needs its name, serving and numbers.',
            'A food needs a name.',
            'Keep the name of a food to 200 characters.',
            'A food needs its serving, such as "1 cup".',
            'The weight of a serving is more than 0 and at most 5000 g, or left empty.',
            'Calories are from 0 to 10000.',
            'Calories are from 0 to 10000.',
            'Protein is from 0 to 1000 g, or left empty.',
            'Fat is from 0 to 1000 g, or left empty.',
            'An amount is in servings or grams.',
            'An amount is more than 0 and at most 100 servings.',
            'An amount is more than 0 and at most 100 servings.',
            'An amount is more than 0 and at most 100 servings.',
            'Grams need the weight of a serving. Give that, or the amount in servings.',
            'An amount in grams is more than 0 and at most 10000.',
            'Say where the food came from: search, barcode, usual, hand or quick.',
            'A barcode is 8 to 14 digits.',
            'Say whether the food is starred.',
            'A weight is from 30 to 300 kg.',
            'Say which day, as YYYY-MM-DD.',
        ], $errors);
        self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM food_entries'));
    }

    public function testTextIsTidiedAndNumbersRounded(): void
    {
        $this->signIn();
        $this->sync([$this->food(self::uuid(), [
            'food'      => [...self::OATS, 'name' => "  Porridge \n oats ", 'calories' => 150.04, 'protein' => 5.06],
            'amount'    => 1.333,
            'reference' => '5000112637922',
            'source'    => 'barcode',
        ])]);
        $entry = $this->day()['meals']['breakfast'][0];
        self::assertSame(['Porridge oats', 150, 5.1, 1.33, '5000112637922'], [
            $entry['food']['name'], $entry['food']['calories'], $entry['food']['protein'], $entry['amount'], $entry['reference'],
        ]);
    }

    public function testAStarFindsTheFoodByItsNameAndServing(): void
    {
        $this->signIn();
        $this->sync([$this->food(self::uuid()), $this->food(self::uuid(), ['food' => self::BANANA])]);
        $this->sync([$this->star(['name' => 'porridge OATS'], true)]);

        $breakfast = $this->day()['meals']['breakfast'];
        self::assertSame([true, false], array_column($breakfast, 'favourite'), 'without regard to case');

        // Unstarred; then a star made before the unstar arrives late and changes nothing.
        $this->sync([$this->star([], false, '2027-01-04T11:30:00.000Z')]);
        $this->sync([$this->star([], true, '2027-01-04T11:15:00.000Z')]);
        self::assertSame([false, false], array_column($this->day()['meals']['breakfast'], 'favourite'));
        self::assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM food_favourites'));

        // Another serving is another food.
        $this->sync([$this->star(['serving' => '80 g', 'serving_g' => 80, 'calories' => 300], true, '2027-01-04T11:40:00.000Z')]);
        self::assertSame([false, false], array_column($this->day()['meals']['breakfast'], 'favourite'));
    }

    public function testUsualsAreFavouritesThenTheFoodsEatenMostOften(): void
    {
        $this->signIn();
        $this->sync([
            // Banana three times, the last in grams.
            $this->food(self::uuid(), ['food' => self::BANANA, 'date' => '2027-01-01', 'meal' => 'snacks']),
            $this->food(self::uuid(), ['food' => self::BANANA, 'date' => '2027-01-02']),
            $this->food(self::uuid(), ['food' => self::BANANA, 'date' => '2027-01-03', 'amount' => 150, 'unit' => 'g', 'at' => '2027-01-04T11:05:00.000Z']),
            // Oats twice, the second removed: once.
            $this->food(self::uuid(), ['date' => '2027-01-02', 'amount' => 2]),
            $remove = $this->food(self::uuid(), ['date' => '2027-01-03']),
            ['type' => 'food_remove', 'id' => $remove['id'], 'at' => '2027-01-04T11:10:00.000Z'],
            // Cake once, then (in other words) once more: the same food.
            $this->food(self::uuid(), ['food' => self::CAKE, 'meal' => 'dinner']),
            $this->food(self::uuid(), ['food' => [...self::CAKE, 'name' => 'birthday Cake'], 'meal' => 'dinner', 'at' => '2027-01-04T11:20:00.000Z']),
            // Eaten too long ago to be usual.
            $this->food(self::uuid(), ['food' => [...self::OATS, 'name' => 'Muesli'], 'date' => '2026-10-05']),
        ]);
        // Starred: muesli, not eaten lately, and oats (with the numbers it was starred with).
        $this->sync([
            $this->star(['name' => 'Muesli', 'calories' => 160], true),
            $this->star(['calories' => 155], true),
        ]);

        $usuals = $this->data($this->browser->get('food/usuals'))['usuals'];
        self::assertSame(['Muesli', 'Porridge oats', 'Banana', 'birthday Cake'], array_map(static fn(array $u): string => $u['food']['name'], $usuals));
        self::assertSame([true, true, false, false], array_column($usuals, 'favourite'));
        self::assertSame([0, 1, 3, 2], array_column($usuals, 'times'));
        self::assertSame([null, '2027-01-02', '2027-01-03', '2027-01-04'], array_column($usuals, 'last_eaten'));

        [$muesli, $oats, $banana, $cake] = $usuals;
        self::assertSame([160, 1, 'serving'], [$muesli['food']['calories'], $muesli['amount'], $muesli['unit']]);
        self::assertSame([155, 2, 'serving'], [$oats['food']['calories'], $oats['amount'], $oats['unit']], 'the amount last eaten');
        self::assertSame([150, 'g'], [$banana['amount'], $banana['unit']]);
        self::assertSame(['breakfast' => 2, 'lunch' => 0, 'dinner' => 0, 'snacks' => 1], $banana['meals']);
        self::assertSame(['breakfast' => 0, 'lunch' => 0, 'dinner' => 2, 'snacks' => 0], $cake['meals']);
        self::assertSame([...self::CAKE, 'name' => 'birthday Cake'], $cake['food'], 'as last logged');
    }

    public function testAWeightIsOneADay(): void
    {
        $this->signIn();
        $weight = static fn(float $kg, string $at, string $date = '2027-01-04'): array => [
            'type' => 'weight', 'id' => self::uuid(), 'at' => $at, 'date' => $date, 'kg' => $kg,
        ];
        $this->sync([$weight(82.4, '2027-01-04T07:00:00.000Z'), $weight(83, '2027-01-03T07:00:00.000Z', '2027-01-03')]);
        self::assertSame(82.4, $this->day()['weight']);
        self::assertSame(83, $this->day('2027-01-03')['weight']);

        // A newer weight replaces the day's; one entered earlier, sent late, does not.
        $this->sync([$weight(82.1, '2027-01-04T08:00:00.000Z')]);
        $this->sync([$weight(90, '2027-01-04T07:30:00.000Z')]);
        self::assertSame(82.1, $this->day()['weight']);
        self::assertSame(2, (int) $this->db->value('SELECT COUNT(*) FROM body_weights'));
    }

    // Helpers

    private function signIn(): void
    {
        $this->makeUser();
        $this->browser = $this->browser();
        $this->browser->signIn('sam@example.com', 'correct horse battery');
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function food(string $id, array $overrides = []): array
    {
        return [
            'type' => 'food', 'id' => $id, 'at' => '2027-01-04T11:00:00.000Z', 'date' => '2027-01-04',
            'meal' => 'breakfast', 'food' => self::OATS, 'amount' => 1, 'unit' => 'serving', 'source' => 'hand',
            ...$overrides,
        ];
    }

    /**
     * @param array<string, mixed> $food changes to the oats
     * @return array<string, mixed>
     */
    private function star(array $food, bool $starred, string $at = '2027-01-04T11:00:00.000Z'): array
    {
        return ['type' => 'favourite', 'id' => self::uuid(), 'at' => $at, 'food' => [...self::OATS, ...$food], 'starred' => $starred];
    }

    /** @return array<string, mixed> */
    private function day(?string $date = null): array
    {
        return $this->data($this->browser->get('food/day', $date === null ? [] : ['date' => $date]));
    }

    /** @param list<array<string, mixed>> $changes */
    private function sync(array $changes): void
    {
        self::assertSame([], $this->refused($changes));
    }

    /**
     * The reasons changes were refused, in order; saved ones leave nothing.
     *
     * @param list<mixed> $changes
     * @return list<string>
     */
    private function refused(array $changes): array
    {
        $response = $this->browser->post('sync', ['changes' => $changes]);
        self::assertSame(200, $response->status, $response->body);
        $results = $this->data($response)['results'];
        self::assertCount(count($changes), $results);
        return array_values(array_map(
            static fn(array $r): string => (string) ($r['error'] ?? ''),
            array_filter($results, static fn(array $r): bool => $r['status'] === 'refused'),
        ));
    }

    private static function uuid(): string
    {
        $hex = bin2hex(random_bytes(16));
        return sprintf('%s-%s-4%s-a%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 13, 3), substr($hex, 17, 3), substr($hex, 20, 12));
    }

    /** @return array<string, mixed> */
    private function data(Response $response): array
    {
        self::assertSame(200, $response->status, $response->body);
        $data = $response->data();
        self::assertIsArray($data, $response->body);
        /** @var array<string, mixed> $data */
        return $data;
    }
}
