<?php

declare(strict_types=1);

namespace Yoked\Tests;

use PHPUnit\Framework\TestCase;
use Yoked\Http\Response;

final class ResponseTest extends TestCase
{
    public function testAPlainResponseSendsOnlyItsOwnHeaders(): void
    {
        $headers = Response::json(['ok' => true])->headersToSend();

        self::assertArrayNotHasKey('Content-Length', $headers);
        self::assertArrayNotHasKey('Connection', $headers);
        self::assertSame('no-store', $headers['Cache-Control']);
    }

    public function testAfterWorkWaitsAndThenRunsInOrder(): void
    {
        $ran = [];
        $response = Response::json(['ok' => true], 202)
            ->then(static function () use (&$ran): void {
                $ran[] = 'first';
            })
            ->then(static function () use (&$ran): void {
                $ran[] = 'second';
            })
            ->withCookies([]);

        self::assertSame([], $ran, 'nothing runs while the response is being built');
        self::assertCount(2, $response->after, 'adding cookies keeps the work');

        $response->runAfter();

        self::assertSame(['first', 'second'], $ran);
    }

    public function testAResponseWithAfterWorkSaysWhereItEnds(): void
    {
        // Without PHP-FPM the connection stays open while the work runs; the length is what
        // lets the browser finish reading. It counts bytes, not characters.
        $response = Response::json(['note' => 'café'], 202)->then(static function (): void {
        });

        $headers = $response->headersToSend();

        self::assertSame((string) strlen($response->body), $headers['Content-Length']);
        self::assertSame('16', $headers['Content-Length']);
        self::assertSame('close', $headers['Connection']);
        self::assertSame('application/json; charset=utf-8', $headers['Content-Type']);
    }
}
