<?php

declare(strict_types=1);

namespace Yoked\Food;

/**
 * Packaged foods by barcode: Open Food Facts in production (OpenFoodFacts), a fake in tests, so
 * the tests never reach the internet.
 */
interface FoodFacts
{
    /**
     * The product, or null when it is not known or has no calories to log.
     *
     * @throws FoodFactsUnavailable when the service cannot be reached or fails
     */
    public function product(string $code): ?Packet;
}
