<?php

declare(strict_types=1);

namespace Yoked\Http;

/**
 * Server-side session state for one browser.
 *
 * Production uses PHP's native sessions; tests use an in-memory store so a whole sign-in flow
 * can run in-process without a web server.
 */
interface Session
{
    public function get(string $key): mixed;

    public function set(string $key, mixed $value): void;

    public function remove(string $key): void;

    /** Issue a new session id, keeping the data. Call on sign-in to prevent session fixation. */
    public function regenerate(): void;

    /** Drop all data and the session itself. */
    public function destroy(): void;

    /** Save and release the session, so another request from the same browser can use it. */
    public function close(): void;
}
