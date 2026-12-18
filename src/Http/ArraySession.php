<?php

declare(strict_types=1);

namespace Yoked\Http;

/** An in-memory session, for tests. One instance stands for one browser. */
final class ArraySession implements Session
{
    /** @var array<string, mixed> */
    private array $data = [];

    private int $generation = 0;

    public function get(string $key): mixed
    {
        return $this->data[$key] ?? null;
    }

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($this->data[$key]);
    }

    public function regenerate(): void
    {
        $this->generation++;
    }

    public function destroy(): void
    {
        $this->data = [];
        $this->generation++;
    }

    public function close(): void
    {
    }

    /** How many times the id has changed. Tests use it to prove sign-in regenerates. */
    public function generation(): int
    {
        return $this->generation;
    }
}
