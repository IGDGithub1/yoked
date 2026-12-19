<?php

declare(strict_types=1);

namespace Yoked\Food;

/**
 * A food and its numbers for one serving: what a search or a barcode finds, what a favourite
 * keeps, and what an entry logs (with an amount of it).
 *
 * Calories are always known. Protein, carbs, fibre and fat can be unknown (null) for a food added
 * by hand; they count as nothing in a day's totals. Carbs are total carbohydrate, fibre included.
 */
final readonly class Food
{
    public const int NAME_LENGTH = 200;
    public const int SERVING_LENGTH = 60;
    public const float MAX_SERVING_G = 5000.0;
    public const float MAX_CALORIES = 10000.0;
    public const float MAX_GRAMS = 1000.0;

    /** The numbers, in the order they are stored and shown. */
    public const array NUMBERS = ['calories', 'protein', 'carbs', 'fibre', 'fat'];

    public function __construct(
        public string $name,
        public string $serving,
        public ?float $servingG,
        public float $calories,
        public ?float $protein,
        public ?float $carbs,
        public ?float $fibre,
        public ?float $fat,
    ) {
    }

    /**
     * A food as the phone sends it, checked: { name, serving, serving_g, calories, protein,
     * carbs, fibre, fat }. Numbers are rounded to one decimal place.
     *
     * @return self|string the food, or what is wrong with it
     */
    public static function check(mixed $input): self|string
    {
        if (!is_array($input)) {
            return 'A food needs its name, serving and numbers.';
        }
        $name = self::text($input['name'] ?? null);
        if ($name === '') {
            return 'A food needs a name.';
        }
        if (mb_strlen($name) > self::NAME_LENGTH) {
            return 'Keep the name of a food to ' . self::NAME_LENGTH . ' characters.';
        }
        $serving = self::text($input['serving'] ?? null);
        if ($serving === '') {
            return 'A food needs its serving, such as "1 cup".';
        }
        if (mb_strlen($serving) > self::SERVING_LENGTH) {
            return 'Keep the serving to ' . self::SERVING_LENGTH . ' characters.';
        }
        $servingG = $input['serving_g'] ?? null;
        if ($servingG !== null && (!self::isNumber($servingG) || $servingG <= 0 || $servingG > self::MAX_SERVING_G)) {
            return 'The weight of a serving is more than 0 and at most ' . (int) self::MAX_SERVING_G . ' g, or left empty.';
        }
        $calories = $input['calories'] ?? null;
        if (!self::isNumber($calories) || $calories < 0 || $calories > self::MAX_CALORIES) {
            return 'Calories are from 0 to ' . (int) self::MAX_CALORIES . '.';
        }
        $grams = [];
        foreach (['protein' => 'Protein', 'carbs' => 'Carbs', 'fibre' => 'Fibre', 'fat' => 'Fat'] as $key => $label) {
            $value = $input[$key] ?? null;
            if ($value !== null && (!self::isNumber($value) || $value < 0 || $value > self::MAX_GRAMS)) {
                return "{$label} is from 0 to " . (int) self::MAX_GRAMS . ' g, or left empty.';
            }
            $grams[$key] = $value === null ? null : round((float) $value, 1);
        }
        $servingG = $servingG === null ? null : round((float) $servingG, 1);
        return new self(
            $name,
            $serving,
            $servingG === 0.0 ? null : $servingG,
            round((float) $calories, 1),
            $grams['protein'],
            $grams['carbs'],
            $grams['fibre'],
            $grams['fat'],
        );
    }

    /** @param array<string, mixed> $row a row with the food's columns */
    public static function fromRow(array $row): self
    {
        $number = static fn(mixed $v): ?float => $v === null ? null : (float) $v;
        return new self(
            (string) $row['name'],
            (string) $row['serving'],
            $number($row['serving_g'] ?? null),
            (float) $row['calories'],
            $number($row['protein'] ?? null),
            $number($row['carbs'] ?? null),
            $number($row['fibre'] ?? null),
            $number($row['fat'] ?? null),
        );
    }

    /**
     * The numbers for $servings servings, to one decimal place.
     *
     * @return array{calories: float, protein: float|null, carbs: float|null, fibre: float|null, fat: float|null}
     */
    public function numbers(float $servings = 1.0): array
    {
        $times = static fn(?float $v): ?float => $v === null ? null : round($v * $servings, 1);
        return [
            'calories' => round($this->calories * $servings, 1),
            'protein'  => $times($this->protein),
            'carbs'    => $times($this->carbs),
            'fibre'    => $times($this->fibre),
            'fat'      => $times($this->fat),
        ];
    }

    /**
     * @return array{name: string, serving: string, serving_g: float|null, calories: float,
     *   protein: float|null, carbs: float|null, fibre: float|null, fat: float|null}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'serving' => $this->serving, 'serving_g' => $this->servingG, ...$this->numbers()];
    }

    /**
     * Values for the columns name, serving, serving_g, calories, protein, carbs, fibre, fat.
     *
     * @return list<string|float|null>
     */
    public function columns(): array
    {
        return [
            $this->name, $this->serving, $this->servingG,
            $this->calories, $this->protein, $this->carbs, $this->fibre, $this->fat,
        ];
    }

    /** Trimmed, with runs of spaces and line breaks made one space. */
    public static function text(mixed $value): string
    {
        return is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';
    }

    /** @phpstan-assert-if-true int|float $value */
    public static function isNumber(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite((float) $value);
    }
}
