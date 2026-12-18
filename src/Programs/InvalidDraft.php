<?php

declare(strict_types=1);

namespace Yoked\Programs;

use RuntimeException;

/** A program that breaks the rules. `errors` says how, in sentences Claude can act on. */
final class InvalidDraft extends RuntimeException
{
    /** @param list<string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(implode(' ', $errors));
    }
}
