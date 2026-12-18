<?php

declare(strict_types=1);

namespace Yoked\Http;

final class Cookie
{
    /** @param 'Lax'|'Strict'|'None' $sameSite */
    public function __construct(
        public readonly string $name,
        public readonly string $value,
        public readonly int $expires,
        public readonly bool $secure,
        public readonly bool $httpOnly = true,
        public readonly string $sameSite = 'Lax',
        public readonly string $path = '/',
    ) {
    }

    public static function forget(string $name, bool $secure): self
    {
        return new self($name, '', 1, $secure);
    }

    public function isDeletion(): bool
    {
        return $this->value === '' && $this->expires < time();
    }

    /** @return array{expires: int, path: string, secure: bool, httponly: bool, samesite: 'Lax'|'Strict'|'None'} */
    public function options(): array
    {
        return [
            'expires'  => $this->expires,
            'path'     => $this->path,
            'secure'   => $this->secure,
            'httponly' => $this->httpOnly,
            'samesite' => $this->sameSite,
        ];
    }
}
