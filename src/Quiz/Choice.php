<?php

declare(strict_types=1);

namespace Yoked\Quiz;

/**
 * An answer a question offers: a stored value and the words the app shows for it.
 */
interface Choice
{
    public function label(): string;
}
