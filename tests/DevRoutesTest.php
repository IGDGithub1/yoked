<?php

declare(strict_types=1);

namespace Yoked\Tests;

use Yoked\Tests\Support\TestCase;

final class DevRoutesTest extends TestCase
{
    public function testTheProbeDoesNotExistOutsideDev(): void
    {
        $b = $this->browser();
        $b->get('session');

        self::assertSame(404, $b->post('dev/probe', ['seconds' => 0])->status);
        self::assertSame(404, $b->get('dev/probe/abcdefabcdef')->status);
    }

    public function testTheProbeAnswersAtOnceAndRecordsItsWorkAfterwards(): void
    {
        $this->makeApp(['env' => 'dev']);
        $b = $this->browser();
        $b->get('session');
        $b->runAfterWork = false;

        $started = $b->post('dev/probe', ['seconds' => 0]);
        self::assertSame(202, $started->status);
        $id = $started->data()['id'] ?? null;
        self::assertIsString($id);

        $before = $b->get("dev/probe/{$id}")->data();
        self::assertIsArray($before);
        self::assertFalse($before['finished']);
        self::assertSame([], $before['beats']);
        self::assertSame(409, $b->post('dev/probe', ['seconds' => 0])->status, 'one probe at a time');

        $b->runDeferred();

        $after = $b->get("dev/probe/{$id}")->data();
        self::assertIsArray($after);
        self::assertTrue($after['finished']);
        self::assertSame([0], $after['beats']);
        self::assertSame('ok', $after['db_after_idle']);
        self::assertSame(PHP_SAPI, $after['environment']['sapi']);
    }

    public function testTheProbeRejectsABadLength(): void
    {
        $this->makeApp(['env' => 'dev']);
        $b = $this->browser();
        $b->get('session');

        self::assertSame(400, $b->post('dev/probe', ['seconds' => 301])->status);
        self::assertSame(400, $b->post('dev/probe', ['seconds' => 'long'])->status);
        self::assertSame(404, $b->get('dev/probe/../../config')->status);
    }

    public function testTheProbeNeedsTheCsrfToken(): void
    {
        $this->makeApp(['env' => 'dev']);

        self::assertSame(403, $this->browser()->post('dev/probe', ['seconds' => 0])->status);
    }
}
