<?php

declare(strict_types=1);

namespace Yoked\Routes;

use Yoked\App;
use Yoked\Http\Context;
use Yoked\Http\HttpError;
use Yoked\Http\Response;
use Yoked\Http\Router;
use Yoked\Qa\Demo;
use Yoked\Security\Csrf;

/**
 * The preview, on dev only: elsewhere these routes do not exist, so they answer 404.
 *
 *   POST /api/qa/demo   {stage: week1|week2|finished}  make or reset the demo account, and switch to it
 *   POST /api/qa/leave                                 switch back to the account the demo was opened from
 */
final class QaRoutes
{
    /** Set on the session when it switches to the demo: the account to go back to. */
    private const string FROM = 'qa_from';

    public static function enabled(App $app): bool
    {
        return $app->config->env() === 'dev';
    }

    /**
     * What the app needs to show the preview card: null where there is no preview.
     *
     * @return array{demo: bool, can_leave: bool}|null
     */
    public static function state(App $app, Context $ctx): ?array
    {
        $user = $app->auth->user($ctx);
        if (!self::enabled($app) || $user === null) {
            return null;
        }
        return [
            'demo' => Demo::isDemo((string) $user['email']),
            'can_leave' => is_int($ctx->session->get(self::FROM)),
        ];
    }

    public static function register(Router $router, App $app): void
    {
        if (!self::enabled($app)) {
            return;
        }

        $router->post('qa/demo', static function (Context $ctx) use ($app): Response {
            $user = $app->auth->require($ctx);
            $stage = $ctx->request->input('stage');
            if (!is_string($stage) || !array_key_exists($stage, Demo::STAGES)) {
                throw HttpError::badRequest('Choose week 1, week 2 or four weeks done.');
            }
            // Always a copy of the owner's program, so starting over from inside the demo picks
            // up a new one and never copies the demo's own.
            $email = (string) $user['email'];
            $owner = Demo::isDemo($email) ? $app->users->findByEmail(Demo::ownerEmail($email)) : $user;
            if ($owner === null) {
                throw HttpError::badRequest('Sign out, then sign in with your own email to open the preview.');
            }
            $program = $app->programs->current((int) $owner['id'])['program'];
            if (!is_array($program) || !in_array($program['status'], ['draft', 'active'], true)) {
                throw HttpError::badRequest('Make a program first: the preview copies it.');
            }

            $from = $ctx->session->get(self::FROM);
            $demo = new Demo($app->db, $app->programs, $app->sync, $app->clock);
            $demoId = $demo->make($owner, (int) $program['id'], $stage);

            $app->auth->signIn($ctx, $demoId, false);
            // From inside the demo, the way back stays the account it was first opened from.
            $back = Demo::isDemo((string) $user['email']) ? $from : (int) $user['id'];
            if (is_int($back)) {
                $ctx->session->set(self::FROM, $back);
            }
            return Response::json(['user' => $app->auth->user($ctx), 'csrf' => Csrf::token($ctx->session), 'qa' => self::state($app, $ctx)]);
        });

        $router->post('qa/leave', static function (Context $ctx) use ($app): Response {
            $app->auth->require($ctx);
            $from = $ctx->session->get(self::FROM);
            if (!is_int($from)) {
                throw HttpError::badRequest('Sign out, then sign in to your own account.');
            }
            $app->auth->signIn($ctx, $from, false);
            return Response::json(['user' => $app->auth->user($ctx), 'csrf' => Csrf::token($ctx->session), 'qa' => self::state($app, $ctx)]);
        });
    }
}
