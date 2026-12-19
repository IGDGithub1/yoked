<?php

declare(strict_types=1);

namespace Yoked\Quiz;

use Yoked\Auth\Users;
use Yoked\Db\Db;

/**
 * A user's quiz answers: checked, merged and saved.
 *
 * Answers are saved as they are given, one screen at a time, so any subset is allowed. Each
 * answer is checked when it is saved, and again when it is read, because the questions or the
 * exercise library may have changed since: an answer that no longer fits is dropped (an
 * exercise that left the list drops out of its list), and the quiz asks again.
 *
 * The weight unit is the exception to "stored with the answers": it belongs to the account.
 */
final class Quiz
{
    /** @var list<array{slug: string, name: string, aliases: list<string>, equipment: list<string>}>|null */
    private ?array $exercises = null;

    public function __construct(
        private readonly Db $db,
        private readonly Users $users,
    ) {
    }

    /**
     * The saved answers that still fit the questions, in question order.
     *
     * @return array<string, mixed>
     */
    public function answers(int $userId): array
    {
        $stored = $this->db->value('SELECT answers FROM quiz_answers WHERE user_id = ?', [$userId]);
        return $this->withUnits($userId, $this->clean(self::decode($stored)));
    }

    /**
     * Check $input and merge it into the saved answers. A null answer clears that question.
     * Either every answer in $input is saved or none is.
     *
     * @param array<string, mixed> $input question id => answer
     * @return array<string, mixed> every saved answer, as answers() returns them
     * @throws InvalidAnswers
     */
    public function save(int $userId, array $input): array
    {
        $this->db->tx(function () use ($userId, $input): void {
            // Make sure the row exists, then lock it, so two quick saves cannot lose each other.
            $this->db->run(
                "INSERT INTO quiz_answers (user_id, version, answers) VALUES (?, ?, '{}')
                 ON DUPLICATE KEY UPDATE user_id = user_id",
                [$userId, Questions::VERSION],
            );
            $stored = $this->db->value('SELECT answers FROM quiz_answers WHERE user_id = ? FOR UPDATE', [$userId]);
            $answers = $this->clean(self::decode($stored));

            $errors = [];
            $units = null;
            foreach ($input as $id => $value) {
                $question = Questions::find((string) $id);
                if ($question === null) {
                    $errors[(string) $id] = 'There is no such question. Reload the app and try again.';
                    continue;
                }
                if ($value === null) {
                    unset($answers[$question->id]);
                    continue;
                }
                try {
                    $clean = $this->check($question, $value, strict: true);
                } catch (InvalidAnswer $e) {
                    $errors[$question->id] = $e->getMessage();
                    continue;
                }
                if ($question->id === 'units') {
                    $units = WeightUnit::from((string) $clean);
                } elseif ($clean === '') {
                    unset($answers[$question->id]);
                } else {
                    $answers[$question->id] = $clean;
                }
            }

            $overlap = $this->overlap($answers);
            if ($overlap !== null) {
                $id = array_key_exists('favourite_exercises', $input) ? 'favourite_exercises' : 'excluded_exercises';
                $errors[$id] ??= $overlap;
            }
            // Refused only on the question that clashes. An earlier answer that makes a later one
            // clash is saved, and missing() sends the person back to the later one.
            foreach (self::conflicts($answers) as $id => $message) {
                if (array_key_exists($id, $input)) {
                    $errors[$id] ??= $message;
                }
            }
            if ($errors !== []) {
                throw new InvalidAnswers($errors);
            }

            unset($answers['units']);
            $this->db->run(
                'UPDATE quiz_answers SET version = ?, answers = ? WHERE user_id = ?',
                [Questions::VERSION, json_encode($answers === [] ? new \stdClass() : $answers, JSON_THROW_ON_ERROR), $userId],
            );
            if ($units !== null) {
                $this->users->setUnits($userId, $units->system());
            }
        });

        return $this->answers($userId);
    }

    /**
     * Questions to answer before a program can be made, in question order: required ones without
     * an answer, and any whose answer clashes with an earlier one.
     *
     * @param array<string, mixed> $answers
     * @return list<string>
     */
    public static function missing(array $answers): array
    {
        $conflicts = self::conflicts($answers);
        $missing = [];
        foreach (Questions::all() as $question) {
            if (($question->required && !array_key_exists($question->id, $answers)) || isset($conflicts[$question->id])) {
                $missing[] = $question->id;
            }
        }
        return $missing;
    }

    /**
     * Answers that contradict an earlier answer: the question to change => what to do.
     *
     * - Unless sessions may move to any day, the days someone can train must be at least the days
     *   they train (or none, meaning any).
     * - With only the days picked, easy cardio sessions need a free one: a picked day without a
     *   session. Otherwise they can go on another day.
     *
     * @param array<string, mixed> $answers
     * @return array<string, string>
     */
    public static function conflicts(array $answers): array
    {
        $days = $answers['days_per_week'] ?? null;
        if (!is_int($days)) {
            return [];
        }
        $picked = TrainingDays::fromAnswer($answers['preferred_days'] ?? null);
        if ($picked->any()) {
            return [];
        }
        $count = count($picked->days);
        if ($picked->rule !== DayRule::Any && $count < $days) {
            return ['preferred_days' => "Pick at least {$days} days, since you train {$days} days a week. Or choose “"
                . DayRule::Any->label() . '”, or pick none if any day works.'];
        }
        if ($picked->rule === DayRule::Only && ($answers['cardio'] ?? null) === Cardio::Sessions->value && $count <= $days) {
            return ['cardio' => 'Easy sessions need a free day, and you train on every day you picked. Choose another option, or go back and pick another day.'];
        }
        return [];
    }

    /**
     * The exercises the pickers offer: the programmable ones, by name, with what each needs so
     * the app can leave out what someone cannot do.
     *
     * @return list<array{slug: string, name: string, aliases: list<string>, equipment: list<string>}>
     */
    public function exercises(): array
    {
        if ($this->exercises !== null) {
            return $this->exercises;
        }
        $rows = $this->db->all(
            "SELECT e.slug, e.name, e.equipment, GROUP_CONCAT(a.alias ORDER BY a.alias SEPARATOR '\\n') AS aliases
             FROM exercises e
             LEFT JOIN exercise_aliases a ON a.exercise_id = e.id
             WHERE e.programmable = 1
             GROUP BY e.id
             ORDER BY e.name",
        );
        return $this->exercises = array_map(static fn(array $row): array => [
            'slug'      => (string) $row['slug'],
            'name'      => (string) $row['name'],
            'aliases'   => $row['aliases'] === null ? [] : explode("\n", (string) $row['aliases']),
            'equipment' => array_values(array_map('strval', (array) json_decode((string) $row['equipment'], true))),
        ], $rows);
    }

    /**
     * Keep the stored answers that still pass their checks, in question order.
     *
     * @param array<string, mixed> $stored
     * @return array<string, mixed>
     */
    private function clean(array $stored): array
    {
        $answers = [];
        foreach (Questions::all() as $question) {
            if ($question->id === 'units' || !array_key_exists($question->id, $stored)) {
                continue;
            }
            try {
                $answers[$question->id] = $this->check($question, $stored[$question->id], strict: false);
            } catch (InvalidAnswer) {
                // Asked again.
            }
        }
        if ($this->overlap($answers) !== null) {
            unset($answers['favourite_exercises']);
        }
        return $answers;
    }

    /**
     * @param array<string, mixed> $answers
     * @return array<string, mixed>
     */
    private function withUnits(int $userId, array $answers): array
    {
        $user = $this->users->find($userId);
        $units = WeightUnit::fromSystem((string) ($user['units'] ?? 'imperial'))->value;

        $ordered = [];
        foreach (Questions::all() as $question) {
            if ($question->id === 'units') {
                $ordered['units'] = $units;
            } elseif (array_key_exists($question->id, $answers)) {
                $ordered[$question->id] = $answers[$question->id];
            }
        }
        return $ordered;
    }

    /**
     * The checked, tidied answer. On a save ($strict) an exercise that is not on the list is an
     * error; on a read it is dropped from the list.
     *
     * @throws InvalidAnswer
     */
    private function check(Question $question, mixed $value, bool $strict): mixed
    {
        return match ($question->type) {
            QuestionType::Single, QuestionType::Number => $this->one($question, $value),
            QuestionType::Multi, QuestionType::Equipment => $this->many($question, $value),
            QuestionType::Weekdays    => $this->weekdays($question, $value),
            QuestionType::Limitations => $this->limitations($question, $value),
            QuestionType::Exercises   => $this->exerciseList($question, $value, $strict),
            QuestionType::Text        => self::text($value, $question->maxLength ?? Questions::NOTES_LENGTH),
        };
    }

    private function one(Question $question, mixed $value): string|int
    {
        if ((!is_string($value) && !is_int($value)) || !in_array($value, $question->values(), true)) {
            throw new InvalidAnswer('Choose one of the options.');
        }
        return $value;
    }

    /**
     * A list of option values, without repeats, in the order the options are shown.
     *
     * @return list<string|int>
     */
    private function many(Question $question, mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidAnswer('Choose from the options shown.');
        }
        foreach ($value as $item) {
            if ((!is_string($item) && !is_int($item)) || !in_array($item, $question->values(), true)) {
                throw new InvalidAnswer('Choose from the options shown.');
            }
        }
        $picked = array_values(array_filter(
            $question->values(),
            static fn(string|int $option): bool => in_array($option, $value, true),
        ));
        if ($question->max !== null && count($picked) > $question->max) {
            throw new InvalidAnswer($question->max === 1 ? 'Choose one.' : "Choose up to {$question->max}.");
        }
        return $picked;
    }

    /**
     * The days picked and how strictly to keep to them. A plain list of days, as the first
     * version of the quiz saved it, means only those days.
     *
     * @return array{days: list<string|int>, rule: string}
     */
    private function weekdays(Question $question, mixed $value): array
    {
        if (is_array($value) && array_is_list($value)) {
            return ['days' => $this->many($question, $value), 'rule' => DayRule::Only->value];
        }
        if (!is_array($value) || array_diff(array_keys($value), ['days', 'rule']) !== []) {
            throw new InvalidAnswer('Choose from the options shown.');
        }
        $rule = $value['rule'] ?? DayRule::Only->value;
        if (!is_string($rule) || DayRule::tryFrom($rule) === null) {
            throw new InvalidAnswer('Choose how strictly to keep to these days.');
        }
        return ['days' => $this->many($question, $value['days'] ?? []), 'rule' => $rule];
    }

    /** @return array{areas: list<string|int>, note: string} */
    private function limitations(Question $question, mixed $value): array
    {
        if (!is_array($value) || array_diff(array_keys($value), ['areas', 'note']) !== []) {
            throw new InvalidAnswer('Choose from the options shown.');
        }
        return [
            'areas' => $this->many($question, $value['areas'] ?? []),
            'note'  => self::text($value['note'] ?? '', $question->maxLength ?? Questions::NOTE_LENGTH),
        ];
    }

    /** @return list<string> */
    private function exerciseList(Question $question, mixed $value, bool $strict): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidAnswer('Pick exercises from the list.');
        }
        $known = array_column($this->exercises(), 'slug');
        $picked = [];
        foreach ($value as $slug) {
            if (!is_string($slug) || !in_array($slug, $known, true)) {
                if ($strict) {
                    throw new InvalidAnswer('Some of these exercises are not on the list. Pick them again.');
                }
                continue;
            }
            if (!in_array($slug, $picked, true)) {
                $picked[] = $slug;
            }
        }
        if ($question->max !== null && count($picked) > $question->max) {
            if ($strict) {
                throw new InvalidAnswer("Pick up to {$question->max} exercises.");
            }
            $picked = array_slice($picked, 0, $question->max);
        }
        return $picked;
    }

    /**
     * An exercise picked as both loved and refused, described for the person, or null.
     *
     * @param array<string, mixed> $answers
     */
    private function overlap(array $answers): ?string
    {
        $loved   = $answers['favourite_exercises'] ?? [];
        $refused = $answers['excluded_exercises'] ?? [];
        if (!is_array($loved) || !is_array($refused)) {
            return null;
        }
        $both = array_values(array_intersect($loved, $refused));
        if ($both === []) {
            return null;
        }
        $names = array_column($this->exercises(), 'name', 'slug');
        $first = $names[$both[0]] ?? (string) $both[0];
        return "{$first} is on both lists: exercises you love and exercises you will not do. Take it off one of them.";
    }

    /** Free text: newlines kept, other control characters removed, trimmed, length checked. */
    private static function text(mixed $value, int $maxLength): string
    {
        if (!is_string($value)) {
            throw new InvalidAnswer('Type your answer as text.');
        }
        $text = str_replace(["\r\n", "\r"], "\n", $value);
        $text = trim((string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $text));
        if (mb_strlen($text) > $maxLength) {
            throw new InvalidAnswer('Shorten this to ' . number_format($maxLength) . ' characters or fewer.');
        }
        return $text;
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
