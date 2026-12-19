<?php

declare(strict_types=1);

namespace Yoked\Routes;

use Yoked\App;
use Yoked\Http\Context;
use Yoked\Http\HttpError;
use Yoked\Http\Response;
use Yoked\Http\Router;
use Yoked\Offline\ServiceWorker;

/**
 * GET /sw: the service worker that lets the app open with no signal. .htaccess sends /sw here.
 */
final class OfflineRoutes
{
    public static function register(Router $router, App $app): void
    {
        $router->get('sw', static function (Context $ctx) use ($app): Response {
            // Tests name their own index.html; a site uses the build's.
            $index = $app->config->string('app_index') ?: ServiceWorker::indexIn($app->root);
            if ($index === null || !is_file($index)) {
                throw HttpError::notFound('The app has not been built yet.');
            }
            return new Response(200, ServiceWorker::script((string) file_get_contents($index)), [
                'Content-Type'  => 'text/javascript; charset=utf-8',
                // Never kept by the browser's cache or the host's: a new build must take over.
                'Cache-Control' => 'no-store',
            ]);
        });
    }
}
