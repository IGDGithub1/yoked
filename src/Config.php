<?php

declare(strict_types=1);

namespace Yoked;

use RuntimeException;

/**
 * Read-only access to the server's config.php.
 *
 * The file lives one level above public_html and never in the repository, which is public.
 * Keys are read with dot paths: `$config->get('db.host')`.
 */
final class Config
{
    /** @param array<string, mixed> $values */
    public function __construct(private readonly array $values)
    {
    }

    public static function load(string $path): self
    {
        if (!is_file($path)) {
            throw new RuntimeException("Config file not found: {$path}");
        }
        $values = require $path;
        if (!is_array($values)) {
            throw new RuntimeException("Config file must return an array: {$path}");
        }
        /** @var array<string, mixed> $values */
        return new self($values);
    }

    /**
     * Where config.php lives for an app rooted at $root. YOKED_CONFIG wins, so tests and CI
     * can point somewhere else without touching the file the server reads.
     */
    public static function pathFor(string $root): string
    {
        $env = getenv('YOKED_CONFIG');
        return is_string($env) && $env !== '' ? $env : $root . '/config.php';
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $node = $this->values;
        foreach (explode('.', $key) as $part) {
            if (!is_array($node) || !array_key_exists($part, $node)) {
                return $default;
            }
            $node = $node[$part];
        }
        return $node;
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->get($key, $default);
        return is_scalar($value) ? (string) $value : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->get($key, $default);
        return is_bool($value) ? $value : $default;
    }

    public function env(): string
    {
        return $this->string('env', 'production');
    }

    public function isProduction(): bool
    {
        return $this->env() === 'production';
    }
}
