<?php

declare(strict_types=1);

namespace Yoked\Food;

use DateInterval;
use DateTimeImmutable;
use Yoked\Db\Db;

/**
 * Reading the food log: a day, and the foods someone eats often. (Changes come through the sync
 * queue: FoodChanges.)
 */
final class FoodLog
{
    /** Usuals are foods eaten within this many days. */
    public const int USUALS_DAYS = 90;
    /** At most this many usuals besides the favourites. */
    public const int USUALS_LIMIT = 60;

    public function __construct(private readonly Db $db)
    {
    }

    /**
     * One day: its foods by meal (in the order they were added), the totals, and the weight
     * recorded for it.
     *
     * @return array{date: string, meals: array<string, list<array<string, mixed>>>,
     *   totals: array{calories: float, protein: float, carbs: float, fibre: float, fat: float},
     *   weight: float|null}
     */
    public function day(int $userId, string $date): array
    {
        $rows = $this->db->all(
            'SELECT e.*, f.id IS NOT NULL AS favourite
             FROM food_entries e
             LEFT JOIN food_favourites f
                ON f.user_id = e.user_id AND f.name = e.name AND f.serving = e.serving AND f.starred = 1
             WHERE e.user_id = ? AND e.eaten_on = ? AND e.removed_at IS NULL
             ORDER BY e.logged_at, e.id',
            [$userId, $date],
        );
        $meals = array_fill_keys(array_map(static fn(Meal $m): string => $m->value, Meal::cases()), []);
        $totals = array_fill_keys(Food::NUMBERS, 0.0);
        foreach ($rows as $row) {
            $entry = self::entry($row);
            $meals[(string) $row['meal']][] = $entry;
            foreach (Food::NUMBERS as $key) {
                $totals[$key] += $entry['eaten'][$key] ?? 0.0;
            }
        }
        $weight = $this->db->value('SELECT kg FROM body_weights WHERE user_id = ? AND on_date = ?', [$userId, $date]);
        return [
            'date'   => $date,
            'meals'  => $meals,
            'totals' => array_map(static fn(float $v): float => round($v, 1), $totals),
            'weight' => $weight === null ? null : (float) $weight,
        ];
    }

    /**
     * Foods to add again in one tap: starred favourites first (by name), then the foods eaten in
     * the last USUALS_DAYS days, most often first. Each comes with the amount last eaten, how
     * many times it was eaten, and at which meals, so the app can put a meal's own usuals first.
     * A food is its name and serving; the numbers are the latest it was logged (or starred) with.
     *
     * @return list<array<string, mixed>>
     */
    public function usuals(int $userId, string $today): array
    {
        $since = (new DateTimeImmutable($today))->sub(new DateInterval('P' . self::USUALS_DAYS . 'D'))->format('Y-m-d');
        $recent = $this->db->all(
            "SELECT r.*, f.id IS NOT NULL AS favourite,
                    f.serving_g AS f_serving_g, f.calories AS f_calories, f.protein AS f_protein, f.carbs AS f_carbs,
                    f.fibre AS f_fibre, f.fat AS f_fat, f.reference AS f_reference
             FROM (
                SELECT e.name, e.serving, e.serving_g, e.calories, e.protein, e.carbs, e.fibre, e.fat, e.amount, e.unit,
                       e.reference, e.eaten_on, e.logged_at,
                       ROW_NUMBER() OVER w AS latest,
                       COUNT(*) OVER (PARTITION BY e.name, e.serving) AS times,
                       SUM(e.meal = 'breakfast') OVER (PARTITION BY e.name, e.serving) AS breakfast,
                       SUM(e.meal = 'lunch') OVER (PARTITION BY e.name, e.serving) AS lunch,
                       SUM(e.meal = 'dinner') OVER (PARTITION BY e.name, e.serving) AS dinner,
                       SUM(e.meal = 'snacks') OVER (PARTITION BY e.name, e.serving) AS snacks
                FROM food_entries e
                WHERE e.user_id = ? AND e.removed_at IS NULL AND e.eaten_on >= ?
                WINDOW w AS (PARTITION BY e.name, e.serving ORDER BY e.logged_at DESC, e.id DESC)
             ) r
             LEFT JOIN food_favourites f
                ON f.user_id = ? AND f.name = r.name AND f.serving = r.serving AND f.starred = 1
             WHERE r.latest = 1
             ORDER BY r.times DESC, r.logged_at DESC",
            [$userId, $since, $userId],
        );
        $favourites = [];
        $others = [];
        foreach ($recent as $row) {
            if ((int) $row['favourite'] === 1) {
                // A favourite keeps the numbers it was starred with.
                foreach (['serving_g', 'calories', 'protein', 'carbs', 'fibre', 'fat', 'reference'] as $key) {
                    $row[$key] = $row["f_{$key}"];
                }
                $favourites[] = self::usual($row, true);
            } elseif (count($others) < self::USUALS_LIMIT) {
                $others[] = self::usual($row, false);
            }
        }
        // Favourites not eaten lately.
        $quiet = $this->db->all(
            'SELECT f.* FROM food_favourites f
             WHERE f.user_id = ? AND f.starred = 1 AND NOT EXISTS (
                SELECT 1 FROM food_entries e
                WHERE e.user_id = f.user_id AND e.name = f.name AND e.serving = f.serving
                  AND e.removed_at IS NULL AND e.eaten_on >= ?
             )',
            [$userId, $since],
        );
        foreach ($quiet as $row) {
            $favourites[] = self::usual([...$row, 'amount' => 1, 'unit' => 'serving', 'times' => 0, 'eaten_on' => null], true);
        }
        usort($favourites, static fn(array $a, array $b): int => strcasecmp($a['food']['name'], $b['food']['name']));
        return [...$favourites, ...$others];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function entry(array $row): array
    {
        $food = Food::fromRow($row);
        $amount = (float) $row['amount'];
        $unit = (string) $row['unit'];
        return [
            'id'        => (string) $row['client_id'],
            'meal'      => (string) $row['meal'],
            'food'      => $food->toArray(),
            'amount'    => $amount,
            'unit'      => $unit,
            'eaten'     => $food->numbers(FoodChanges::servings($amount, $unit, $food)),
            'source'    => (string) $row['source'],
            'reference' => $row['reference'] === null ? null : (string) $row['reference'],
            'favourite' => (int) $row['favourite'] === 1,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{food: array{name: string, serving: string, serving_g: float|null, calories: float,
     *   protein: float|null, carbs: float|null, fibre: float|null, fat: float|null}, amount: float,
     *   unit: string, reference: string|null, favourite: bool, times: int, last_eaten: string|null,
     *   meals: array<string, int>}
     */
    private static function usual(array $row, bool $favourite): array
    {
        $food = Food::fromRow($row);
        $unit = (string) $row['unit'];
        if ($unit === 'g' && $food->servingG === null) {
            // A favourite starred without a serving weight cannot be eaten in grams.
            [$row['amount'], $unit] = [1, 'serving'];
        }
        $meals = [];
        foreach (Meal::cases() as $meal) {
            $meals[$meal->value] = (int) ($row[$meal->value] ?? 0);
        }
        return [
            'food'       => $food->toArray(),
            'amount'     => (float) $row['amount'],
            'unit'       => $unit,
            'reference'  => $row['reference'] === null ? null : (string) $row['reference'],
            'favourite'  => $favourite,
            'times'      => (int) $row['times'],
            'last_eaten' => $row['eaten_on'] === null ? null : (string) $row['eaten_on'],
            'meals'      => $meals,
        ];
    }
}
