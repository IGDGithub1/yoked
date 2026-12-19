<?php

declare(strict_types=1);

namespace Yoked\Routes;

use Yoked\App;
use Yoked\Auth\Users;
use Yoked\Http\Context;
use Yoked\Http\HttpError;
use Yoked\Http\Response;
use Yoked\Http\Router;
use Yoked\Security\Csrf;

/**
 * Signing in and out.
 *
 *   GET    /api/session   who is signed in (or null), plus the CSRF token the client sends back
 *   POST   /api/session   sign in: { email, password, remember }
 *   DELETE /api/session   sign out
 */
final class SessionRoutes
{
    /** Per-IP and per-account caps on sign-in attempts, over a 15-minute window. */
    private const int WINDOW = 15 * 60;
    private const int MAX_PER_IP = 20;
    private const int MAX_PER_ACCOUNT = 8;

    public static function register(Router $router, App $app): void
    {
        $router->get('session', static fn(Context $ctx): Response => self::state($app, $ctx));

        $router->post('session', static function (Context $ctx) use ($app): Response {
            $email    = $ctx->request->string('email');
            $password = $ctx->request->input('password');
            if ($email === '' || !is_string($password) || $password === '') {
                throw HttpError::badRequest('Enter your email and password.');
            }

            $ipOk      = $app->rateLimit->hit('signin:ip:' . $ctx->request->ip, self::MAX_PER_IP, self::WINDOW);
            $accountOk = $app->rateLimit->hit(
                'signin:account:' . hash('sha256', Users::normaliseEmail($email)),
                self::MAX_PER_ACCOUNT,
                self::WINDOW,
            );
            if (!$ipOk || !$accountOk) {
                throw HttpError::tooManyRequests('Too many sign-in attempts. Wait 15 minutes and try again.');
            }

            $user = $app->users->verify($email, $password);
            if ($user === null) {
                // One message for both cases, so the form does not reveal which emails exist.
                throw new HttpError(401, 'That email and password do not match.');
            }

            $app->rateLimit->clear('signin:account:' . hash('sha256', Users::normaliseEmail($email)));
            $app->auth->signIn($ctx, (int) $user['id'], $ctx->request->input('remember') === true);
            return self::state($app, $ctx);
        });

        $router->delete('session', static function (Context $ctx) use ($app): Response {
            $app->auth->signOut($ctx);
            return Response::json(['user' => null, 'csrf' => Csrf::token($ctx->session)]);
        });
    }

    private static function state(App $app, Context $ctx): Response
    {
        $user = $app->auth->user($ctx);
        return Response::json([
            'user'    => $user,
            'csrf'    => Csrf::token($ctx->session),
            // Whether the profile is done, so the app knows to ask for it (null when signed out).
            'profile' => $user === null ? null : ['complete' => $app->profile->complete((int) $user['id'])],
            // The preview card, on dev only (null elsewhere).
            'qa'   => QaRoutes::state($app, $ctx),
        ]);
    }
}
