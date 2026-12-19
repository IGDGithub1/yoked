<?php

declare(strict_types=1);

/**
 * Router script for PHP's built-in web server, standing in for .htaccess during local work.
 *
 *   php -S 127.0.0.1:8080 bin/dev-router.php
 *
 * /api/* and the service worker (/sw) go to the front controller. Anything else is served
 * from the built app in app/dist, falling back to index.html for client-side routes. During
 * front-end work, run `npm run dev` in app/ instead: Vite serves the app and forwards /api here.
 */

$root = dirname(__DIR__);
$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

if (preg_match('#^/api(/|$)#', $path) === 1 || $path === '/sw') {
    require $root . '/public_html/api/index.php';
    return true;
}

$dist = $root . '/app/dist';
$file = realpath($dist . $path);
if ($file !== false && str_starts_with($file, $dist . '/') && is_file($file)) {
    // Sent here rather than with `return false`, which would look in the server's own
    // document root instead of app/dist.
    $types = [
        'html' => 'text/html; charset=utf-8',
        'js' => 'text/javascript; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'json' => 'application/json',
        'webmanifest' => 'application/manifest+json',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'ico' => 'image/x-icon',
        'woff2' => 'font/woff2',
        'wasm' => 'application/wasm',
    ];
    $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    header('Content-Type: ' . ($types[$extension] ?? 'application/octet-stream'));
    readfile($file);
    return true;
}

$index = $dist . '/index.html';
if (is_file($index)) {
    header('Content-Type: text/html; charset=utf-8');
    readfile($index);
    return true;
}

http_response_code(404);
echo "No build yet. Run `npm run build` in app/, or `npm run dev` for live reloading.\n";
return true;
