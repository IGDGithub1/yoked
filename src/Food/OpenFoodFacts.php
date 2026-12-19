<?php

declare(strict_types=1);

namespace Yoked\Food;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Open Food Facts (world.openfoodfacts.org), the open database of packaged foods. It asks apps
 * to say who they are in the User-Agent; ours comes from config.php (`food.user_agent`).
 */
final class OpenFoodFacts implements FoodFacts
{
    public const string ENDPOINT = 'https://world.openfoodfacts.org/api/v2/product/';
    public const string FIELDS = 'product_name,brands,serving_size,serving_quantity,nutriments';
    /** Used when config.php gives none. Open Food Facts likes a way to reach the app's makers too. */
    public const string USER_AGENT = 'Yoked/1.0 (a personal training and food log)';
    /** kJ in a kcal, for products that give energy only in kJ. */
    private const float KJ_PER_KCAL = 4.184;

    private readonly ClientInterface $http;

    /** @param ClientInterface|null $http for tests: a client with canned responses */
    public function __construct(
        private readonly string $userAgent,
        ?ClientInterface $http = null,
    ) {
        $this->http = $http ?? new Client(['timeout' => 8.0, 'connect_timeout' => 4.0]);
    }

    public function product(string $code): ?Packet
    {
        try {
            $response = $this->http->request('GET', self::ENDPOINT . rawurlencode($code), [
                'query'       => ['fields' => self::FIELDS],
                'headers'     => ['User-Agent' => $this->userAgent, 'Accept' => 'application/json'],
                'http_errors' => false,
            ]);
        } catch (GuzzleException $e) {
            throw new FoodFactsUnavailable($e->getMessage(), 0, $e);
        }
        $status = $response->getStatusCode();
        if ($status === 404) {
            return null;
        }
        if ($status !== 200) {
            throw new FoodFactsUnavailable("Open Food Facts answered {$status}.");
        }
        $json = json_decode((string) $response->getBody(), true);
        if (!is_array($json)) {
            throw new FoodFactsUnavailable('Open Food Facts did not answer with JSON.');
        }
        return self::parse($json);
    }

    /**
     * A product from Open Food Facts' answer: its name (with the brand when the name lacks it),
     * the packet's serving (grams, or millilitres taken as grams; 100 g when it gives none), and
     * its numbers per 100 g. Null when it is not found, or has no name or no energy.
     *
     * @param array<mixed> $json
     */
    public static function parse(array $json): ?Packet
    {
        $product = $json['product'] ?? null;
        if ((int) ($json['status'] ?? 0) !== 1 || !is_array($product)) {
            return null;
        }
        $name = Food::text($product['product_name'] ?? null);
        if ($name === '') {
            return null;
        }
        $brand = Food::text(explode(',', is_string($product['brands'] ?? null) ? $product['brands'] : '')[0]);
        if ($brand !== '' && mb_stripos($name, $brand) === false) {
            $name = "{$brand} {$name}";
        }
        $n = is_array($product['nutriments'] ?? null) ? $product['nutriments'] : [];
        $number = static function (mixed $v): ?float {
            $v = is_string($v) && is_numeric($v) ? (float) $v : $v;
            return (is_int($v) || is_float($v)) && is_finite((float) $v) && $v >= 0 ? (float) $v : null;
        };
        $kj = $number($n['energy-kj_100g'] ?? null) ?? $number($n['energy_100g'] ?? null);
        $kcal = $number($n['energy-kcal_100g'] ?? null) ?? ($kj === null ? null : $kj / self::KJ_PER_KCAL);
        if ($kcal === null || $kcal > 900) {
            return null;
        }
        $grams = static fn(mixed $v): ?float => ($g = $number($v)) === null || $g > 100 ? null : round($g, 1);

        $quantity = $number($product['serving_quantity'] ?? null);
        $servingText = Food::text($product['serving_size'] ?? null);
        if ($quantity === null || $quantity <= 0 || $quantity > Food::MAX_SERVING_G) {
            [$servingG, $servingText] = [100.0, '100 g'];
        } else {
            $servingG = round($quantity, 1);
            $servingText = $servingText === '' ? self::grams($servingG) . ' g' : $servingText;
        }
        return new Packet(
            mb_substr($name, 0, Food::NAME_LENGTH),
            trim(mb_substr($servingText, 0, Food::SERVING_LENGTH)),
            $servingG,
            round($kcal, 1),
            $grams($n['proteins_100g'] ?? null),
            $grams($n['carbohydrates_100g'] ?? null),
            $grams($n['fiber_100g'] ?? null),
            $grams($n['fat_100g'] ?? null),
        );
    }

    private static function grams(float $g): string
    {
        return $g === floor($g) ? (string) (int) $g : (string) $g;
    }
}
