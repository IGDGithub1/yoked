<?php

declare(strict_types=1);

namespace Yoked\Routes;

use Throwable;
use Yoked\App;
use Yoked\Http\Context;
use Yoked\Http\HttpError;
use Yoked\Http\Response;
use Yoked\Http\Router;

/**
 * Dev-site diagnostics. Registered only when config.php says `'env' => 'dev'`.
 *
 *   POST /api/dev/probe        { seconds }  answer at once, then keep working for that long
 *   GET  /api/dev/probe/{id}   how far that work got
 *
 * The probe answers the spec's first question for step 1: can a request keep working for a
 * few minutes after its response has been sent, or does the host stop it? It sleeps rather
 * than computes, which is what waiting on Claude looks like, writes a heartbeat to
 * storage/probe/ every 10 seconds, and at the end runs one query on a connection that has been
 * idle the whole time. Temporary: remove it once the answer is in the spec.
 */
final class DevRoutes
{
    private const int MAX_SECONDS = 300;
    private const int BEAT_EVERY = 10;

    public static function register(Router $router, App $app): void
    {
        $router->post('dev/probe', static function (Context $ctx) use ($app): Response {
            $seconds = $ctx->request->input('seconds', 240);
            if (!is_int($seconds) || $seconds < 0 || $seconds > self::MAX_SECONDS) {
                throw HttpError::badRequest('seconds must be a whole number from 0 to ' . self::MAX_SECONDS . '.');
            }
            if (!$app->rateLimit->hit('dev:probe', 6, 3600)) {
                throw HttpError::tooManyRequests('Six probes an hour at most. Try again later.');
            }
            if (self::running($app) !== null) {
                throw new HttpError(409, 'A probe is already running. Wait for it to finish.');
            }

            $id = bin2hex(random_bytes(6));
            $state = [
                'id'          => $id,
                'seconds'     => $seconds,
                'started_at'  => gmdate('Y-m-d\TH:i:s\Z'),
                'environment' => [
                    'sapi'                   => PHP_SAPI,
                    'php'                    => PHP_VERSION,
                    'fastcgi_finish_request' => function_exists('fastcgi_finish_request'),
                    'set_time_limit'         => function_exists('set_time_limit'),
                    'max_execution_time'     => ini_get('max_execution_time'),
                    'output_buffering'       => ini_get('output_buffering'),
                    'zlib_output_compression' => ini_get('zlib.output_compression'),
                ],
                'beats'         => [],
                'db_after_idle' => null,
                'finished'      => false,
            ];
            self::write($app, $state);

            $started = hrtime(true);
            return Response::json(['id' => $id, 'seconds' => $seconds], 202)
                ->then(static function () use ($app, $state, $seconds, $started): void {
                    $elapsed = static fn(): int => intdiv(hrtime(true) - $started, 1_000_000_000);
                    $state['environment']['max_execution_time_after'] = ini_get('max_execution_time');
                    while (true) {
                        $state['beats'][] = $elapsed();
                        self::write($app, $state);
                        if ($elapsed() >= $seconds) {
                            break;
                        }
                        sleep(min(self::BEAT_EVERY, $seconds - $elapsed()));
                    }
                    try {
                        $app->db->value('SELECT 1');
                        $state['db_after_idle'] = 'ok';
                    } catch (Throwable $e) {
                        $state['db_after_idle'] = 'failed: ' . $e->getMessage();
                    }
                    $state['finished'] = true;
                    self::write($app, $state);
                });
        });

        $router->get('dev/probe/{id}', static function (Context $ctx, array $params) use ($app): Response {
            $state = self::read($app, $params['id']) ?? throw HttpError::notFound('No probe with that id.');
            $state['seconds_since_last_write'] = time() - (int) $state['written_at'];
            return Response::json($state);
        });
    }

    /** @return array<string, mixed>|null a probe whose last heartbeat is recent and that has not finished */
    private static function running(App $app): ?array
    {
        foreach (glob(self::dir($app) . '/*.json') ?: [] as $file) {
            $state = self::read($app, basename($file, '.json'));
            if ($state !== null && $state['finished'] !== true && time() - (int) $state['written_at'] < 3 * self::BEAT_EVERY) {
                return $state;
            }
        }
        return null;
    }

    /** @return array<string, mixed>|null */
    private static function read(App $app, string $id): ?array
    {
        if (preg_match('/^[0-9a-f]{12}$/', $id) !== 1) {
            return null;
        }
        $file = self::dir($app) . "/{$id}.json";
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        /** @var array<string, mixed>|null */
        return is_array($data) ? $data : null;
    }

    /** @param array<string, mixed> $state */
    private static function write(App $app, array $state): void
    {
        $state['written_at'] = time();
        $file = self::dir($app) . '/' . $state['id'] . '.json';
        file_put_contents($file . '.tmp', json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        rename($file . '.tmp', $file);
    }

    private static function dir(App $app): string
    {
        $dir = $app->storagePath('probe');
        if (!is_dir($dir) && !mkdir($dir, 0o775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create {$dir}");
        }
        return $dir;
    }
}
