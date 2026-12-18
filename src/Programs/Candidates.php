<?php

declare(strict_types=1);

namespace Yoked\Programs;

use Yoked\Db\Db;
use Yoked\Quiz\Cardio;
use Yoked\Quiz\Experience;

/**
 * The exercises a program may use: programmable, possible with the person's equipment, and not
 * one they refused. Beginners also lose the expert-level ones, and nobody who wants no cardio is
 * offered any. This list goes in the prompt, so Claude can only choose real exercises the person
 * can do.
 */
final class Candidates
{
    /** Fewer strength and core exercises than this cannot make a sensible program. */
    public const int MINIMUM = 8;

    public function __construct(private readonly Db $db)
    {
    }

    /**
     * Keyed by slug, in the library's order (category, then name).
     *
     * @return array<string, Candidate>
     * @throws TooFewExercises
     */
    public function for(Brief $brief): array
    {
        $rows = $this->db->all(
            "SELECT id, slug, name, category, pattern, level, load_type, equipment, primary_muscle, secondary_muscles
             FROM exercises
             WHERE programmable = 1
             ORDER BY FIELD(category, 'strength', 'core', 'cardio'), name",
        );
        $have = array_flip($brief->equipment);
        $excluded = array_flip($brief->excluded);
        $candidates = [];
        $training = 0;
        foreach ($rows as $row) {
            $candidate = self::fromRow($row);
            if (isset($excluded[$candidate->slug])) {
                continue;
            }
            if (array_diff_key(array_flip($candidate->equipment), $have) !== []) {
                continue;
            }
            if ($candidate->level === 'expert' && $brief->experience === Experience::Beginner) {
                continue;
            }
            if ($candidate->isCardio() && $brief->cardio === Cardio::None) {
                continue;
            }
            $candidates[$candidate->slug] = $candidate;
            if (!$candidate->isCardio()) {
                $training++;
            }
        }
        if ($training < self::MINIMUM) {
            throw new TooFewExercises($training);
        }
        return $candidates;
    }

    /** One exercise by id, programmable or not, for reading a saved program. */
    public function find(int $id): ?Candidate
    {
        $row = $this->db->one(
            'SELECT id, slug, name, category, pattern, level, load_type, equipment, primary_muscle, secondary_muscles
             FROM exercises WHERE id = ?',
            [$id],
        );
        return $row === null ? null : self::fromRow($row);
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): Candidate
    {
        return new Candidate(
            (int) $row['id'],
            (string) $row['slug'],
            (string) $row['name'],
            (string) $row['category'],
            (string) $row['pattern'],
            $row['level'] === null ? null : (string) $row['level'],
            (string) $row['load_type'],
            self::list($row['equipment']),
            $row['primary_muscle'] === null ? null : (string) $row['primary_muscle'],
            self::list($row['secondary_muscles']),
        );
    }

    /** @return list<string> */
    private static function list(mixed $json): array
    {
        $value = json_decode((string) $json, true);
        return is_array($value) ? array_values(array_map('strval', $value)) : [];
    }
}
