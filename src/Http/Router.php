<?php

declare(strict_types=1);

namespace Yoked\Http;

use Closure;

/**
 * Method + path routing. Patterns use {name} for a path segment: "workouts/{id}".
 *
 * Routes are matched in the order they were added and the first match wins, so a literal path
 * that could also match a pattern ("plan/current" vs "plan/{id}") must be added first.
 */
final class Router
{
    /** @var list<array{string, string, Closure(Context, array<string, string>): Response}> */
    private array $routes = [];

    /** @param Closure(Context, array<string, string>): Response $handler */
    public function add(string $method, string $pattern, Closure $handler): void
    {
        $regex = '#^' . preg_replace('/\{([a-z_]+)\}/', '(?P<$1>[^/]+)', trim($pattern, '/')) . '$#';
        $this->routes[] = [strtoupper($method), $regex, $handler];
    }

    /** @param Closure(Context, array<string, string>): Response $handler */
    public function get(string $pattern, Closure $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    /** @param Closure(Context, array<string, string>): Response $handler */
    public function post(string $pattern, Closure $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    /** @param Closure(Context, array<string, string>): Response $handler */
    public function put(string $pattern, Closure $handler): void
    {
        $this->add('PUT', $pattern, $handler);
    }

    /** @param Closure(Context, array<string, string>): Response $handler */
    public function delete(string $pattern, Closure $handler): void
    {
        $this->add('DELETE', $pattern, $handler);
    }

    public function dispatch(Context $ctx): Response
    {
        $pathMatched = false;
        foreach ($this->routes as [$method, $regex, $handler]) {
            if (preg_match($regex, $ctx->request->path, $m) !== 1) {
                continue;
            }
            $pathMatched = true;
            if ($method !== $ctx->request->method) {
                continue;
            }
            /** @var array<string, string> $params */
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            return $handler($ctx, $params);
        }

        // A known path under the wrong verb is a 405, so a client bug does not look like a
        // missing endpoint.
        if ($pathMatched) {
            throw new HttpError(405, 'That method is not allowed here.');
        }
        throw HttpError::notFound('No such endpoint.');
    }
}
