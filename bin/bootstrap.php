<?php

declare(strict_types=1);

/**
 * Shared start-up for command-line scripts: autoloader, config, an App instance.
 *
 * Every script gets the same wiring the web requests get, so a class added to src/ is available
 * everywhere without a list of requires to keep in step.
 */

use Yoked\App;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

try {
    return App::boot($root);
} catch (Throwable $e) {
    fwrite(STDERR, 'Could not start: ' . $e->getMessage() . "\n");
    exit(1);
}
