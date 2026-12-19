<?php

declare(strict_types=1);

namespace Yoked\Quiz;

/**
 * A choice with a one-line description, shown under its label.
 */
interface Described extends Choice
{
    public function description(): string;
}
