<?php

declare(strict_types=1);

namespace Yoked\Ai;

use RuntimeException;

/** The API could not be reached, or refused the request itself (not a content refusal). */
final class ClaudeUnavailable extends RuntimeException
{
}
