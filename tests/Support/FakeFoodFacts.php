<?php

declare(strict_types=1);

namespace Yoked\Tests\Support;

use Throwable;
use Yoked\Food\FoodFacts;
use Yoked\Food\Packet;

/**
 * Open Food Facts for tests: answers from $products, keyed by barcode (a Throwable is thrown),
 * and keeps every code it was asked about. It never reaches the internet.
 */
final class FakeFoodFacts implements FoodFacts
{
    /** @var array<int|string, Packet|Throwable> keyed by barcode (PHP keeps a numeric key as an int) */
    public array $products = [];

    /** @var list<string> */
    public array $asked = [];

    public function product(string $code): ?Packet
    {
        $this->asked[] = $code;
        $answer = $this->products[$code] ?? null;
        if ($answer instanceof Throwable) {
            throw $answer;
        }
        return $answer;
    }
}
