<?php

declare(strict_types=1);

namespace Yoked\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Psr\Http\Message\RequestInterface;
use Yoked\Ai\ClaudeUnavailable;
use Yoked\Food\Food;
use Yoked\Food\FoodFactsUnavailable;
use Yoked\Food\FoodSearch;
use Yoked\Food\OpenFoodFacts;
use Yoked\Food\Packet;
use Yoked\Http\Response;
use Yoked\Tests\Support\FakeClaude;
use Yoked\Tests\Support\TestCase;
use Yoked\Tests\Support\TestClient;

/**
 * Finding foods: search by Claude (FakeClaude answers) and barcodes (a fake Open Food Facts).
 * Nothing here reaches the internet.
 */
final class FoodSearchTest extends TestCase
{
    private const array CHICKEN = [
        'name' => 'Chicken breast, grilled', 'serving' => '6 oz', 'serving_g' => 170,
        'calories' => 280, 'protein' => 52.7, 'carbs' => 0, 'fibre' => 0, 'fat' => 6.1, 'alcohol' => 0,
    ];
    private const array RICE = [
        'name' => 'White rice, cooked', 'serving' => '1 cup', 'serving_g' => 158,
        'calories' => 205, 'protein' => 4.3, 'carbs' => 44.5, 'fibre' => 0.6, 'fat' => 0.4, 'alcohol' => 0,
    ];
    private const array BEER = [
        'name' => 'Beer', 'serving' => '12 fl oz', 'serving_g' => 356,
        'calories' => 153, 'protein' => 1.6, 'carbs' => 12.6, 'fibre' => 0, 'fat' => 0, 'alcohol' => 13.9,
    ];

    private TestClient $browser;

    public function testASearchFindsEachFoodNamed(): void
    {
        $this->signIn();
        $this->claude->queue(FakeClaude::json(['foods' => [self::CHICKEN, self::RICE]], 400, 300));

        $foods = $this->data($this->browser->post('food/search', ['query' => "  6 oz chicken and\na cup of rice "]))['foods'];
        $withoutAlcohol = static fn(array $f): array => array_diff_key($f, ['alcohol' => 0]);
        self::assertSame([$withoutAlcohol(self::CHICKEN), $withoutAlcohol(self::RICE)], $foods);

        $request = $this->claude->requests[0];
        self::assertSame('food_search', $request->purpose);
        self::assertSame('low', $request->effort, 'recall, not reasoning');
        self::assertSame(FoodSearch::MAX_TOKENS, $request->maxTokens);
        self::assertSame([FoodSearch::SYSTEM], $request->system);
        self::assertSame([['role' => 'user', 'content' => '6 oz chicken and a cup of rice']], $request->messages);
        self::assertSame(FoodSearch::schema(), $request->schema);

        $call = $this->db->one('SELECT user_id, program_id, purpose, status, input_tokens, output_tokens FROM ai_calls');
        self::assertSame([1, null, 'food_search', 'ok', 400, 300], array_values((array) $call));
    }

    public function testFoodsWhoseNumbersDoNotAddUpAreDropped(): void
    {
        $this->signIn();
        $this->claude->queue(FakeClaude::json(['foods' => [
            self::BEER,
            [...self::RICE, 'calories' => 410],
            [...self::RICE, 'protein' => -1],
            [...self::RICE, 'fibre' => 46],
            [...self::RICE, 'serving_g' => 30],
            [...self::RICE, 'serving_g' => 0],
            [...self::RICE, 'name' => ' '],
            [...self::RICE, 'calories' => '205'],
            'rice',
        ]]));
        $foods = $this->data($this->browser->post('food/search', ['query' => 'a beer and some rice']))['foods'];
        self::assertSame(['Beer'], array_column($foods, 'name'), 'alcohol counts towards the calories');
    }

    public function testTheChecksAllowForLabelsAndFibre(): void
    {
        // Fibre holds about 2 kcal a gram, not 4.
        self::assertInstanceOf(Food::class, FoodSearch::plausible([
            'name' => 'Raspberries', 'serving' => '1 cup', 'serving_g' => 123,
            'calories' => 64, 'protein' => 1.5, 'carbs' => 14.7, 'fibre' => 8, 'fat' => 0.8, 'alcohol' => 0,
        ]));
        // Nothing in black coffee, and a few calories off is not a mismatch.
        self::assertInstanceOf(Food::class, FoodSearch::plausible([
            'name' => 'Black coffee', 'serving' => '1 cup', 'serving_g' => 240,
            'calories' => 2, 'protein' => 0.3, 'carbs' => 0, 'fibre' => 0, 'fat' => 0, 'alcohol' => 0,
        ]));
        // Oil weighs what its fat weighs.
        self::assertInstanceOf(Food::class, FoodSearch::plausible([
            'name' => 'Olive oil', 'serving' => '1 tbsp', 'serving_g' => 13.5,
            'calories' => 119, 'protein' => 0, 'carbs' => 0, 'fibre' => 0, 'fat' => 13.5, 'alcohol' => 0,
        ]));
        self::assertSame('more grams than the serving weighs', FoodSearch::plausible([
            'name' => 'Olive oil', 'serving' => '1 tbsp', 'serving_g' => 10,
            'calories' => 119, 'protein' => 0, 'carbs' => 0, 'fibre' => 0, 'fat' => 13.5, 'alcohol' => 0,
        ]));
        $long = FoodSearch::plausible([...self::RICE, 'name' => str_repeat('a', 250), 'serving' => str_repeat('b ', 40)]);
        self::assertInstanceOf(Food::class, $long);
        self::assertSame([200, 59], [mb_strlen($long->name), mb_strlen($long->serving)], 'cut to fit');
    }

    public function testNothingFoundIsAnEmptyList(): void
    {
        $this->signIn();
        $this->claude->queue(FakeClaude::json(['foods' => []]), FakeClaude::refusal());
        self::assertSame([], $this->data($this->browser->post('food/search', ['query' => 'a pair of socks']))['foods']);
        self::assertSame([], $this->data($this->browser->post('food/search', ['query' => 'something odd']))['foods']);
        self::assertSame(['ok', 'refused'], array_column($this->db->all('SELECT status FROM ai_calls ORDER BY id'), 'status'));
    }

    public function testASearchThatFailsSaysWhatToDoInstead(): void
    {
        $this->signIn();
        $this->claude->queue(
            FakeClaude::cutOff(),
            new ClaudeUnavailable('Connection refused'),
            FakeClaude::json(['meals' => []]),
            FakeClaude::json('not an object'),
        );
        for ($i = 0; $i < 4; $i++) {
            $response = $this->browser->post('food/search', ['query' => 'an apple']);
            self::assertSame(503, $response->status, "attempt {$i}");
            self::assertSame('Searching is not working right now. Add it by hand, or from your usuals.', $this->error($response));
        }
        self::assertSame(4, (int) $this->db->value('SELECT COUNT(*) FROM ai_calls'), 'every call is logged');
    }

    public function testASearchNeedsWords(): void
    {
        $this->signIn();
        self::assertSame('Type what you ate.', $this->error($this->browser->post('food/search', ['query' => " \n "])));
        self::assertSame('Type what you ate.', $this->error($this->browser->post('food/search', ['query' => 42])));
        self::assertSame(
            'Keep it to 200 characters: a meal at a time.',
            $this->error($this->browser->post('food/search', ['query' => str_repeat('rice ', 41)])),
        );
        self::assertSame([], $this->claude->requests);
    }

    public function testSearchesAreLimitedEachHour(): void
    {
        $this->signIn();
        for ($i = 0; $i < FoodSearch::LIMIT; $i++) {
            $this->claude->queue(FakeClaude::json(['foods' => [self::RICE]]));
        }
        for ($i = 0; $i < FoodSearch::LIMIT; $i++) {
            self::assertSame(200, $this->browser->post('food/search', ['query' => 'rice'])->status);
        }
        $response = $this->browser->post('food/search', ['query' => 'rice']);
        self::assertSame(429, $response->status);
        self::assertSame('That is a lot of searches in an hour. Add it by hand or from your usuals, or try again later.', $this->error($response));
        self::assertCount(FoodSearch::LIMIT, $this->claude->requests, 'no call once the limit is reached');

        $this->clock->advance('+61 minutes');
        $this->claude->queue(FakeClaude::json(['foods' => [self::RICE]]));
        self::assertSame(200, $this->browser->post('food/search', ['query' => 'rice'])->status);
    }

    public function testABarcodeComesFromOpenFoodFactsAndIsKept(): void
    {
        $this->signIn();
        $this->foodFacts->products['5000112637922'] = new Packet('Brand Oat Bar', '1 bar (35 g)', 35, 410, 7.8, 60, 6.5, 14.2);

        $found = $this->data($this->browser->get('food/barcode/5000112637922'));
        self::assertSame([
            'food' => [
                'name' => 'Brand Oat Bar', 'serving' => '1 bar (35 g)', 'serving_g' => 35,
                // 35 g of 410 kcal, 7.8 g protein … per 100 g.
                'calories' => 144, 'protein' => 2.7, 'carbs' => 21, 'fibre' => 2.3, 'fat' => 5,
            ],
            'guess'     => false,
            'reference' => '5000112637922',
        ], $found);

        // Kept for everyone: another person scanning it does not ask again.
        $this->makeUser('alex@example.com', 'another good password', 'Alex');
        $alex = $this->browser();
        $alex->signIn('alex@example.com', 'another good password');
        self::assertSame($found, $this->data($alex->get('food/barcode/5000112637922')));
        self::assertSame(['5000112637922'], $this->foodFacts->asked);

        // After 90 days it is asked for again: products change.
        $this->foodFacts->products['5000112637922'] = new Packet('Brand Oat Bar', '1 bar (30 g)', 30, 400, 8, 60, 6, 14);
        $this->clock->advance('+91 days');
        self::assertSame('1 bar (30 g)', $this->data($alex->get('food/barcode/5000112637922'))['food']['serving']);
        self::assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM food_barcodes'));
        self::assertSame([], $this->claude->requests);
    }

    public function testAnUnknownBarcodeIsGuessedByClaude(): void
    {
        $this->signIn();
        $this->claude->queue(FakeClaude::json(['foods' => [[...self::RICE, 'name' => 'Microwave rice pouch']]]));
        $found = $this->data($this->browser->get('food/barcode/0012345678905'));
        self::assertSame(['Microwave rice pouch', true, '0012345678905'], [$found['food']['name'], $found['guess'], $found['reference']]);

        $request = $this->claude->requests[0];
        self::assertSame(['food_barcode', 'low'], [$request->purpose, $request->effort]);
        self::assertSame([['role' => 'user', 'content' => 'The packaged food or drink with the barcode 0012345678905.']], $request->messages);
        self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM food_barcodes'), 'a guess is not kept');
    }

    public function testABarcodeNobodyKnowsSaysWhatToDoInstead(): void
    {
        $this->signIn();
        $this->claude->queue(FakeClaude::json(['foods' => []]), new ClaudeUnavailable('Timed out'));
        foreach (['0012345678905', '0012345678912'] as $code) {
            $response = $this->browser->get("food/barcode/{$code}");
            self::assertSame(404, $response->status);
            self::assertSame('That barcode is not known yet. Search for the food, or add it by hand.', $this->error($response));
        }
    }

    public function testABarcodeIsDigits(): void
    {
        $this->signIn();
        foreach (['abcdefgh', '1234567', '123456789012345', '12345678.9'] as $code) {
            $response = $this->browser->get("food/barcode/{$code}");
            self::assertSame(400, $response->status, $code);
            self::assertSame('A barcode is 8 to 14 digits. Check the number and try again.', $this->error($response));
        }
        self::assertSame([], $this->foodFacts->asked);
    }

    public function testWhenOpenFoodFactsIsDownNothingIsGuessed(): void
    {
        $this->signIn();
        $this->foodFacts->products['5000112637922'] = new FoodFactsUnavailable('Open Food Facts answered 502.');
        $response = $this->browser->get('food/barcode/5000112637922');
        self::assertSame(503, $response->status);
        self::assertSame('Barcodes are not working right now. Search for the food, or add it by hand.', $this->error($response));
        self::assertSame([], $this->claude->requests);
    }

    public function testBarcodeGuessesCountAsSearches(): void
    {
        $this->signIn();
        $this->app->rateLimit->hit('food-search:user:1', FoodSearch::LIMIT, 3600);
        for ($i = 1; $i < FoodSearch::LIMIT; $i++) {
            $this->app->rateLimit->hit('food-search:user:1', FoodSearch::LIMIT, 3600);
        }
        self::assertSame(429, $this->browser->get('food/barcode/0012345678905')->status);
        self::assertSame([], $this->claude->requests);
        // A barcode Open Food Facts knows costs nothing, so it is not limited by searches.
        $this->foodFacts->products['5000112637922'] = new Packet('Oat bar', '100 g', 100, 400, 8, 60, 6, 14);
        self::assertSame(200, $this->browser->get('food/barcode/5000112637922')->status);
    }

    public function testOpenFoodFactsAnswersAreRead(): void
    {
        $product = static fn(array $p, int $status = 1): array => ['status' => $status, 'product' => $p];
        $bar = [
            'product_name' => 'Oat Bar', 'brands' => 'Brand, Brand Foods', 'serving_size' => '1 bar (35 g)',
            'serving_quantity' => '35',
            'nutriments' => ['energy-kcal_100g' => 410, 'proteins_100g' => 7.8, 'carbohydrates_100g' => '60',
                'fiber_100g' => 6.5, 'fat_100g' => 14.2],
        ];
        self::assertEquals(new Packet('Brand Oat Bar', '1 bar (35 g)', 35, 410, 7.8, 60, 6.5, 14.2), OpenFoodFacts::parse($product($bar)));

        // The brand once; energy from kJ; no serving means 100 g; unknown numbers stay unknown.
        $juice = [
            'product_name' => 'Tropicana Orange Juice', 'brands' => 'Tropicana',
            'nutriments' => ['energy-kj_100g' => 188, 'carbohydrates_100g' => 10.4],
        ];
        self::assertEquals(new Packet('Tropicana Orange Juice', '100 g', 100, 44.9, null, 10.4, null, null), OpenFoodFacts::parse($product($juice)));
        self::assertEquals(
            new Packet('Oat Bar', '30 g', 30, 410, null, null, null, null),
            OpenFoodFacts::parse($product(['product_name' => 'Oat Bar', 'serving_quantity' => 30, 'nutriments' => ['energy-kcal_100g' => 410]])),
        );

        self::assertNull(OpenFoodFacts::parse($product($bar, 0)), 'not found');
        self::assertNull(OpenFoodFacts::parse($product([...$bar, 'product_name' => ''])), 'no name');
        self::assertNull(OpenFoodFacts::parse($product([...$bar, 'nutriments' => ['proteins_100g' => 7.8]])), 'no energy');
        self::assertNull(OpenFoodFacts::parse(['status' => 1]));
    }

    public function testOpenFoodFactsIsAskedPolitely(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([
            new Psr7Response(200, [], (string) json_encode(['status' => 1, 'product' => [
                'product_name' => 'Oat Bar', 'nutriments' => ['energy-kcal_100g' => 410],
            ]])),
            new Psr7Response(404, [], (string) json_encode(['status' => 0, 'status_verbose' => 'product not found'])),
            new Psr7Response(503, [], 'busy'),
            new ConnectException('No route to host', new Request('GET', 'https://world.openfoodfacts.org/')),
        ]));
        $stack->push(Middleware::history($history));
        $off = new OpenFoodFacts('Yoked/1.0 (test)', new Client(['handler' => $stack]));

        self::assertSame('Oat Bar', $off->product('5000112637922')?->name);
        self::assertNull($off->product('5000112637923'));
        foreach (['5000112637924', '5000112637925'] as $code) {
            try {
                $off->product($code);
                self::fail('expected FoodFactsUnavailable');
            } catch (FoodFactsUnavailable) {
            }
        }

        $sent = $history[0]['request'];
        self::assertInstanceOf(RequestInterface::class, $sent);
        self::assertSame('https://world.openfoodfacts.org/api/v2/product/5000112637922?fields=' . urlencode(OpenFoodFacts::FIELDS), (string) $sent->getUri());
        self::assertSame('Yoked/1.0 (test)', $sent->getHeaderLine('User-Agent'));
    }

    // Helpers

    private function signIn(): void
    {
        $this->makeUser();
        $this->browser = $this->browser();
        $this->browser->signIn('sam@example.com', 'correct horse battery');
    }

    private function error(Response $response): string
    {
        $data = $response->data();
        self::assertIsArray($data, $response->body);
        return (string) ($data['error'] ?? '');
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
