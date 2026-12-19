<?php

declare(strict_types=1);

namespace Yoked\Food;

use DateInterval;
use Yoked\Clock;
use Yoked\Db\Db;
use Yoked\LocalDate;
use Yoked\Profile\BodyWeights;
use Yoked\Profile\ProfileQuestions;
use Yoked\Workouts\Sync;

/**
 * Food changes from the phone's queue, applied for Sync (which checks the id and the time first
 * and answers the phone). The same rules as sets: a change sent twice changes nothing, an older
 * change never overwrites a newer one, and a removed food stays removed.
 *
 *   food         add or change a food eaten: { id, at, date, meal, food: {...}, amount, unit,
 *                source, reference? }. The id is the entry's, made on the phone.
 *   food_remove  { id, at }: take that entry off.
 *   favourite    { id, at, food: {...}, reference?, starred }: star or unstar a food, found by
 *                its name and serving.
 *   weight       { id, at, date, kg }: the day's weight; a newer one replaces it.
 *
 * Each method returns null when saved (or already had), or why not.
 */
final class FoodChanges
{
    public const float MAX_SERVINGS = 100.0;
    public const float MAX_GRAMS_EATEN = 10000.0;

    public function __construct(
        private readonly Db $db,
        private readonly Clock $clock,
        private readonly BodyWeights $bodyWeights,
    ) {
    }

    /** @param array<mixed> $change */
    public function entry(int $userId, string $id, string $at, array $change): ?string
    {
        $date = LocalDate::parse($change['date'] ?? null);
        $error = $this->dayError($date);
        if ($date === null || $error !== null) {
            return $error;
        }
        $meal = is_string($change['meal'] ?? null) ? Meal::tryFrom($change['meal']) : null;
        if ($meal === null) {
            return 'A food goes in breakfast, lunch, dinner or snacks.';
        }
        $food = Food::check($change['food'] ?? null);
        if (is_string($food)) {
            return $food;
        }
        $amount = self::amount($change['amount'] ?? null, $change['unit'] ?? null, $food);
        if (is_string($amount)) {
            return $amount;
        }
        [$amount, $unit] = $amount;
        $source = is_string($change['source'] ?? null) ? Source::tryFrom($change['source']) : null;
        if ($source === null) {
            return 'Say where the food came from: search, barcode, usual, hand or quick.';
        }
        $reference = self::reference($change['reference'] ?? null);
        if ($reference === false) {
            return 'A barcode is 8 to 14 digits.';
        }

        return $this->db->tx(function () use ($userId, $id, $at, $date, $meal, $food, $amount, $unit, $source, $reference): ?string {
            $existing = $this->db->one('SELECT user_id, changed_at, removed_at FROM food_entries WHERE client_id = ? FOR UPDATE', [$id]);
            $values = [$date, $meal->value, ...$food->columns(), $amount, $unit, $source->value, $reference];
            if ($existing === null) {
                $this->db->insert(
                    'INSERT INTO food_entries (eaten_on, meal, name, serving, serving_g, calories, protein, carbs, fibre, fat,
                        amount, unit, source, reference, user_id, client_id, logged_at, changed_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [...$values, $userId, $id, $at, $at],
                );
                return null;
            }
            if ((int) $existing['user_id'] !== $userId) {
                return Sync::NOT_YOURS;
            }
            if ($existing['removed_at'] === null && (string) $existing['changed_at'] < $at) {
                $this->db->run(
                    'UPDATE food_entries SET eaten_on = ?, meal = ?, name = ?, serving = ?, serving_g = ?, calories = ?,
                        protein = ?, carbs = ?, fibre = ?, fat = ?, amount = ?, unit = ?, source = ?, reference = ?,
                        changed_at = ?
                     WHERE client_id = ?',
                    [...$values, $at, $id],
                );
            }
            return null;
        });
    }

    public function remove(int $userId, string $id, string $at): ?string
    {
        $entry = $this->db->one('SELECT user_id, removed_at FROM food_entries WHERE client_id = ?', [$id]);
        if ($entry === null) {
            // Never saved, so there is nothing to remove.
            return null;
        }
        if ((int) $entry['user_id'] !== $userId) {
            return Sync::NOT_YOURS;
        }
        if ($entry['removed_at'] === null) {
            $this->db->run(
                'UPDATE food_entries SET removed_at = ?, changed_at = GREATEST(changed_at, ?) WHERE client_id = ?',
                [$at, $at, $id],
            );
        }
        return null;
    }

    /** @param array<mixed> $change */
    public function favourite(int $userId, string $at, array $change): ?string
    {
        $food = Food::check($change['food'] ?? null);
        if (is_string($food)) {
            return $food;
        }
        $starred = $change['starred'] ?? null;
        if (!is_bool($starred)) {
            return 'Say whether the food is starred.';
        }
        $reference = self::reference($change['reference'] ?? null);
        if ($reference === false) {
            return 'A barcode is 8 to 14 digits.';
        }

        return $this->db->tx(function () use ($userId, $at, $food, $starred, $reference): ?string {
            $existing = $this->db->one(
                'SELECT id, changed_at FROM food_favourites WHERE user_id = ? AND name = ? AND serving = ? FOR UPDATE',
                [$userId, $food->name, $food->serving],
            );
            $values = [...$food->columns(), $reference, $starred ? 1 : 0, $at];
            if ($existing === null) {
                $this->db->insert(
                    'INSERT INTO food_favourites (name, serving, serving_g, calories, protein, carbs, fibre, fat, reference,
                        starred, changed_at, user_id)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [...$values, $userId],
                );
            } elseif ((string) $existing['changed_at'] < $at) {
                // Starring again keeps the numbers it was starred with last.
                $this->db->run(
                    'UPDATE food_favourites SET name = ?, serving = ?, serving_g = ?, calories = ?, protein = ?, carbs = ?,
                        fibre = ?, fat = ?, reference = ?, starred = ?, changed_at = ?
                     WHERE id = ?',
                    [...$values, (int) $existing['id']],
                );
            }
            return null;
        });
    }

    /** @param array<mixed> $change */
    public function weight(int $userId, string $at, array $change): ?string
    {
        $date = LocalDate::parse($change['date'] ?? null);
        $error = $this->dayError($date);
        if ($date === null || $error !== null) {
            return $error;
        }
        $kg = $change['kg'] ?? null;
        if (!Food::isNumber($kg) || $kg < ProfileQuestions::MIN_KG || $kg > ProfileQuestions::MAX_KG) {
            return 'A weight is from ' . (int) ProfileQuestions::MIN_KG . ' to ' . (int) ProfileQuestions::MAX_KG . ' kg.';
        }
        $this->bodyWeights->record($userId, $date, (float) $kg, $at);
        return null;
    }

    /**
     * Why food or a weight cannot be logged for $date, or null when it can: the day must exist
     * and not be ahead of today anywhere in the world (a day past today in UTC), so a phone in
     * any time zone can log its own today.
     *
     * @return ($date is null ? string : string|null)
     */
    private function dayError(?string $date): ?string
    {
        if ($date === null) {
            return 'Say which day, as YYYY-MM-DD.';
        }
        if ($date > $this->clock->now()->add(new DateInterval('P1D'))->format('Y-m-d')) {
            return 'That day is still to come.';
        }
        if ($date < '2000-01-01') {
            return 'That day is too long ago.';
        }
        return null;
    }

    /**
     * How much was eaten: a number of servings, or grams of a food whose serving weight is known.
     *
     * @return array{0: float, 1: 'serving'|'g'}|string
     */
    public static function amount(mixed $amount, mixed $unit, Food $food): array|string
    {
        if ($unit !== 'serving' && $unit !== 'g') {
            return 'An amount is in servings or grams.';
        }
        if ($unit === 'g' && $food->servingG === null) {
            return 'Grams need the weight of a serving. Give that, or the amount in servings.';
        }
        $max = $unit === 'g' ? self::MAX_GRAMS_EATEN : self::MAX_SERVINGS;
        $rounded = Food::isNumber($amount) ? round((float) $amount, 2) : 0.0;
        if ($rounded <= 0 || $rounded > $max) {
            return $unit === 'g'
                ? 'An amount in grams is more than 0 and at most ' . (int) $max . '.'
                : 'An amount is more than 0 and at most ' . (int) $max . ' servings.';
        }
        return [$rounded, $unit];
    }

    /** How many servings an amount is. */
    public static function servings(float $amount, string $unit, Food $food): float
    {
        return $unit === 'g' && $food->servingG !== null ? $amount / $food->servingG : $amount;
    }

    /** @return string|null|false the barcode, null for none, or false when it is not one */
    private static function reference(mixed $value): string|null|false
    {
        if ($value === null) {
            return null;
        }
        return is_string($value) && preg_match('/^\d{8,14}$/', $value) === 1 ? $value : false;
    }
}
