<?php

declare(strict_types=1);

namespace Yoked\Quiz;

use RuntimeException;

/**
 * Answers that failed their checks. Nothing was saved.
 */
final class InvalidAnswers extends RuntimeException
{
    /** @param array<string, string> $errors question id => what to fix, in plain words */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Invalid answers: ' . implode(', ', array_keys($errors)));
    }
}
