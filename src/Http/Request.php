<?php

declare(strict_types=1);

namespace Yoked\Http;

use JsonException;

/**
 * An incoming API request, built from PHP's globals in production and by hand in tests.
 *
 * `path` is relative to the API mount point and has no leading or trailing slash:
 * a request for /api/session arrives here as "session".
 */
final class Request
{
    /** @var array<string, mixed>|null */
    private ?array $decoded = null;

    /**
     * @param array<string, string> $query
     * @param array<string, string> $headers lower-case names
     * @param array<string, string> $cookies
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $headers = [],
        public readonly array $cookies = [],
        public readonly string $body = '',
        public readonly string $ip = '0.0.0.0',
    ) {
    }

    public static function fromGlobals(): self
    {
        $uri  = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $path = trim((string) preg_replace('#^.*?/api(?:/|$)#', '', $uri), '/');

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'HTTP_') && is_string($value)) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE']) && is_string($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = $_SERVER['CONTENT_TYPE'];
        }

        /** @var array<string, string> $query */
        $query = array_filter($_GET, 'is_string');
        /** @var array<string, string> $cookies */
        $cookies = array_filter($_COOKIE, 'is_string');

        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $path,
            $query,
            $headers,
            $cookies,
            (string) file_get_contents('php://input'),
            (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'),
        );
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function cookie(string $name): ?string
    {
        return $this->cookies[$name] ?? null;
    }

    public function isSafeMethod(): bool
    {
        return in_array($this->method, ['GET', 'HEAD', 'OPTIONS'], true);
    }

    /**
     * The JSON body as an object. An empty body is an empty object; anything that is not a
     * JSON object is a 400.
     *
     * @return array<string, mixed>
     */
    public function json(): array
    {
        if ($this->decoded !== null) {
            return $this->decoded;
        }
        if (trim($this->body) === '') {
            return $this->decoded = [];
        }
        try {
            $data = json_decode($this->body, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw HttpError::badRequest('The request body is not valid JSON.');
        }
        if (!is_array($data) || array_is_list($data) && $data !== []) {
            throw HttpError::badRequest('The request body must be a JSON object.');
        }
        /** @var array<string, mixed> $data */
        return $this->decoded = $data;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->json()[$key] ?? $default;
    }

    public function string(string $key): string
    {
        $value = $this->input($key, '');
        return is_string($value) ? trim($value) : '';
    }
}
