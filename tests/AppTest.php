<?php

declare(strict_types=1);

namespace Yoked\Tests;

use Yoked\Tests\Support\TestCase;

final class AppTest extends TestCase
{
    public function testHealthReportsADatabaseWithNothingPending(): void
    {
        $r = $this->browser()->get('health');

        self::assertSame(200, $r->status);
        $data = $r->data();
        self::assertIsArray($data);
        self::assertTrue($data['ok']);
        self::assertSame('ok', $data['database']);
        self::assertSame(0, $data['pending_migrations']);
    }

    public function testAnUnknownPathIsA404(): void
    {
        $r = $this->browser()->get('no-such-thing');

        self::assertSame(404, $r->status);
        self::assertSame('No such endpoint.', $r->data()['error'] ?? null);
    }

    public function testAKnownPathUnderTheWrongMethodIsA405(): void
    {
        $b = $this->browser();
        $b->get('session');

        self::assertSame(405, $b->put('session')->status);
    }

    public function testInvalidJsonIsA400(): void
    {
        $b = $this->browser();
        $b->get('session');
        $request = new \Yoked\Http\Request('POST', 'session', [], ['x-csrf-token' => (string) $b->csrf], [], '{not json');

        $r = $this->app->handle($request, $b->session);

        self::assertSame(400, $r->status);
    }

    public function testApiResponsesAreNeverCached(): void
    {
        $r = $this->browser()->get('session');

        self::assertSame('no-store', $r->headers['Cache-Control'] ?? null);
        self::assertStringStartsWith('application/json', $r->headers['Content-Type'] ?? '');
    }
}
