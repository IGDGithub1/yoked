<?php

declare(strict_types=1);

namespace Yoked\Programs;

/** One session of the week, as Claude wrote it. */
final readonly class DraftSession
{
    /** @param list<DraftSlot> $slots */
    public function __construct(
        public string $name,
        public string $focus,
        public array $slots,
    ) {
    }

    /** @return array<string, mixed> in the shape of the output schema */
    public function toArray(): array
    {
        return [
            'name'      => $this->name,
            'focus'     => $this->focus,
            'exercises' => array_map(static fn(DraftSlot $s): array => $s->toArray(), $this->slots),
        ];
    }
}
