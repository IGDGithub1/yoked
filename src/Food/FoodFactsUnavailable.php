<?php

declare(strict_types=1);

namespace Yoked\Food;

use RuntimeException;

/** Open Food Facts could not be reached, or answered with an error. */
final class FoodFactsUnavailable extends RuntimeException
{
}
