<?php

declare(strict_types=1);

namespace Yoked\Routes;

use Yoked\App;
use Yoked\Http\Context;
use Yoked\Http\HttpError;
use Yoked\Http\Response;
use Yoked\Http\Router;
use Yoked\Workouts\Sync;

/**
 * Gym mode.
 *
 *   GET  /api/gym                          the current week, with everything needed to train
 *                                          without a signal
 *   POST /api/sync                         { changes: [...] }: apply changes queued on the phone,
 *                                          oldest first; { results: [{ id, status, error? }] }
 *   GET  /api/workouts/{id}                { workout }: one of your workouts, by the phone's id
 *   GET  /api/exercises/{slug}/history     your recent sets of one exercise
 */
final class WorkoutRoutes
{
    /** Sync requests a person may send in an hour: plenty for logging, a stop for a runaway loop. */
    public const int SYNC_LIMIT = 1200;

    public static function register(Router $router, App $app): void
    {
        $router->get('gym', static function (Context $ctx) use ($app): Response {
            $user = $app->auth->require($ctx);
            return Response::json($app->workouts->gym($user));
        });

        $router->post('sync', static function (Context $ctx) use ($app): Response {
            $userId = (int) $app->auth->require($ctx)['id'];
            if (!$app->rateLimit->hit("sync:user:{$userId}", self::SYNC_LIMIT, 3600)) {
                throw HttpError::tooManyRequests('Saving has paused for a while. Your sets are safe on this phone and will be sent later.');
            }
            $changes = $ctx->request->input('changes');
            if (!is_array($changes) || !array_is_list($changes)) {
                throw HttpError::badRequest('Send the changes as a list.');
            }
            if (count($changes) > Sync::MAX_CHANGES) {
                throw HttpError::badRequest('Send at most ' . Sync::MAX_CHANGES . ' changes at a time.');
            }
            return Response::json(['results' => $app->sync->apply($userId, $changes)]);
        });

        $router->get('workouts/{id}', static function (Context $ctx, array $params) use ($app): Response {
            $userId = (int) $app->auth->require($ctx)['id'];
            $workout = $app->workouts->one($userId, $params['id'] ?? '');
            if ($workout === null) {
                throw HttpError::notFound('That workout was not found.');
            }
            return Response::json(['workout' => $workout]);
        });

        $router->get('exercises/{slug}/history', static function (Context $ctx, array $params) use ($app): Response {
            $userId = (int) $app->auth->require($ctx)['id'];
            $id = $app->db->value('SELECT id FROM exercises WHERE slug = ?', [$params['slug'] ?? '']);
            if ($id === null) {
                throw HttpError::notFound('That exercise was not found.');
            }
            return Response::json($app->workouts->history($userId, (int) $id));
        });
    }
}
