<?php

declare(strict_types=1);

namespace Yoked\Programs;

use Yoked\Quiz\Cardio;

/**
 * Checks a draft against the rules. Each error is a sentence Claude can act on in the repair
 * round, naming the session and exercise it is about.
 */
final class Validator
{
    /**
     * @param array<string, Candidate> $candidates
     * @return list<string>
     */
    public static function check(Draft $draft, Rules $rules, array $candidates): array
    {
        $errors = [];

        $count = count($draft->sessions);
        if ($count !== $rules->sessions) {
            $errors[] = "There are {$count} training sessions; write exactly {$rules->sessions}, one for each training day.";
        }
        [$minCardio, $maxCardio] = $rules->cardioSessions();
        $cardioCount = count($draft->cardioSessions);
        if ($maxCardio === 0 && $cardioCount > 0) {
            $errors[] = $rules->cardio === Cardio::Sessions
                ? 'cardio_sessions must be empty: there is no free day for them.'
                : 'cardio_sessions must be empty: separate cardio sessions were not asked for.';
        } elseif ($cardioCount < $minCardio || $cardioCount > $maxCardio) {
            $errors[] = $minCardio === $maxCardio
                ? "Write exactly {$minCardio} cardio session in cardio_sessions; there are {$cardioCount}."
                : "Write {$minCardio} to {$maxCardio} cardio sessions in cardio_sessions; there are {$cardioCount}.";
        }

        $finishers = 0;
        foreach ($draft->sessions as $i => $session) {
            $where = sprintf('Session %d ("%s")', $i + 1, $session->name);
            self::session($session, $where, false, $rules, $candidates, $errors);
            $finishers += self::cardioSlots($session, $where, $rules, $candidates, $errors);
        }
        foreach ($draft->cardioSessions as $i => $session) {
            $where = sprintf('Cardio session %d ("%s")', $i + 1, $session->name);
            self::session($session, $where, true, $rules, $candidates, $errors);
        }
        if ($rules->cardio === Cardio::Finisher && $finishers === 0 && $draft->sessions !== []) {
            $errors[] = 'A cardio finisher was asked for: end at least one training session with one cardio exercise.';
        }

        foreach (self::volume($draft, $candidates) as $group => $sets) {
            $limits = $rules->volume[$group];
            $label = MuscleGroup::from($group)->label();
            if ($sets['direct'] > $limits['max']) {
                $errors[] = sprintf(
                    'The week has %s direct sets for %s; the most allowed is %d. Take some out.',
                    self::number($sets['direct']),
                    $label,
                    $limits['max'],
                );
            }
            if ($limits['min'] !== null && $sets['total'] < $limits['min']) {
                $errors[] = sprintf(
                    'The week has %s sets for %s, counting half for secondary work; it needs at least %s.',
                    self::number($sets['total']),
                    $label,
                    self::number($limits['min']),
                );
            }
        }

        $rationale = trim($draft->rationale);
        $words = str_word_count($rationale);
        if ($rationale === '') {
            $errors[] = 'The rationale is empty.';
        } elseif ($words > Rules::RATIONALE_WORDS || mb_strlen($rationale) > Rules::RATIONALE_LENGTH) {
            $errors[] = "The rationale is {$words} words; keep it under 120.";
        }

        return $errors;
    }

    /**
     * Weekly sets per counted group, from the training sessions' strength and core exercises:
     * `direct` counts sets of exercises whose main muscle is in the group, `total` adds half the
     * sets of those that work it as a secondary muscle.
     *
     * @param array<string, Candidate> $candidates
     * @return array<string, array{direct: float, total: float}>
     */
    public static function volume(Draft $draft, array $candidates): array
    {
        $volume = [];
        foreach (MuscleGroup::cases() as $group) {
            $volume[$group->value] = ['direct' => 0.0, 'total' => 0.0];
        }
        foreach ($draft->sessions as $session) {
            foreach ($session->slots as $slot) {
                $candidate = $candidates[$slot->exercise] ?? null;
                if ($candidate === null || $candidate->isCardio()) {
                    continue;
                }
                $primary = $candidate->primaryGroup();
                if ($primary !== null) {
                    $volume[$primary->value]['direct'] += $slot->sets;
                    $volume[$primary->value]['total'] += $slot->sets;
                }
                foreach ($candidate->secondaryGroups() as $group) {
                    $volume[$group->value]['total'] += $slot->sets / 2;
                }
            }
        }
        return $volume;
    }

    /**
     * Big before small: an isolation exercise never comes before a compound lift that works the
     * same group, as its main or a secondary muscle. A tired small muscle would let the big lift
     * down: curls before rows, lateral raises before a press, leg extensions before squats.
     *
     * @param array<string, Candidate> $candidates
     * @param list<string> $errors
     */
    private static function order(DraftSession $session, string $where, array $candidates, array &$errors): void
    {
        /** @var array<string, string> $isolated group => the first isolation exercise for it so far */
        $isolated = [];
        foreach ($session->slots as $slot) {
            $candidate = $candidates[$slot->exercise] ?? null;
            if ($candidate === null) {
                continue;
            }
            if ($candidate->isCompound()) {
                $groups = $candidate->secondaryGroups();
                $primary = $candidate->primaryGroup();
                if ($primary !== null) {
                    array_unshift($groups, $primary);
                }
                foreach ($groups as $group) {
                    if (isset($isolated[$group->value])) {
                        $errors[] = sprintf(
                            '%s: %s comes before %s, which also works the %s. Put the bigger exercise first.',
                            $where,
                            $isolated[$group->value],
                            $candidate->name,
                            $group->label(),
                        );
                        break;
                    }
                }
            } elseif ($candidate->isIsolation()) {
                $group = $candidate->primaryGroup();
                if ($group !== null) {
                    $isolated[$group->value] ??= $candidate->name;
                }
            }
        }
    }

    /**
     * @param array<string, Candidate> $candidates
     * @param list<string> $errors
     */
    private static function session(
        DraftSession $session,
        string $where,
        bool $cardioSession,
        Rules $rules,
        array $candidates,
        array &$errors,
    ): void {
        $name = trim($session->name);
        if ($name === '' || mb_strlen($name) > Rules::NAME_LENGTH) {
            $errors[] = "{$where}: the name must be 1 to " . Rules::NAME_LENGTH . ' characters.';
        }
        $focus = trim($session->focus);
        if ($focus === '' || mb_strlen($focus) > Rules::FOCUS_LENGTH) {
            $errors[] = "{$where}: the focus must be 1 to " . Rules::FOCUS_LENGTH . ' characters.';
        }

        $count = count($session->slots);
        [$min, $max] = $cardioSession ? [1, Rules::MAX_CARDIO_EXERCISES] : [Rules::MIN_EXERCISES, Rules::MAX_EXERCISES];
        if ($count < $min || $count > $max) {
            $errors[] = "{$where} has {$count} exercises; it needs {$min} to {$max}.";
        }

        $seen = [];
        $estimate = [];
        foreach ($session->slots as $j => $slot) {
            $at = sprintf('%s, exercise %d (%s)', $where, $j + 1, $slot->exercise);
            $candidate = $candidates[$slot->exercise] ?? null;
            if ($candidate === null) {
                $errors[] = "{$at}: not in the candidate list. Use only slugs from the list.";
                continue;
            }
            if (isset($seen[$slot->exercise])) {
                $errors[] = "{$at}: already in this session. Use each exercise once per session.";
            }
            $seen[$slot->exercise] = true;
            if ($cardioSession && !$candidate->isCardio()) {
                $errors[] = "{$at}: cardio sessions hold only cardio exercises.";
            }
            self::slot($slot, $candidate, $at, $errors);
            $estimate[] = [
                'sets'     => $slot->sets,
                'unit'     => $candidate->unit(),
                'max'      => $slot->targetMax,
                'rest'     => $slot->rest,
                'superset' => $slot->superset,
            ];
        }

        self::supersets($session, $where, $errors);
        self::order($session, $where, $candidates, $errors);

        $seconds = Estimate::seconds($estimate, warmUp: !$cardioSession);
        if ($seconds > $rules->secondsLimit()) {
            $errors[] = sprintf(
                '%s is estimated at %d minutes; the limit is %d. Use fewer exercises or sets, or shorter rest.',
                $where,
                (int) ceil($seconds / 60),
                intdiv($rules->secondsLimit(), 60),
            );
        }
    }

    /** @param list<string> $errors */
    private static function slot(DraftSlot $slot, Candidate $candidate, string $at, array &$errors): void
    {
        if ($slot->sets < Rules::MIN_SETS || $slot->sets > Rules::MAX_SETS) {
            $errors[] = "{$at}: {$slot->sets} sets; use " . Rules::MIN_SETS . ' to ' . Rules::MAX_SETS . '.';
        }

        $unit = $candidate->unit();
        [$low, $high] = $unit->range($candidate->isCardio());
        if ($slot->targetMin < $low || $slot->targetMax > $high) {
            $errors[] = "{$at}: the target is counted in {$unit->value}; keep it within {$low} to {$high}.";
        }
        if ($slot->targetMin > $slot->targetMax) {
            $errors[] = "{$at}: target_min is above target_max.";
        }

        if ($slot->rest < Rules::MIN_REST || $slot->rest > Rules::MAX_REST) {
            $errors[] = "{$at}: rest_seconds is {$slot->rest}; use " . Rules::MIN_REST . ' to ' . Rules::MAX_REST . '.';
        }

        if ($candidate->isCardio()) {
            if ($slot->rir !== null) {
                $errors[] = "{$at}: rir must be null for cardio.";
            }
        } elseif ($slot->rir === null) {
            if ($unit === Unit::Reps) {
                $errors[] = "{$at}: give rir, 0 to " . Rules::MAX_RIR . '.';
            }
        } elseif ($slot->rir < 0 || $slot->rir > Rules::MAX_RIR) {
            $errors[] = "{$at}: rir is {$slot->rir}; use 0 to " . Rules::MAX_RIR . '.';
        }

        if ($slot->superset !== null && !in_array($slot->superset, Rules::SUPERSET_LABELS, true)) {
            $errors[] = "{$at}: superset must be one of " . implode(', ', Rules::SUPERSET_LABELS) . ', or null.';
        }
        if ($slot->note !== null && mb_strlen($slot->note) > Rules::NOTE_LENGTH) {
            $errors[] = "{$at}: the note is longer than " . Rules::NOTE_LENGTH . ' characters.';
        }
        if ($slot->reason === '' || mb_strlen($slot->reason) > Rules::NOTE_LENGTH) {
            $errors[] = "{$at}: the reason must be 1 to " . Rules::NOTE_LENGTH . ' characters.';
        }
    }

    /**
     * Each label marks 2 or 3 exercises in a row.
     *
     * @param list<string> $errors
     */
    private static function supersets(DraftSession $session, string $where, array &$errors): void
    {
        $positions = [];
        foreach ($session->slots as $j => $slot) {
            if ($slot->superset !== null && in_array($slot->superset, Rules::SUPERSET_LABELS, true)) {
                $positions[$slot->superset][] = $j;
            }
        }
        foreach ($positions as $label => $at) {
            $n = count($at);
            if ($n < 2 || $n > Rules::MAX_SUPERSET) {
                $errors[] = "{$where}: superset {$label} has {$n} exercise" . ($n === 1 ? '' : 's') . '; a superset is 2 or 3.';
            } elseif ($at[$n - 1] - $at[0] !== $n - 1) {
                $errors[] = "{$where}: the exercises in superset {$label} must be next to each other.";
            }
        }
    }

    /**
     * Cardio in a training session, by what was asked for. Returns how many sessions end with a
     * finisher (0 or 1).
     *
     * @param array<string, Candidate> $candidates
     * @param list<string> $errors
     */
    private static function cardioSlots(DraftSession $session, string $where, Rules $rules, array $candidates, array &$errors): int
    {
        $cardio = [];
        foreach ($session->slots as $j => $slot) {
            if (($candidates[$slot->exercise] ?? null)?->isCardio() === true) {
                $cardio[] = $j;
            }
        }
        if ($cardio === []) {
            return 0;
        }
        if ($rules->cardio !== Cardio::Finisher) {
            $errors[] = $rules->cardio === Cardio::None
                ? "{$where}: no cardio was asked for; take out the cardio exercise."
                : "{$where}: cardio goes in cardio_sessions, not in training sessions.";
            return 0;
        }
        if (count($cardio) > 1 || $cardio[0] !== count($session->slots) - 1) {
            $errors[] = "{$where}: a finisher is one cardio exercise, at the end of the session.";
            return 0;
        }
        return 1;
    }

    private static function number(float $n): string
    {
        return floor($n) === $n ? (string) (int) $n : number_format($n, 1);
    }
}
