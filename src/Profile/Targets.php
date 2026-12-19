<?php

declare(strict_types=1);

namespace Yoked\Profile;

/**
 * Calorie and macro targets for a day, worked out from the profile (docs/specs/profile.md,
 * "Targets"). Rules with right answers, so code, not Claude.
 *
 * - Resting calories, Mifflin–St Jeor: 10 × kg + 6.25 × cm − 5 × age, plus the sex constant.
 * - Daily calories: resting × (movement factor + 0.05 a training day a week).
 * - Moving towards a target weight: the pace's percent of body weight a week, at 7,700 kcal a
 *   kilogram, taken off or added to the daily calories; never below resting.
 * - Protein from a reference weight (the weight, or the weight at a BMI of 27 if lower).
 * - Fat a share of the calories, never below 0.6 g per kg of the reference; carbs the rest.
 *   Lower carb fixes carbs at a quarter of the calories and gives fat the rest.
 * - Calories round to 10 first; protein and fat come from them and round to 5 g; carbs are what
 *   the rounded figures leave, rounded to 5 g.
 */
final readonly class Targets
{
    public const int KCAL_PER_KG = 7700;
    public const float TRAINING_DAY = 0.05;
    public const float REFERENCE_BMI = 27.0;
    public const float MIN_FAT_PER_KG = 0.6;

    public function __construct(
        public int $calories,
        public int $protein,
        public int $carbs,
        public int $fat,
        public MacroStyle $style,
        /** What the person burns at rest and in a day, in kcal. */
        public int $resting,
        public int $daily,
        /** Expected change in weight a week at these calories, in kg: negative when losing. */
        public float $kgPerWeek,
    ) {
    }

    /**
     * Targets from complete profile answers, or null while an answer they need is missing.
     *
     * @param array<string, mixed> $answers as Profile::answers() returns them
     */
    public static function from(array $answers, int $thisYear, int $trainingDays): ?self
    {
        $kg = $answers['weight'] ?? null;
        $cm = $answers['height'] ?? null;
        $born = $answers['birth_year'] ?? null;
        $sex = Sex::tryFrom(is_string($answers['sex'] ?? null) ? $answers['sex'] : '');
        $movement = Movement::tryFrom(is_string($answers['movement'] ?? null) ? $answers['movement'] : '');
        $macros = $answers['macros'] ?? null;
        $style = is_array($macros) && is_string($macros['style'] ?? null) ? MacroStyle::tryFrom($macros['style']) : null;
        if (!is_numeric($kg) || !is_numeric($cm) || !is_int($born) || $sex === null || $movement === null || $style === null
            || !array_key_exists('target_weight', $answers)) {
            return null;
        }
        $kg = (float) $kg;
        $cm = (float) $cm;

        $direction = Profile::direction($answers);
        $pace = Pace::tryFrom(is_string($answers['pace'] ?? null) ? $answers['pace'] : '');
        if ($direction !== 0 && $pace === null) {
            return null;
        }

        $resting = 10 * $kg + 6.25 * $cm - 5 * ($thisYear - $born) + $sex->constant();
        $daily = $resting * ($movement->factor() + self::TRAINING_DAY * max(0, $trainingDays));
        $change = $pace === null ? 0.0 : $direction * $kg * $pace->percentAWeek($direction < 0) / 100 * self::KCAL_PER_KG / 7;

        if ($style === MacroStyle::Own && is_array($macros['own'] ?? null)) {
            /** @var array{calories: int, protein: int, carbs: int, fat: int} $own */
            $own = $macros['own'];
            return new self(
                $own['calories'], $own['protein'], $own['carbs'], $own['fat'], $style,
                (int) round($resting), (int) round($daily), self::perWeek($own['calories'], $daily),
            );
        }
        if ($style === MacroStyle::Own) {
            return null;
        }

        $calories = self::round(max($resting, $daily + $change), 10);
        $reference = min($kg, self::REFERENCE_BMI * ($cm / 100) ** 2);
        $perKg = match (true) {
            $style === MacroStyle::Protein => 2.2,
            $direction < 0                 => 2.0,
            default                        => 1.8,
        };
        $protein = self::round($reference * $perKg, 5);

        $fat = match ($style) {
            MacroStyle::Protein => $calories * 0.25 / 9,
            MacroStyle::LowCarb => ($calories - 4 * $protein - 4 * ($calories * 0.25 / 4)) / 9,
            default             => $calories * 0.30 / 9,
        };
        $fat = self::round(max($fat, self::MIN_FAT_PER_KG * $reference), 5);
        $carbs = self::round(max(0.0, ($calories - 4 * $protein - 9 * $fat) / 4), 5);

        return new self(
            $calories, $protein, $carbs, $fat, $style,
            (int) round($resting), (int) round($daily), self::perWeek($calories, $daily),
        );
    }

    /** @return array{calories: int, protein: int, carbs: int, fat: int, style: string, resting: int, daily: int, kg_per_week: float} */
    public function toArray(): array
    {
        return [
            'calories'    => $this->calories,
            'protein'     => $this->protein,
            'carbs'       => $this->carbs,
            'fat'         => $this->fat,
            'style'       => $this->style->value,
            'resting'     => $this->resting,
            'daily'       => $this->daily,
            'kg_per_week' => $this->kgPerWeek,
        ];
    }

    private static function perWeek(int $calories, float $daily): float
    {
        return round(($calories - $daily) * 7 / self::KCAL_PER_KG, 2);
    }

    private static function round(float $value, int $step): int
    {
        return (int) (round($value / $step) * $step);
    }
}
