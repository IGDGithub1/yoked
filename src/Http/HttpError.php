<?php

declare(strict_types=1);

namespace Yoked\Http;

use RuntimeException;

/**
 * Thrown anywhere during a request to end it with a JSON error.
 *
 * The message is shown to the person using the app, so it says what happened and what to do,
 * in plain words. `extra` carries machine-readable detail for the client.
 */
final class HttpError extends RuntimeException
{
    /** @param array<string, mixed> $extra */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly array $extra = [],
    ) {
        parent::__construct($message, $status);
    }

    /** @param array<string, mixed> $extra */
    public static function badRequest(string $message, array $extra = []): self
    {
        return new self(400, $message, $extra);
    }

    public static function unauthorized(string $message = 'Sign in to continue.'): self
    {
        return new self(401, $message);
    }

    /** @param array<string, mixed> $extra */
    public static function forbidden(string $message, array $extra = []): self
    {
        return new self(403, $message, $extra);
    }

    public static function notFound(string $message = 'Not found.'): self
    {
        return new self(404, $message);
    }

    public static function tooManyRequests(string $message): self
    {
        return new self(429, $message);
    }

    public function toResponse(): Response
    {
        return Response::json(['error' => $this->getMessage(), ...$this->extra], $this->status);
    }
}
