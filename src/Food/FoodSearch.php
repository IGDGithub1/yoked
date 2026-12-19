<?php

declare(strict_types=1);

namespace Yoked\Food;

use Yoked\Ai\CallLog;
use Yoked\Ai\Claude;
use Yoked\Ai\ClaudeRequest;
use Yoked\Ai\ClaudeUnavailable;

/**
 * Finding foods by Claude: what someone typed in their own words ("6 oz chicken and a cup of
 * rice" is two foods), or a barcode Open Food Facts does not know.
 *
 * Structured output, so the reply is data; every number required, so a missing one cannot
 * become a silent zero. Each food is then checked by code (plausible()), and what fails is
 * dropped. Effort is low: this is recall, not reasoning. Every call goes in ai_calls.
 */
final class FoodSearch
{
    /** Searches (and barcode guesses) a person may make in an hour. */
    public const int LIMIT = 60;
    public const int QUERY_LENGTH = 200;
    public const int MAX_TOKENS = 4000;

    public const string SYSTEM = <<<'TXT'
        You are a nutrition database for a food log. The person says what they ate, in their own words; reply with the foods in it.

        - One result per food named: "6 oz chicken and a cup of rice" is two.
        - If an amount is given, the serving is that amount. If not, use one standard serving.
        - name: short and plain, with the brand if one is named. serving: the amount as a person would say it, such as "1 cup", "6 oz" or "2 slices". serving_g: that serving's weight in grams (millilitres for a drink).
        - For that serving: calories (kcal), and grams of protein, carbs, fibre, fat and alcohol, as accurate as USDA data or the product's label. carbs is total carbohydrate, fibre included. alcohol is 0 unless it is a drink with alcohol in it.
        - If the text is not something people eat or drink, return no foods.
        - When asked about a barcode, return the product only if you know that exact product. Otherwise return no foods.
        TXT;

    public function __construct(
        private readonly CallLog $log,
        private readonly Claude $claude,
    ) {
    }

    /**
     * @return list<Food> the foods found; none when Claude found nothing or declined
     * @throws SearchFailed
     */
    public function search(int $userId, string $query): array
    {
        return $this->ask($userId, 'food_search', $query);
    }

    /**
     * Claude's best guess at a packaged food from its barcode, or null when it does not know it.
     *
     * @throws SearchFailed
     */
    public function guessBarcode(int $userId, string $code): ?Food
    {
        return $this->ask($userId, 'food_barcode', "The packaged food or drink with the barcode {$code}.")[0] ?? null;
    }

    /** @return array<string, mixed> */
    public static function schema(): array
    {
        $number = ['type' => 'number'];
        return [
            'type'                 => 'object',
            'additionalProperties' => false,
            'required'             => ['foods'],
            'properties'           => [
                'foods' => [
                    'type'  => 'array',
                    'items' => [
                        'type'                 => 'object',
                        'additionalProperties' => false,
                        'required'             => ['name', 'serving', 'serving_g', 'calories', 'protein', 'carbs', 'fibre', 'fat', 'alcohol'],
                        'properties'           => [
                            'name'      => ['type' => 'string'],
                            'serving'   => ['type' => 'string'],
                            'serving_g' => $number,
                            'calories'  => $number,
                            'protein'   => $number,
                            'carbs'     => $number,
                            'fibre'     => $number,
                            'fat'       => $number,
                            'alcohol'   => $number,
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * One food from Claude, checked: a name and serving; a serving weight; no negatives; fibre
     * inside the carbs; no more grams of protein, carbs, fat and alcohol than the serving
     * weighs; and calories within reason of what those grams hold (4 kcal a gram of protein and
     * of carbs, 2 of fibre, 9 of fat, 7 of alcohol: within 20 kcal or a fifth).
     *
     * @param array<mixed> $item
     * @return Food|string the food, or why it was dropped
     */
    public static function plausible(array $item): Food|string
    {
        $name = Food::text($item['name'] ?? null);
        $serving = Food::text($item['serving'] ?? null);
        if ($name === '' || $serving === '') {
            return 'no name or serving';
        }
        $numbers = [];
        foreach (['serving_g', 'calories', 'protein', 'carbs', 'fibre', 'fat', 'alcohol'] as $key) {
            $value = $item[$key] ?? null;
            if (!Food::isNumber($value) || $value < 0) {
                return "{$key} is not a number from 0";
            }
            $numbers[$key] = (float) $value;
        }
        ['serving_g' => $g, 'calories' => $kcal, 'protein' => $p, 'carbs' => $c, 'fibre' => $fibre, 'fat' => $f, 'alcohol' => $a] = $numbers;
        if ($g <= 0 || $g > Food::MAX_SERVING_G || $kcal > Food::MAX_CALORIES) {
            return 'serving weight or calories out of range';
        }
        if ($fibre > $c + 0.5) {
            return 'more fibre than carbs';
        }
        if ($p + $c + $f + $a > $g * 1.05 + 1) {
            return 'more grams than the serving weighs';
        }
        $expected = 4 * $p + 4 * ($c - $fibre) + 2 * $fibre + 9 * $f + 7 * $a;
        if (abs($kcal - $expected) > max(20, 0.2 * max($kcal, $expected))) {
            return sprintf('calories %.0f do not match the macros (%.0f)', $kcal, $expected);
        }
        return new Food(
            mb_substr($name, 0, Food::NAME_LENGTH),
            trim(mb_substr($serving, 0, Food::SERVING_LENGTH)),
            round($g, 1),
            round($kcal),
            round($p, 1),
            round($c, 1),
            round($fibre, 1),
            round($f, 1),
        );
    }

    /**
     * @return list<Food>
     * @throws SearchFailed
     */
    private function ask(int $userId, string $purpose, string $text): array
    {
        $request = new ClaudeRequest(
            $purpose,
            [self::SYSTEM],
            [['role' => 'user', 'content' => $text]],
            self::schema(),
            effort: 'low',
            maxTokens: self::MAX_TOKENS,
        );
        try {
            $reply = $this->log->send($this->claude, $request, $userId, null);
        } catch (ClaudeUnavailable $e) {
            throw new SearchFailed('Claude unavailable: ' . $e->getMessage(), 0, $e);
        }
        if ($reply->refused()) {
            return [];
        }
        if (!$reply->finished()) {
            throw new SearchFailed("The reply did not finish ({$reply->stopReason}).");
        }
        $data = json_decode((string) $reply->text, true);
        if (!is_array($data) || !is_array($data['foods'] ?? null)) {
            throw new SearchFailed('The reply was not the foods asked for.');
        }
        $foods = [];
        foreach ($data['foods'] as $item) {
            $food = is_array($item) ? self::plausible($item) : 'not an object';
            if ($food instanceof Food) {
                $foods[] = $food;
            }
        }
        return $foods;
    }
}
