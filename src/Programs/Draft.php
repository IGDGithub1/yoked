<?php

declare(strict_types=1);

namespace Yoked\Programs;

/**
 * A program as Claude wrote it: a rationale, the sessions of one week (one for each training
 * day, lifting or cardio), any optional easy cardio sessions, and any optional bonus session for
 * the hardest week. Nothing here is trusted until the Validator has passed it.
 */
final readonly class Draft
{
    /**
     * @param list<DraftSession> $sessions
     * @param list<DraftSession> $cardioSessions optional easy cardio, all of kind cardio
     */
    public function __construct(
        public string $rationale,
        public array $sessions,
        public array $cardioSessions,
        public ?DraftSession $bonus = null,
    ) {
    }

    /** @return list<DraftSession> */
    public function lifting(): array
    {
        return array_values(array_filter($this->sessions, static fn(DraftSession $s): bool => !$s->isCardio()));
    }

    /** @return list<DraftSession> the cardio days among the training days */
    public function cardioDays(): array
    {
        return array_values(array_filter($this->sessions, static fn(DraftSession $s): bool => $s->isCardio()));
    }

    /**
     * Read Claude's JSON. Structured output keeps it to the schema, but nothing here assumes so.
     *
     * @throws InvalidDraft
     */
    public static function parse(string $json): self
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            throw new InvalidDraft(['The reply was not a JSON object.']);
        }
        $errors = [];
        $rationale = $data['rationale'] ?? null;
        if (!is_string($rationale)) {
            $errors[] = 'rationale is missing.';
        }
        $sessions = self::sessions($data['sessions'] ?? null, 'sessions', true, $errors);
        $cardio = self::sessions($data['cardio_sessions'] ?? [], 'cardio_sessions', false, $errors);
        $bonus = $data['bonus_session'] ?? null;
        $bonus = $bonus === null ? [] : self::sessions([$bonus], 'bonus_session', true, $errors);
        if ($errors !== []) {
            throw new InvalidDraft($errors);
        }
        return new self((string) $rationale, $sessions, $cardio, $bonus[0] ?? null);
    }

    /** @return array<string, mixed> in the shape of the output schema */
    public function toArray(): array
    {
        return [
            'rationale'       => $this->rationale,
            'sessions'        => array_map(static fn(DraftSession $s): array => $s->toArray(), $this->sessions),
            'cardio_sessions' => array_map(static fn(DraftSession $s): array => $s->toArray(withKind: false), $this->cardioSessions),
            'bonus_session'   => $this->bonus?->toArray(),
        ];
    }

    /**
     * Sessions in a list. With $withKind each says whether it is lifting or cardio; without, all
     * are cardio.
     *
     * @param list<string> $errors
     * @return list<DraftSession>
     */
    private static function sessions(mixed $value, string $key, bool $withKind, array &$errors): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            $errors[] = "{$key} must be a list.";
            return [];
        }
        $sessions = [];
        foreach ($value as $i => $session) {
            $where = $key === 'bonus_session' ? $key : "{$key}[{$i}]";
            if (!is_array($session) || !is_string($session['name'] ?? null) || !is_string($session['focus'] ?? null)
                || !is_array($session['exercises'] ?? null) || !array_is_list($session['exercises'])) {
                $errors[] = "{$where} needs name, focus and a list of exercises.";
                continue;
            }
            $slots = [];
            foreach ($session['exercises'] as $j => $slot) {
                $parsed = is_array($slot) ? self::slot($slot) : null;
                if ($parsed === null) {
                    $errors[] = "{$where}.exercises[{$j}] is missing a field or has one of the wrong type.";
                    continue;
                }
                $slots[] = $parsed;
            }
            $kind = DraftSession::CARDIO;
            if ($withKind) {
                $kind = $session['kind'] ?? null;
                if (!in_array($kind, [DraftSession::LIFTING, DraftSession::CARDIO], true)) {
                    $errors[] = "{$where}: kind must be \"lifting\" or \"cardio\".";
                    continue;
                }
            }
            $sessions[] = new DraftSession($session['name'], $session['focus'], $slots, $kind);
        }
        return $sessions;
    }

    /** @param array<mixed> $slot */
    private static function slot(array $slot): ?DraftSlot
    {
        $ints = ['sets', 'target_min', 'target_max', 'rest_seconds'];
        foreach ($ints as $key) {
            if (!is_int($slot[$key] ?? null)) {
                return null;
            }
        }
        if (!is_string($slot['exercise'] ?? null) || !is_string($slot['reason'] ?? null)) {
            return null;
        }
        $rir = $slot['rir'] ?? null;
        $superset = $slot['superset'] ?? null;
        $note = $slot['note'] ?? null;
        if (($rir !== null && !is_int($rir)) || ($superset !== null && !is_string($superset))
            || ($note !== null && !is_string($note))) {
            return null;
        }
        /** @var array{sets: int, target_min: int, target_max: int, rest_seconds: int, exercise: string, reason: string} $slot */
        return new DraftSlot(
            $slot['exercise'],
            $slot['sets'],
            $slot['target_min'],
            $slot['target_max'],
            $rir,
            $slot['rest_seconds'],
            $superset,
            $note === null || trim($note) === '' ? null : trim($note),
            trim($slot['reason']),
        );
    }
}
