<?php

declare(strict_types=1);

namespace Yoked\Tests;

use Yoked\Http\Response;
use Yoked\Offline\ServiceWorker;
use Yoked\Tests\Support\TestCase;

/**
 * The service worker at /sw: made from the built index.html, and never cached.
 */
final class OfflineTest extends TestCase
{
    private const string INDEX = <<<'HTML'
        <!doctype html>
        <html lang="en">
          <head>
            <link rel="icon" href="/assets/favicon-32-AAAA.png" sizes="32x32" type="image/png" />
            <link rel="apple-touch-icon" href="/assets/apple-touch-icon-BBBB.png" />
            <script type="module" crossorigin src="/assets/index-CCCC.js"></script>
            <link rel="stylesheet" crossorigin href="/assets/index-DDDD.css">
            <link rel="manifest" href="/manifest.webmanifest">
            <link rel="preconnect" href="https://example.com">
            <link rel="preconnect" href="//cdn.example.com">
          </head>
          <body><div id="root"></div></body>
        </html>
        HTML;

    /** @var list<string> index files written by a test, removed after it */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->files, 'is_file'));
        parent::tearDown();
    }

    public function testTheWorkerKeepsThePageAndTheFilesItNames(): void
    {
        $index = $this->index(self::INDEX);
        $this->makeApp(['app_index' => $index]);
        $response = $this->browser()->get('sw');

        self::assertSame(200, $response->status);
        self::assertSame('text/javascript; charset=utf-8', $response->headers['Content-Type']);
        self::assertSame('no-store', $response->headers['Cache-Control']);
        self::assertStringContainsString(
            'const FILES = ["/","/assets/favicon-32-AAAA.png","/assets/apple-touch-icon-BBBB.png","/assets/index-CCCC.js","/assets/index-DDDD.css","/manifest.webmanifest"];',
            $response->body,
        );
        self::assertStringNotContainsString('__VERSION__', $response->body);
        self::assertSame([], $this->cookieNames($response), 'no session for the worker');

        // A new build is a new version, so the new worker replaces the old one.
        preg_match('/const VERSION = "([0-9a-f]{12})";/', $response->body, $first);
        file_put_contents($index, str_replace('CCCC', 'EEEE', self::INDEX));
        preg_match('/const VERSION = "([0-9a-f]{12})";/', $this->browser()->get('sw')->body, $second);
        self::assertNotEmpty($first[1] ?? '');
        self::assertNotSame($first[1], $second[1] ?? '');
    }

    public function testNoBuildNoWorker(): void
    {
        $this->makeApp(['app_index' => sys_get_temp_dir() . '/yoked-no-such-index.html']);
        $response = $this->browser()->get('sw');
        self::assertSame(404, $response->status);
        self::assertSame('The app has not been built yet.', $this->data($response)['error']);
    }

    public function testTheBuildIsFoundWhereTheSiteKeepsIt(): void
    {
        $root = sys_get_temp_dir() . '/yoked-root-' . bin2hex(random_bytes(4));
        mkdir("{$root}/public_html", 0777, true);
        mkdir("{$root}/app/dist", 0777, true);
        self::assertNull(ServiceWorker::indexIn($root));
        touch("{$root}/app/dist/index.html");
        self::assertSame("{$root}/app/dist/index.html", ServiceWorker::indexIn($root), 'working locally');
        touch("{$root}/public_html/index.html");
        self::assertSame("{$root}/public_html/index.html", ServiceWorker::indexIn($root), 'on a server');
        array_map('unlink', ["{$root}/app/dist/index.html", "{$root}/public_html/index.html"]);
        array_map('rmdir', ["{$root}/app/dist", "{$root}/app", "{$root}/public_html", $root]);
    }

    private function index(string $html): string
    {
        $file = sys_get_temp_dir() . '/yoked-index-' . bin2hex(random_bytes(4)) . '.html';
        file_put_contents($file, $html);
        $this->files[] = $file;
        return $file;
    }

    /** @return list<string> */
    private function cookieNames(Response $response): array
    {
        return array_map(static fn($c): string => $c->name, $response->cookies);
    }

    /** @return array<string, mixed> */
    private function data(Response $response): array
    {
        $data = $response->data();
        self::assertIsArray($data, $response->body);
        /** @var array<string, mixed> $data */
        return $data;
    }
}
