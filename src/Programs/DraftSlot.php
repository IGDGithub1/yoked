<?php

declare(strict_types=1);

namespace Yoked\Programs;

/** One exercise in a session, as Claude wrote it. */
final readonly class DraftSlot
{
    public function __construct(
        public string $exercise,
        public int $sets,
        public int $targetMin,
        public int $targetMax,
        public ?int $rir,
        public int $rest,
        public ?string $superset,
        public ?string $note,
        public string $reason,
    ) {
    }

    /** @return array<string, mixed> in the shape of the output schema */
    public function toArray(): array
    {
        return [
            'exercise'     => $this->exercise,
            'sets'         => $this->sets,
            'target_min'   => $this->targetMin,
            'target_max'   => $this->targetMax,
            'rir'          => $this->rir,
            'rest_seconds' => $this->rest,
            'superset'     => $this->superset,
            'note'         => $this->note,
            'reason'       => $this->reason,
        ];
    }
}
