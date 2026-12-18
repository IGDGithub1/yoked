<?php

declare(strict_types=1);

namespace Yoked\Auth;

use Yoked\Clock;
use Yoked\Db\Db;
use Yoked\Http\Context;
use Yoked\Http\Cookie;
use Yoked\Http\HttpError;
use Yoked\Security\Csrf;

/**
 * Who is signed in.
 *
 * A PHP session carries the user between requests. "Keep me signed in" adds a long-lived
 * selector:validator cookie, so a phone that has been closed for a week does not ask for the
 * password again. Only a hash of the validator is stored, the selector makes lookup constant
 * time, and the token rotates its expiry on every use.
 */
final class Auth
{
    public const string REMEMBER_COOKIE = 'yk_remember';
    private const int REMEMBER_TTL = 60 * 60 * 24 * 60;

    public function __construct(
        private readonly Db $db,
        private readonly Users $users,
        private readonly Clock $clock,
        private readonly bool $secureCookies,
    ) {
    }

    /** @return array<string, mixed>|null */
    public function user(Context $ctx): ?array
    {
        if ($ctx->userResolved) {
            return $ctx->user;
        }
        $ctx->userResolved = true;

        $id = $ctx->session->get('user_id');
        if (!is_int($id)) {
            $id = $this->resumeFromRememberCookie($ctx);
        }
        if ($id === null) {
            return null;
        }

        $user = $this->users->find($id);
        if ($user === null || $user['status'] !== 'active') {
            $this->signOut($ctx);
            return null;
        }
        return $ctx->user = $user;
    }

    /** @return array<string, mixed> */
    public function require(Context $ctx): array
    {
        return $this->user($ctx) ?? throw HttpError::unauthorized();
    }

    public function signIn(Context $ctx, int $userId, bool $remember): void
    {
        // A new session id on every sign-in, so a session id planted before sign-in is useless.
        $ctx->session->regenerate();
        $ctx->session->set('user_id', $userId);
        Csrf::rotate($ctx->session);
        $this->db->run('UPDATE users SET last_seen_at = ? WHERE id = ?', [$this->clock->sql(), $userId]);

        if ($remember) {
            $this->issueRememberToken($ctx, $userId);
        }
        $ctx->userResolved = false;
        $ctx->user = null;
    }

    public function signOut(Context $ctx): void
    {
        $raw = $ctx->request->cookie(self::REMEMBER_COOKIE);
        if ($raw !== null && str_contains($raw, ':')) {
            [$selector] = explode(':', $raw, 2);
            $this->db->run('DELETE FROM auth_tokens WHERE selector = ?', [$selector]);
        }
        $ctx->queueCookie(Cookie::forget(self::REMEMBER_COOKIE, $this->secureCookies));
        $ctx->session->destroy();
        $ctx->user = null;
        $ctx->userResolved = true;
    }

    /** Sign a user out everywhere: every remembered device. */
    public function revokeAll(int $userId): void
    {
        $this->db->run('DELETE FROM auth_tokens WHERE user_id = ?', [$userId]);
    }

    private function issueRememberToken(Context $ctx, int $userId): void
    {
        $selector  = bin2hex(random_bytes(16));
        $validator = bin2hex(random_bytes(32));
        $this->db->run(
            'INSERT INTO auth_tokens (user_id, selector, token_hash, expires_at) VALUES (?, ?, ?, ?)',
            [$userId, $selector, hash('sha256', $validator), $this->clock->sql(self::REMEMBER_TTL)],
        );
        $ctx->queueCookie($this->rememberCookie($selector . ':' . $validator));
    }

    private function resumeFromRememberCookie(Context $ctx): ?int
    {
        $raw = $ctx->request->cookie(self::REMEMBER_COOKIE);
        if ($raw === null || $raw === '') {
            return null;
        }
        $parts = explode(':', $raw, 2);
        if (count($parts) !== 2 || strlen($parts[0]) !== 32 || strlen($parts[1]) !== 64) {
            $ctx->queueCookie(Cookie::forget(self::REMEMBER_COOKIE, $this->secureCookies));
            return null;
        }
        [$selector, $validator] = $parts;

        $row = $this->db->one(
            'SELECT id, user_id, token_hash, expires_at FROM auth_tokens WHERE selector = ?',
            [$selector],
        );
        $valid = $row !== null
            && (string) $row['expires_at'] > $this->clock->sql()
            && hash_equals((string) $row['token_hash'], hash('sha256', $validator));

        if (!$valid) {
            if ($row !== null) {
                $this->db->run('DELETE FROM auth_tokens WHERE id = ?', [$row['id']]);
            }
            $ctx->queueCookie(Cookie::forget(self::REMEMBER_COOKIE, $this->secureCookies));
            return null;
        }

        $userId = (int) $row['user_id'];
        $this->db->run(
            'UPDATE auth_tokens SET expires_at = ?, last_used_at = ? WHERE id = ?',
            [$this->clock->sql(self::REMEMBER_TTL), $this->clock->sql(), $row['id']],
        );
        $ctx->queueCookie($this->rememberCookie($raw));

        $ctx->session->regenerate();
        $ctx->session->set('user_id', $userId);
        Csrf::rotate($ctx->session);
        return $userId;
    }

    private function rememberCookie(string $value): Cookie
    {
        return new Cookie(
            self::REMEMBER_COOKIE,
            $value,
            $this->clock->timestamp() + self::REMEMBER_TTL,
            $this->secureCookies,
        );
    }
}
