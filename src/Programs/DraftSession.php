<?php

declare(strict_types=1);

namespace Yoked\Programs;

/** One session of the week, as Claude wrote it: a lifting session or a cardio session. */
final readonly class DraftSession
{
    public const string LIFTING = 'lifting';
    public const string CARDIO = 'cardio';

    /** @param list<DraftSlot> $slots */
    public function __construct(
        public string $name,
        public string $focus,
        public array $slots,
        public string $kind = self::LIFTING,
    ) {
    }

    public function isCardio(): bool
    {
        return $this->kind === self::CARDIO;
    }

    /** @return array<string, mixed> in the shape of the output schema */
    public function toArray(bool $withKind = true): array
    {
        return [
            'name'      => $this->name,
            ...($withKind ? ['kind' => $this->kind] : []),
            'focus'     => $this->focus,
            'exercises' => array_map(static fn(DraftSlot $s): array => $s->toArray(), $this->slots),
        ];
    }
}
