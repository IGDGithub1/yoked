<?php

declare(strict_types=1);

namespace Yoked\Http;

/**
 * Everything a handler needs about the request in flight.
 *
 * Cookies queued here are attached to whatever response the request ends with, including an
 * error, so a refreshed sign-in cookie is never lost to a later failure.
 */
final class Context
{
    /** @var list<Cookie> */
    private array $cookies = [];

    /** @var array<string, mixed>|null */
    public ?array $user = null;

    public bool $userResolved = false;

    public function __construct(
        public readonly Request $request,
        public readonly Session $session,
    ) {
    }

    public function queueCookie(Cookie $cookie): void
    {
        $this->cookies[] = $cookie;
    }

    /** @return list<Cookie> */
    public function cookies(): array
    {
        return $this->cookies;
    }
}
