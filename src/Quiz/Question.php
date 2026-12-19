<?php

declare(strict_types=1);

namespace Yoked\Quiz;

/**
 * One quiz question, as the app shows it and the server checks it.
 */
final readonly class Question
{
    /**
     * @param list<array{value: string|int, label: string, hint?: string}> $options
     * @param array<string, mixed> $extra type-specific detail the app needs, such as groups
     */
    public function __construct(
        public string $id,
        public QuestionType $type,
        public string $title,
        public string $help,
        public bool $required,
        public array $options = [],
        public ?int $max = null,
        public ?int $maxLength = null,
        public array $extra = [],
    ) {
    }

    /**
     * Options from an enum of choices, in declaration order, with each one's description as a
     * hint where it has one.
     *
     * @param list<Choice&\BackedEnum> $cases
     * @return list<array{value: string|int, label: string, hint?: string}>
     */
    public static function optionsFrom(array $cases): array
    {
        return array_map(static fn($c): array => [
            'value' => $c->value,
            'label' => $c->label(),
            ...($c instanceof Described ? ['hint' => $c->description()] : []),
        ], $cases);
    }

    /** @return list<string|int> */
    public function values(): array
    {
        return array_column($this->options, 'value');
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id'       => $this->id,
            'type'     => $this->type->value,
            'title'    => $this->title,
            'help'     => $this->help,
            'required' => $this->required,
            'options'  => $this->options,
            ...($this->max === null ? [] : ['max' => $this->max]),
            ...($this->maxLength === null ? [] : ['max_length' => $this->maxLength]),
            ...$this->extra,
        ];
    }
}
