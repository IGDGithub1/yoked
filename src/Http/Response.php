<?php

declare(strict_types=1);

namespace Yoked\Http;

use Closure;
use Throwable;

/**
 * An API response. Built by handlers, sent by the front controller, inspected by tests.
 *
 * A response can carry work to run after it has been sent (`then()`). Shared hosting cuts off
 * slow requests, so anything slow, such as waiting on Claude, answers at once and carries on
 * after the person already has their answer.
 */
final class Response
{
    /**
     * @param array<string, string> $headers
     * @param list<Cookie> $cookies
     * @param list<Closure(): void> $after
     */
    public function __construct(
        public readonly int $status = 200,
        public readonly string $body = '',
        public readonly array $headers = [],
        public readonly array $cookies = [],
        public readonly array $after = [],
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
        return new self($this->status, $this->body, $this->headers, [...$this->cookies, ...$cookies], $this->after);
    }

    /**
     * Run $work after the response has been sent. It must handle its own failures: by the
     * time it runs, nobody is waiting for an error message.
     *
     * @param Closure(): void $work
     */
    public function then(Closure $work): self
    {
        return new self($this->status, $this->body, $this->headers, $this->cookies, [...$this->after, $work]);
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

    /**
     * After send(): let the client go, then run the after-work.
     *
     * The session is closed first. PHP holds a session's lock until the script ends, so the
     * app's next request (polling for the result) would otherwise wait for the work to finish.
     */
    public function finish(Session $session): void
    {
        if ($this->after === []) {
            return;
        }
        $session->close();
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            set_time_limit(0);
        }
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } else {
            // Not PHP-FPM (the built-in server, say): the client waits for the work instead.
            flush();
        }
        try {
            $this->runAfter();
        } catch (Throwable $e) {
            error_log(sprintf('[yoked] after-response work failed: %s: %s', $e::class, $e->getMessage()));
        }
    }

    /** Run the after-work now, in order. Tests call this directly. */
    public function runAfter(): void
    {
        foreach ($this->after as $work) {
            $work();
        }
    }
}
