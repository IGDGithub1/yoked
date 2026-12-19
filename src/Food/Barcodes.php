<?php

declare(strict_types=1);

namespace Yoked\Food;

use Yoked\Clock;
use Yoked\Db\Db;

/**
 * Packaged foods by barcode: the shared cache first, then Open Food Facts, whose answers are
 * kept for CACHE_DAYS. (Claude's guess at a code neither knows is FoodSearch's, and is not
 * kept: a guess should not outlive the scan it was made for.)
 */
final class Barcodes
{
    public const int CACHE_DAYS = 90;
    public const string CODE = '/^\d{8,14}$/';

    public function __construct(
        private readonly Db $db,
        private readonly Clock $clock,
        private readonly FoodFacts $facts,
    ) {
    }

    /**
     * The packet for $code, or null when Open Food Facts does not know it.
     *
     * @throws FoodFactsUnavailable
     */
    public function find(string $code): ?Packet
    {
        $row = $this->db->one(
            'SELECT * FROM food_barcodes WHERE code = ? AND fetched_at > ?',
            [$code, $this->clock->sql(-self::CACHE_DAYS * 86400)],
        );
        if ($row !== null) {
            $food = Food::fromRow($row);
            return new Packet($food->name, $food->serving, (float) $food->servingG, $food->calories, $food->protein, $food->carbs, $food->fibre, $food->fat);
        }
        $packet = $this->facts->product($code);
        if ($packet !== null) {
            $values = [
                $packet->name, $packet->serving, $packet->servingG, $packet->calories,
                $packet->protein, $packet->carbs, $packet->fibre, $packet->fat, $this->clock->sql(),
            ];
            $this->db->run(
                'INSERT INTO food_barcodes (name, serving, serving_g, calories, protein, carbs, fibre, fat, fetched_at, code)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE name = ?, serving = ?, serving_g = ?, calories = ?, protein = ?, carbs = ?,
                    fibre = ?, fat = ?, fetched_at = ?',
                [...$values, $code, ...$values],
            );
        }
        return $packet;
    }
}
