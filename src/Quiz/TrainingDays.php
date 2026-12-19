<?php

declare(strict_types=1);

namespace Yoked\Quiz;

/**
 * The answer to "Which days can you train?": the days picked and how strictly to keep to them.
 * No days picked means any day works.
 *
 * Answers saved before the rule was asked are a plain list of days, and mean "only these days".
 */
final readonly class TrainingDays
{
    /** @param list<Weekday> $days */
    public function __construct(
        public array $days,
        public DayRule $rule = DayRule::Only,
    ) {
    }

    /**
     * From a saved answer, of either shape. Anything unreadable is dropped: this reads answers
     * that were checked when they were saved.
     */
    public static function fromAnswer(mixed $value): self
    {
        if (!is_array($value)) {
            return new self([]);
        }
        $rule = DayRule::Only;
        if (!array_is_list($value)) {
            $rule = DayRule::tryFrom(is_string($value['rule'] ?? null) ? $value['rule'] : '') ?? DayRule::Only;
            $value = is_array($value['days'] ?? null) ? $value['days'] : [];
        }
        $days = [];
        foreach (Weekday::cases() as $day) {
            if (in_array($day->value, $value, true)) {
                $days[] = $day;
            }
        }
        return new self($days, $rule);
    }

    /** Nothing picked: any day works. */
    public function any(): bool
    {
        return $this->days === [];
    }

    /** @return array{days: list<string>, rule: string} */
    public function toArray(): array
    {
        return ['days' => array_map(static fn(Weekday $d): string => $d->value, $this->days), 'rule' => $this->rule->value];
    }
}
