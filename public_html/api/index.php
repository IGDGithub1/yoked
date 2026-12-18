<?php

declare(strict_types=1);

/**
 * The API front controller. Everything under /api/ is rewritten here by .htaccess.
 *
 * Code, vendor and config.php sit one level above public_html, out of reach of the web server.
 */

use Yoked\App;
use Yoked\Http\NativeSession;
use Yoked\Http\Request;
use Yoked\Http\Response;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';

try {
    $app = App::boot($root);
} catch (Throwable $e) {
    error_log('[yoked] boot failed: ' . $e->getMessage());
    Response::json(['error' => 'The server is not configured yet.'], 500)->send();
    return;
}

$session  = new NativeSession($app->config->bool('session.secure', true));
$response = $app->handle(Request::fromGlobals(), $session);
$response->send();
$response->finish($session);
