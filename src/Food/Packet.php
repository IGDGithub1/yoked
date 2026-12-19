<?php

declare(strict_types=1);

namespace Yoked\Food;

/**
 * A packaged food as Open Food Facts (or the cache) describes it: numbers per 100 g (or 100 ml),
 * and the packet's serving, or 100 g when it gives none.
 */
final readonly class Packet
{
    public function __construct(
        public string $name,
        public string $serving,
        public float $servingG,
        public float $calories,
        public ?float $protein,
        public ?float $carbs,
        public ?float $fibre,
        public ?float $fat,
    ) {
    }

    /** The food for one serving of the packet, numbers to one decimal place. */
    public function food(): Food
    {
        $per = new Food($this->name, $this->serving, $this->servingG, $this->calories, $this->protein, $this->carbs, $this->fibre, $this->fat);
        $numbers = $per->numbers($this->servingG / 100);
        return new Food(
            $this->name,
            $this->serving,
            $this->servingG,
            round($numbers['calories']),
            $numbers['protein'],
            $numbers['carbs'],
            $numbers['fibre'],
            $numbers['fat'],
        );
    }
}
