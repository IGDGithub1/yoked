<?php

declare(strict_types=1);

namespace Yoked\Offline;

/**
 * The service worker, made from the built app's index.html: the files to keep on the phone, and
 * a version that changes whenever they do. The script itself is service-worker.js, beside this.
 *
 * It is served through PHP, at /sw, because the host's nginx caches .js files for a year: a
 * service worker cached that long could never be replaced (see CLAUDE.md, "Hosting quirks").
 */
final class ServiceWorker
{
    /** Where the built index.html is: in public_html on a server, in app/dist when working locally. */
    public static function indexIn(string $root): ?string
    {
        foreach (["{$root}/public_html/index.html", "{$root}/app/dist/index.html"] as $file) {
            if (is_file($file)) {
                return $file;
            }
        }
        return null;
    }

    public static function script(string $indexHtml): string
    {
        $template = (string) file_get_contents(__DIR__ . '/service-worker.js');
        return strtr($template, [
            '__VERSION__' => json_encode(substr(hash('sha256', $indexHtml), 0, 12), JSON_THROW_ON_ERROR),
            '__FILES__'   => json_encode(self::files($indexHtml), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ]);
    }

    /**
     * The page and every file of this site that index.html names (the script, the styles, the
     * icons, the manifest).
     *
     * @return list<string>
     */
    public static function files(string $indexHtml): array
    {
        preg_match_all('#\s(?:src|href)="(/(?!/)[^"?\#]*)"#', $indexHtml, $matches);
        return array_values(array_unique(['/', ...$matches[1]]));
    }
}
