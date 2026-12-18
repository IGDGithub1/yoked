<?php

declare(strict_types=1);

namespace Yoked\Tests\Support;

use Yoked\App;
use Yoked\Http\ArraySession;
use Yoked\Http\Request;
use Yoked\Http\Response;

/**
 * One simulated browser: a session, a cookie jar, and the CSRF token the app last handed out.
 *
 * Requests go straight into App::handle(), so a test exercises routing, CSRF, sessions and the
 * JSON contract exactly as the browser would, without a web server.
 */
final class TestClient
{
    public ArraySession $session;

    /** @var array<string, string> */
    public array $cookies = [];

    public ?string $csrf = null;

    public string $ip = '203.0.113.7';

    /**
     * Work a response carries for after it is sent runs as soon as the response comes back,
     * as it would on the server. Set false to hold it in $deferred and run it by hand, to see
     * the state in between.
     */
    public bool $runAfterWork = true;

    /** @var list<Response> */
    public array $deferred = [];

    public function __construct(private readonly App $app)
    {
        $this->session = new ArraySession();
    }

    /** @param array<string, string> $query */
    public function get(string $path, array $query = []): Response
    {
        return $this->send('GET', $path, null, $query);
    }

    /** @param array<string, mixed> $body */
    public function post(string $path, array $body = []): Response
    {
        return $this->send('POST', $path, $body);
    }

    /** @param array<string, mixed> $body */
    public function put(string $path, array $body = []): Response
    {
        return $this->send('PUT', $path, $body);
    }

    public function delete(string $path): Response
    {
        return $this->send('DELETE', $path);
    }

    /** Fetch the session state first, the way the app does on load, so writes carry a token. */
    public function signIn(string $email, string $password, bool $remember = false): Response
    {
        $this->get('session');
        return $this->post('session', ['email' => $email, 'password' => $password, 'remember' => $remember]);
    }

    /** Run the after-work held back while $runAfterWork was false. */
    public function runDeferred(): void
    {
        $deferred = $this->deferred;
        $this->deferred = [];
        foreach ($deferred as $response) {
            $response->runAfter();
        }
    }

    /** The same browser after it was closed: cookies survive, the session does not. */
    public function reopen(): void
    {
        $this->session = new ArraySession();
        $this->csrf = null;
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $query
     * @param array<string, string> $headers
     */
    public function send(string $method, string $path, ?array $body = null, array $query = [], array $headers = []): Response
    {
        if ($this->csrf !== null && !isset($headers['x-csrf-token'])) {
            $headers['x-csrf-token'] = $this->csrf;
        }
        $request = new Request(
            $method,
            trim($path, '/'),
            $query,
            $headers,
            $this->cookies,
            $body === null ? '' : (string) json_encode($body),
            $this->ip,
        );
        $response = $this->app->handle($request, $this->session);
        if ($response->after !== []) {
            if ($this->runAfterWork) {
                $response->runAfter();
            } else {
                $this->deferred[] = $response;
            }
        }

        foreach ($response->cookies as $cookie) {
            if ($cookie->isDeletion()) {
                unset($this->cookies[$cookie->name]);
            } else {
                $this->cookies[$cookie->name] = $cookie->value;
            }
        }
        $data = $response->data();
        if (is_array($data) && isset($data['csrf']) && is_string($data['csrf'])) {
            $this->csrf = $data['csrf'];
        }
        return $response;
    }
}
