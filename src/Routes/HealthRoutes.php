<?php

declare(strict_types=1);

namespace Yoked\Routes;

use Throwable;
use Yoked\App;
use Yoked\Http\Response;
use Yoked\Http\Router;

/**
 * GET /api/health: is this deploy alive, which commit is it, and is its schema current.
 *
 * The deploy workflow calls it after every release, so a broken deploy fails the workflow
 * instead of waiting for someone to notice.
 */
final class HealthRoutes
{
    public static function register(Router $router, App $app): void
    {
        $router->get('health', static function () use ($app): Response {
            $db = 'ok';
            $pending = null;
            try {
                $pending = count($app->migrator()->pending());
            } catch (Throwable) {
                $db = 'unreachable';
            }

            $build = null;
            $buildFile = $app->root . '/build.json';
            if (is_file($buildFile)) {
                $decoded = json_decode((string) file_get_contents($buildFile), true);
                $build = is_array($decoded) ? $decoded : null;
            }

            $ok = $db === 'ok' && $pending === 0;
            return Response::json([
                'ok'                 => $ok,
                'env'                => $app->config->env(),
                'database'           => $db,
                'pending_migrations' => $pending,
                'build'              => $build,
            ], $ok ? 200 : 503);
        });
    }
}
