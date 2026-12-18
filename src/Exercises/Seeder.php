<?php

declare(strict_types=1);

namespace Yoked\Exercises;

use PDOException;
use Yoked\Db\Db;

/**
 * Makes the exercises and exercise_aliases tables match the seed file. Run on every deploy,
 * after migrations, so it must be safe to run again: a second run changes nothing.
 *
 * An exercise keeps its id for as long as its slug stays in the file, because programs and logs
 * refer to that id. Removing a slug deletes the row; once programs refer to exercises, the
 * database refuses to delete one in use and the whole seed rolls back. Keep such an exercise in
 * the file with "programmable": false instead.
 */
final class Seeder
{
    private const string COLUMNS = 'name, category, pattern, level, load_type, equipment, primary_muscle,
        secondary_muscles, programmable, cues, instructions, source_dataset, source_id';

    public function __construct(private readonly Db $db)
    {
    }

    /** @param list<ExerciseRecord> $records as SeedFile returns them */
    public function seed(array $records): SeedReport
    {
        return $this->db->tx(function () use ($records): SeedReport {
            /** @var array<string, int> $existing slug => id */
            $existing = [];
            foreach ($this->db->all('SELECT id, slug FROM exercises') as $row) {
                $existing[(string) $row['slug']] = (int) $row['id'];
            }

            // Removals first, so a name freed by a removed exercise can be taken by another.
            $wanted = array_flip(array_map(static fn(ExerciseRecord $r): string => $r->slug, $records));
            $removed = 0;
            $inUse = [];
            foreach ($existing as $slug => $id) {
                if (!isset($wanted[$slug])) {
                    try {
                        $this->db->run('DELETE FROM exercises WHERE id = ?', [$id]);
                    } catch (PDOException $e) {
                        // 1451: a program still uses it.
                        if ((int) ($e->errorInfo[1] ?? 0) !== 1451) {
                            throw $e;
                        }
                        $inUse[] = "{$slug} is used by a saved program, so it cannot be removed. Keep it in the file "
                            . '(programmable false takes it out of new programs).';
                        continue;
                    }
                    $removed++;
                }
            }
            if ($inUse !== []) {
                throw new InvalidSeed($inUse);
            }

            $added = 0;
            $updated = 0;
            $ids = [];
            $set = implode(', ', array_map(
                static fn(string $c): string => trim($c) . ' = ?',
                explode(',', self::COLUMNS),
            ));
            foreach ($records as $r) {
                $values = self::values($r);
                if (isset($existing[$r->slug])) {
                    $id = $existing[$r->slug];
                    // MySQL counts a row as affected only when a value changed.
                    if ($this->db->run("UPDATE exercises SET {$set} WHERE id = ?", [...$values, $id]) > 0) {
                        $updated++;
                    }
                } else {
                    $id = $this->db->insert(
                        'INSERT INTO exercises (slug, ' . self::COLUMNS . ') VALUES (?' . str_repeat(', ?', count($values)) . ')',
                        [$r->slug, ...$values],
                    );
                    $added++;
                }
                $ids[$r->slug] = $id;
            }

            // Aliases have no ids anyone keeps, so they are simply replaced.
            $this->db->run('DELETE FROM exercise_aliases');
            $aliases = 0;
            foreach ($records as $r) {
                foreach ($r->aliases as $alias) {
                    $this->db->run('INSERT INTO exercise_aliases (exercise_id, alias) VALUES (?, ?)', [$ids[$r->slug], $alias]);
                    $aliases++;
                }
            }

            return new SeedReport(count($records), $added, $updated, $removed, $aliases);
        });
    }

    /** @return list<string|int|null> in the order of COLUMNS */
    private static function values(ExerciseRecord $r): array
    {
        return [
            $r->name,
            $r->category->value,
            $r->pattern->value,
            $r->level?->value,
            $r->loadType->value,
            self::json(array_map(static fn(Equipment $e): string => $e->value, $r->equipment)),
            $r->primaryMuscle?->value,
            self::json(array_map(static fn(Muscle $m): string => $m->value, $r->secondaryMuscles)),
            $r->programmable ? 1 : 0,
            self::json($r->cues),
            self::json($r->instructions),
            $r->sourceDataset,
            $r->sourceId,
        ];
    }

    /** @param list<string> $list */
    private static function json(array $list): string
    {
        return json_encode($list, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
