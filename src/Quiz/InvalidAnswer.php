<?php

declare(strict_types=1);

namespace Yoked\Quiz;

use RuntimeException;

/** One answer that failed its check. The message is shown beside the question. */
final class InvalidAnswer extends RuntimeException
{
}
