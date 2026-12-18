<?php

declare(strict_types=1);

namespace Yoked\Tests\Support;

use RuntimeException;

/** Thrown by TestCase::rolledBack() to undo a transaction once a test has looked inside it. */
final class Rollback extends RuntimeException
{
}
