<?php

declare(strict_types=1);

namespace Yoked\Http;

/**
 * An API response. Built by handlers, sent by the front controller, inspected by tests.
 */
final class Response
{
    /**
     * @param array<string, string> $headers
     * @param list<Cookie> $cookies
     */
    public function __construct(
        public readonly int $status = 200,
        public readonly string $body = '',
        public readonly array $headers = [],
        public readonly array $cookies = [],
    ) {
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self(
            $status,
            json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            [
                'Content-Type'  => 'application/json; charset=utf-8',
                // Nothing the API returns may be cached by the browser or by the host's nginx.
                'Cache-Control' => 'no-store',
            ],
        );
    }

    /** @param list<Cookie> $cookies */
    public function withCookies(array $cookies): self
    {
        return new self($this->status, $this->body, $this->headers, [...$this->cookies, ...$cookies]);
    }

    /** The decoded JSON body. For tests and for callers that inspect a response. */
    public function data(): mixed
    {
        return json_decode($this->body, true);
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}");
        }
        foreach ($this->cookies as $cookie) {
            setcookie($cookie->name, $cookie->value, $cookie->options());
        }
        echo $this->body;
    }
}
