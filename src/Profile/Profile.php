<?php

declare(strict_types=1);

namespace Yoked\Profile;

use Yoked\Auth\Users;
use Yoked\Clock;
use Yoked\Db\Db;
use Yoked\Quiz\InvalidAnswer;
use Yoked\Quiz\InvalidAnswers;
use Yoked\Quiz\Question;
use Yoked\Quiz\QuestionType;
use Yoked\Quiz\Quiz;
use Yoked\Quiz\WeightUnit;

/**
 * A person's profile answers: checked, merged and saved, like the quiz's.
 *
 * Two answers live elsewhere: the units on the account (`users.units`), and the weight now as
 * today's body weight (`body_weights`), whose latest is what the profile shows. Everything else
 * is stored in metric in `profile_answers`; the app converts for display.
 */
final class Profile
{
    private const float KG_PER_LB = 0.45359237;
    private const float CM_PER_INCH = 2.54;

    public function __construct(
        private readonly Db $db,
        private readonly Users $users,
        private readonly BodyWeights $weights,
        private readonly Clock $clock,
    ) {
    }

    public function year(): int
    {
        return (int) $this->clock->now()->format('Y');
    }

    /** @return list<Question> */
    public function questions(): array
    {
        return ProfileQuestions::all($this->year());
    }

    /**
     * The saved answers that still fit the questions, in question order, with the units and the
     * latest weight.
     *
     * @return array<string, mixed>
     */
    public function answers(int $userId): array
    {
        $user = $this->users->find($userId);
        $units = WeightUnit::fromSystem((string) ($user['units'] ?? 'imperial'));
        $stored = $this->clean(self::decode($this->db->value('SELECT answers FROM profile_answers WHERE user_id = ?', [$userId])), $units);
        $latest = $this->weights->latest($userId);

        $answers = [];
        foreach ($this->questions() as $question) {
            if ($question->id === 'units') {
                $answers['units'] = $units->value;
            } elseif ($question->id === 'weight') {
                if ($latest !== null) {
                    $answers['weight'] = $latest['kg'];
                }
            } elseif (array_key_exists($question->id, $stored)) {
                $answers[$question->id] = $stored[$question->id];
            }
        }
        return $answers;
    }

    /**
     * Check $input and merge it into the saved answers. A null answer clears that question (the
     * weight now cannot be cleared). Either every answer in $input is saved or none is.
     *
     * @param array<string, mixed> $input question id => answer
     * @return array<string, mixed> every saved answer, as answers() returns them
     * @throws InvalidAnswers
     */
    public function save(int $userId, array $input): array
    {
        $user = $this->users->find($userId);
        $current = WeightUnit::fromSystem((string) ($user['units'] ?? 'imperial'));

        $this->db->tx(function () use ($userId, $input, $user, $current): void {
            $this->db->run(
                "INSERT INTO profile_answers (user_id, version, answers) VALUES (?, ?, '{}')
                 ON DUPLICATE KEY UPDATE user_id = user_id",
                [$userId, ProfileQuestions::VERSION],
            );
            $stored = $this->db->value('SELECT answers FROM profile_answers WHERE user_id = ? FOR UPDATE', [$userId]);
            $answers = $this->clean(self::decode($stored), $current);

            // A change of units in the same save changes how the other messages are worded.
            $units = $current;
            if (isset($input['units']) && is_string($input['units']) && WeightUnit::tryFrom($input['units']) !== null) {
                $units = WeightUnit::from($input['units']);
            }

            $errors = [];
            $weight = null;
            $newUnits = null;
            foreach ($input as $id => $value) {
                $question = ProfileQuestions::find((string) $id, $this->year());
                if ($question === null) {
                    $errors[(string) $id] = 'There is no such question. Reload the app and try again.';
                    continue;
                }
                if ($value === null) {
                    if ($question->id === 'weight' || $question->id === 'units') {
                        $errors[$question->id] = 'This one needs an answer.';
                    } else {
                        unset($answers[$question->id]);
                    }
                    continue;
                }
                try {
                    $clean = $this->check($question, $value, $units);
                } catch (InvalidAnswer $e) {
                    $errors[$question->id] = $e->getMessage();
                    continue;
                }
                if ($question->id === 'units') {
                    $newUnits = WeightUnit::from((string) $clean);
                } elseif ($question->id === 'weight') {
                    $weight = (float) $clean;
                } elseif ($clean === '' || $clean === []) {
                    unset($answers[$question->id]);
                } else {
                    $answers[$question->id] = $clean;
                }
            }
            if ($errors !== []) {
                throw new InvalidAnswers($errors);
            }

            $this->db->run(
                'UPDATE profile_answers SET version = ?, answers = ? WHERE user_id = ?',
                [ProfileQuestions::VERSION, json_encode($answers === [] ? new \stdClass() : $answers, JSON_THROW_ON_ERROR), $userId],
            );
            if ($newUnits !== null) {
                $this->users->setUnits($userId, $newUnits->system());
            }
            if ($weight !== null) {
                $this->weights->record($userId, $this->weights->today((string) ($user['timezone'] ?? 'UTC')), $weight);
            }
        });

        return $this->answers($userId);
    }

    /**
     * Questions not asked, given the answers so far: how fast, when there is no weight to move
     * towards.
     *
     * @param array<string, mixed> $answers
     * @return list<string>
     */
    public static function skipped(array $answers): array
    {
        return self::direction($answers) === 0 ? ['pace'] : [];
    }

    /**
     * Which way the weight is to go: -1 down, 1 up, 0 keep (no target, a target within a
     * kilogram, or not known yet).
     *
     * @param array<string, mixed> $answers
     */
    public static function direction(array $answers): int
    {
        $now = $answers['weight'] ?? null;
        $target = $answers['target_weight'] ?? null;
        if (!is_numeric($now) || !is_numeric($target) || abs((float) $target - (float) $now) <= ProfileQuestions::KEEP_KG) {
            return 0;
        }
        return (float) $target < (float) $now ? -1 : 1;
    }

    /**
     * Required questions still to answer, in question order.
     *
     * @param array<string, mixed> $answers
     * @param list<Question> $questions
     * @return list<string>
     */
    public static function missing(array $answers, array $questions): array
    {
        $skipped = self::skipped($answers);
        $missing = [];
        foreach ($questions as $question) {
            if ($question->required && !array_key_exists($question->id, $answers) && !in_array($question->id, $skipped, true)) {
                $missing[] = $question->id;
            }
        }
        return $missing;
    }

    /** Whether the profile has every answer its targets need. */
    public function complete(int $userId): bool
    {
        return self::missing($this->answers($userId), $this->questions()) === [];
    }

    /**
     * Keep the stored answers that still pass their checks.
     *
     * @param array<string, mixed> $stored
     * @return array<string, mixed>
     */
    private function clean(array $stored, WeightUnit $units): array
    {
        $answers = [];
        foreach ($this->questions() as $question) {
            if ($question->id === 'units' || $question->id === 'weight' || !array_key_exists($question->id, $stored)) {
                continue;
            }
            try {
                $answers[$question->id] = $this->check($question, $stored[$question->id], $units);
            } catch (InvalidAnswer) {
                // Asked again.
            }
        }
        return $answers;
    }

    /** @throws InvalidAnswer */
    private function check(Question $question, mixed $value, WeightUnit $units): mixed
    {
        return match ($question->type) {
            QuestionType::Single => self::one($question, $value),
            QuestionType::Multi  => self::many($question, $value),
            QuestionType::Text   => Quiz::text($value, $question->maxLength ?? ProfileQuestions::AVOID_LENGTH),
            QuestionType::Year   => self::birthYear($question, $value),
            QuestionType::Height => self::height($value, $units),
            QuestionType::Weight => self::weight($question, $value, $units),
            QuestionType::Macros => self::macros($value),
            default              => throw new \LogicException("The profile has no {$question->type->value} questions."),
        };
    }

    private static function one(Question $question, mixed $value): string
    {
        if (!is_string($value) || !in_array($value, $question->values(), true)) {
            throw new InvalidAnswer('Choose one of the options.');
        }
        return $value;
    }

    /** @return list<string> */
    private static function many(Question $question, mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidAnswer('Choose from the options shown.');
        }
        foreach ($value as $item) {
            if (!is_string($item) || !in_array($item, $question->values(), true)) {
                throw new InvalidAnswer('Choose from the options shown.');
            }
        }
        return array_values(array_filter(
            array_map('strval', $question->values()),
            static fn(string $option): bool => in_array($option, $value, true),
        ));
    }

    private static function birthYear(Question $question, mixed $value): int
    {
        $min = (int) ($question->extra['min'] ?? 0);
        $max = (int) ($question->extra['max'] ?? 0);
        if (!is_int($value) || $value < $min || $value > $max) {
            throw new InvalidAnswer("Type the year you were born, between {$min} and {$max}.");
        }
        return $value;
    }

    private static function height(mixed $value, WeightUnit $units): float
    {
        $cm = self::number($value) === null ? null : round((float) $value, 1);
        if ($cm === null || $cm < ProfileQuestions::MIN_CM || $cm > ProfileQuestions::MAX_CM) {
            throw new InvalidAnswer($units === WeightUnit::Pounds
                ? 'Type a height between ' . self::feet(ProfileQuestions::MIN_CM, ceil: true) . ' and ' . self::feet(ProfileQuestions::MAX_CM, ceil: false) . '.'
                : 'Type a height between ' . (int) ProfileQuestions::MIN_CM . ' and ' . (int) ProfileQuestions::MAX_CM . ' cm.');
        }
        return $cm;
    }

    private static function weight(Question $question, mixed $value, WeightUnit $units): float|string
    {
        if ($value === 'none' && isset($question->extra['none_label'])) {
            return 'none';
        }
        $kg = self::number($value) === null ? null : round((float) $value, 2);
        if ($kg === null || $kg < ProfileQuestions::MIN_KG || $kg > ProfileQuestions::MAX_KG) {
            throw new InvalidAnswer($units === WeightUnit::Pounds
                ? 'Type a weight between ' . (int) ceil(ProfileQuestions::MIN_KG / self::KG_PER_LB) . ' and ' . (int) floor(ProfileQuestions::MAX_KG / self::KG_PER_LB) . ' lb.'
                : 'Type a weight between ' . (int) ProfileQuestions::MIN_KG . ' and ' . (int) ProfileQuestions::MAX_KG . ' kg.');
        }
        return $kg;
    }

    /**
     * The style, and the own numbers when the style is "own": each in range, and adding up
     * (protein and carbs 4 kcal a gram, fat 9) to within a tenth of the calories.
     *
     * @return array{style: string, own?: array{calories: int, protein: int, carbs: int, fat: int}}
     */
    private static function macros(mixed $value): array
    {
        $style = is_array($value) && is_string($value['style'] ?? null) ? MacroStyle::tryFrom($value['style']) : null;
        if (!is_array($value) || $style === null || array_diff(array_keys($value), ['style', 'own']) !== []) {
            throw new InvalidAnswer('Choose one of the options.');
        }
        if ($style !== MacroStyle::Own) {
            return ['style' => $style->value];
        }
        $own = $value['own'] ?? null;
        if (!is_array($own)) {
            throw new InvalidAnswer('Type your calories, protein, carbs and fat.');
        }
        $calories = self::own($own, 'calories');
        $protein = self::own($own, 'protein');
        $carbs = self::own($own, 'carbs');
        $fat = self::own($own, 'fat');
        $sum = $protein * 4 + $carbs * 4 + $fat * 9;
        if (abs($sum - $calories) > $calories * 0.1) {
            throw new InvalidAnswer('Your protein, carbs and fat add up to ' . number_format($sum) . ' kcal, not '
                . number_format($calories) . '. Change a number, or set your calories to ' . number_format($sum) . '.');
        }
        return ['style' => $style->value, 'own' => ['calories' => $calories, 'protein' => $protein, 'carbs' => $carbs, 'fat' => $fat]];
    }

    /**
     * One of the own numbers: a whole number within its limits.
     *
     * @param array<mixed> $own
     * @param 'calories'|'protein'|'carbs'|'fat' $key
     */
    private static function own(array $own, string $key): int
    {
        [$min, $max] = ProfileQuestions::OWN_LIMITS[$key];
        $n = $own[$key] ?? null;
        if (!is_int($n) || $n < $min || $n > $max) {
            $unit = $key === 'calories' ? ' kcal' : ' g';
            throw new InvalidAnswer(ucfirst($key) . ' should be a whole number from ' . number_format($min) . ' to ' . number_format($max) . "{$unit}.");
        }
        return $n;
    }

    private static function number(mixed $value): int|float|null
    {
        return is_int($value) || is_float($value) ? $value : null;
    }

    /** A height in feet and inches, rounded into the range. */
    private static function feet(float $cm, bool $ceil): string
    {
        $inches = $cm / self::CM_PER_INCH;
        $inches = (int) ($ceil ? ceil($inches) : floor($inches));
        return intdiv($inches, 12) . ' ft ' . ($inches % 12) . ' in';
    }

    /** @return array<string, mixed> */
    private static function decode(mixed $json): array
    {
        if (!is_string($json)) {
            return [];
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return [];
        }
        /** @var array<string, mixed> $data */
        return $data;
    }
}
