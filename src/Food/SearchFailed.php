<?php

declare(strict_types=1);

namespace Yoked\Food;

use RuntimeException;

/** Claude could not be asked, or its answer could not be read. The message is for the log. */
final class SearchFailed extends RuntimeException
{
}
