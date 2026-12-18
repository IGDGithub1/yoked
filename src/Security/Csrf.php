<?php

declare(strict_types=1);

namespace Yoked\Security;

use Yoked\Http\Context;
use Yoked\Http\HttpError;
use Yoked\Http\Session;

/**
 * One CSRF token per session, sent by the client in an X-CSRF-Token header.
 *
 * Checked once, by the App, before any route runs. A per-route check is one forgotten call
 * away from a hole, so handlers never call verify() themselves.
 */
final class Csrf
{
    private const string KEY = 'csrf';

    public static function token(Session $session): string
    {
        $token = $session->get(self::KEY);
        if (!is_string($token) || $token === '') {
            $token = self::rotate($session);
        }
        return $token;
    }

    public static function rotate(Session $session): string
    {
        $token = bin2hex(random_bytes(32));
        $session->set(self::KEY, $token);
        return $token;
    }

    public static function verify(Context $ctx): void
    {
        if ($ctx->request->isSafeMethod()) {
            return;
        }
        $real = $ctx->session->get(self::KEY);
        $sent = $ctx->request->header('x-csrf-token') ?? '';
        if (!is_string($real) || $real === '' || !hash_equals($real, $sent)) {
            // 403, not 419: 419 is not a real status, and the host's nginx turns unknown codes
            // into a 500 while passing the body through.
            throw HttpError::forbidden(
                'Your session expired. Reload the page and try again.',
                ['csrf_failed' => true],
            );
        }
    }
}
