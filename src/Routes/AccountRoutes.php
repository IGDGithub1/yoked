<?php

declare(strict_types=1);

namespace Yoked\Routes;

use Yoked\App;
use Yoked\Auth\Users;
use Yoked\Http\Context;
use Yoked\Http\HttpError;
use Yoked\Http\Response;
use Yoked\Http\Router;

/**
 * The signed-in account's own settings.
 *
 *   PUT /api/account   { "timezone": "Europe/London" }; returns { user }
 *
 * The app sends the browser's time zone whenever it differs from the account's, without asking:
 * "today" in the program follows where the person is.
 */
final class AccountRoutes
{
    public static function register(Router $router, App $app): void
    {
        $router->put('account', static function (Context $ctx) use ($app): Response {
            $userId = (int) $app->auth->require($ctx)['id'];
            if (!array_key_exists('timezone', $ctx->request->json())) {
                throw HttpError::badRequest('Nothing to change.');
            }
            $timezone = $ctx->request->input('timezone');
            if (!is_string($timezone) || !Users::isTimezone($timezone)) {
                throw HttpError::badRequest('That time zone is not recognised. Check the time zone setting on your device.');
            }
            $app->users->setTimezone($userId, $timezone);
            return Response::json(['user' => $app->users->find($userId)]);
        });
    }
}
