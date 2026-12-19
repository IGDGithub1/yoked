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
 *   POST /api/sync                         { changes: [...] }: apply changes queued on the phone
 *                                          (workouts and sets; food: Yoked\Food\FoodChanges),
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
                throw HttpError::tooManyRequests('Saving has paused for a while. Your changes are safe on this phone and will be sent later.');
            }
            // Changes kept on a phone belong to the account that made them. If someone else is
            // signed in now, they wait on the phone for a sign-in to that account.
            $account = $ctx->request->input('account');
            if ($account !== null && $account !== $userId) {
                throw new HttpError(409, 'These changes were made by another account. Sign in to that account to send them.', ['other_account' => true]);
            }
            $changes = $ctx->request->input('changes');
            if (!is_array($changes) || !array_is_list($changes)) {
                throw HttpError::badRequest('Send the changes as a list.');
            }
            if (count($changes) > Sync::MAX_CHANGES) {
                throw HttpError::badRequest('Send at most ' . Sync::MAX_CHANGES . ' changes at a time.');
            }
            $results = $app->sync->apply($userId, $changes);
            // The app checks the same limits, so a refusal is a bug somewhere: keep a record.
            foreach ($results as $result) {
                if ($result['status'] === 'refused') {
                    $app->log(sprintf('sync refused for user %d: %s (%s)', $userId, $result['error'] ?? '', $result['id'] ?? 'no id'));
                }
            }
            return Response::json(['results' => $results]);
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
