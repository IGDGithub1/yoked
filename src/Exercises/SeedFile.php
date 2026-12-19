<?php

declare(strict_types=1);

namespace Yoked\Exercises;

use BackedEnum;
use JsonException;

/**
 * Reads database/seed/exercises.json and checks every rule before anything is written.
 *
 * The file is the library's source of truth (see database/seed/README.md). It is edited by hand
 * or by scripts, so it is checked as strictly as anything Claude writes: an unknown field, value
 * or duplicate name stops the seed with a list of what to fix.
 */
final class SeedFile
{
    public const int MAX_SLUG = 80;
    public const int MAX_NAME = 120;
    public const int MAX_TEXT = 1000;
    /** A form cue is read at a glance between sets. */
    public const int MAX_CUE = 80;
    /** A step of the instructions for an exercise programs use: one or two short sentences. */
    public const int MAX_STEP = 250;

    private const array FIELDS = [
        'slug', 'name', 'category', 'pattern', 'level', 'load_type', 'equipment',
        'primary_muscles', 'secondary_muscles', 'aliases', 'programmable', 'cues', 'instructions', 'source',
    ];

    /** Programs are built from these; mobility and activities are never prescribed. */
    private const array PROGRAMMABLE_CATEGORIES = [Category::Strength, Category::Core, Category::Cardio];

    /** @return list<ExerciseRecord> */
    public static function load(string $path): array
    {
        $json = is_file($path) ? file_get_contents($path) : false;
        if ($json === false) {
            throw new InvalidSeed(["Cannot read {$path}."]);
        }
        return self::parse($json);
    }

    /** @return list<ExerciseRecord> */
    public static function parse(string $json): array
    {
        try {
            $rows = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidSeed(['The file is not valid JSON: ' . $e->getMessage()]);
        }
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new InvalidSeed(['The file must hold a list of exercises.']);
        }

        $problems = [];
        $records = [];
        foreach ($rows as $i => $row) {
            $label = is_array($row) && is_string($row['slug'] ?? null) && $row['slug'] !== ''
                ? $row['slug']
                : 'row ' . ($i + 1);
            $found = [];
            $record = is_array($row) ? self::record($row, $found) : null;
            if ($record === null && $found === []) {
                $found[] = 'is not an object';
            }
            foreach ($found as $problem) {
                $problems[] = "{$label}: {$problem}";
            }
            if ($record !== null && $found === []) {
                $records[] = $record;
            }
        }

        if ($problems === []) {
            $problems = self::crossCheck($records);
        }
        if ($problems !== []) {
            throw new InvalidSeed($problems);
        }
        return $records;
    }

    /**
     * Names, slugs and aliases must each point at exactly one exercise. Compared without case,
     * as the database's collation compares them.
     *
     * @param list<ExerciseRecord> $records
     * @return list<string>
     */
    private static function crossCheck(array $records): array
    {
        $problems = [];
        $slugs = [];
        $names = [];
        foreach ($records as $r) {
            if (isset($slugs[$r->slug])) {
                $problems[] = "{$r->slug}: the slug is used twice";
            }
            $slugs[$r->slug] = true;
            $key = self::fold($r->name);
            if (isset($names[$key])) {
                $problems[] = "{$r->slug}: the name \"{$r->name}\" is also the name of {$names[$key]}";
            }
            $names[$key] = $r->slug;
        }

        $aliases = [];
        foreach ($records as $r) {
            foreach ($r->aliases as $alias) {
                $key = self::fold($alias);
                if (isset($names[$key])) {
                    $problems[] = "{$r->slug}: the alias \"{$alias}\" is the name of {$names[$key]}";
                } elseif (isset($aliases[$key])) {
                    $problems[] = "{$r->slug}: the alias \"{$alias}\" is also an alias of {$aliases[$key]}";
                }
                $aliases[$key] = $r->slug;
            }
        }
        return $problems;
    }

    /**
     * @param array<mixed> $row
     * @param list<string> $problems
     */
    private static function record(array $row, array &$problems): ?ExerciseRecord
    {
        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $row)) {
                $problems[] = "missing field {$field}";
            }
        }
        foreach (array_keys($row) as $field) {
            if (!in_array($field, self::FIELDS, true)) {
                $problems[] = "unknown field {$field}";
            }
        }
        if ($problems !== []) {
            return null;
        }

        $slug = self::text($row['slug'], 'slug', self::MAX_SLUG, $problems);
        if ($slug !== '' && preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug) !== 1) {
            $problems[] = 'slug must be lowercase letters and digits joined by single hyphens';
        }
        $name = self::text($row['name'], 'name', self::MAX_NAME, $problems);
        $category = self::one(Category::class, $row['category'], 'category', $problems);
        $pattern = self::one(Pattern::class, $row['pattern'], 'pattern', $problems);
        $level = $row['level'] === null ? null : self::one(Level::class, $row['level'], 'level', $problems);
        $loadType = self::one(LoadType::class, $row['load_type'], 'load_type', $problems);
        $equipment = self::many(Equipment::class, $row['equipment'], 'equipment', $problems);
        self::loadNeedsEquipment($loadType, $equipment, $problems);

        $primary = self::many(Muscle::class, $row['primary_muscles'], 'primary_muscles', $problems);
        if (count($primary) > 1) {
            $problems[] = 'primary_muscles holds at most one muscle';
        }
        $primaryMuscle = $primary[0] ?? null;
        $secondary = self::many(Muscle::class, $row['secondary_muscles'], 'secondary_muscles', $problems);
        if ($primaryMuscle !== null && in_array($primaryMuscle, $secondary, true)) {
            $problems[] = "secondary_muscles repeats the primary muscle {$primaryMuscle->value}";
        }

        $aliases = self::texts($row['aliases'], 'aliases', self::MAX_NAME, $problems);
        foreach ($aliases as $alias) {
            if (self::fold($alias) === self::fold($name)) {
                $problems[] = "the alias \"{$alias}\" is the exercise's own name";
            }
        }

        $programmable = $row['programmable'];
        if (!is_bool($programmable)) {
            $problems[] = 'programmable must be true or false';
            $programmable = false;
        }
        if ($programmable && $category !== null && !in_array($category, self::PROGRAMMABLE_CATEGORIES, true)) {
            $problems[] = "a {$category->value} exercise cannot be programmable";
        }

        $cues = self::cues($row['cues'], $programmable, $problems);
        $instructions = self::instructions($row['instructions'], $programmable, $problems);
        [$dataset, $sourceId] = self::source($row['source'], $problems);

        if ($problems !== [] || $category === null || $pattern === null || $loadType === null) {
            return null;
        }
        return new ExerciseRecord(
            slug: $slug,
            name: $name,
            category: $category,
            pattern: $pattern,
            level: $level,
            loadType: $loadType,
            equipment: $equipment,
            primaryMuscle: $primaryMuscle,
            secondaryMuscles: $secondary,
            aliases: $aliases,
            programmable: $programmable,
            cues: $cues,
            instructions: $instructions,
            sourceDataset: $dataset,
            sourceId: $sourceId,
        );
    }

    /**
     * A band exercise needs a band, and an assisted one something that helps: the log screen asks
     * which band, or how much help, from the equipment.
     *
     * @param list<Equipment> $equipment
     * @param list<string> $problems
     */
    private static function loadNeedsEquipment(?LoadType $loadType, array $equipment, array &$problems): void
    {
        if ($loadType === LoadType::Band && !in_array(Equipment::ResistanceBand, $equipment, true)) {
            $problems[] = 'a band exercise needs resistance_band in its equipment';
        }
        if ($loadType === LoadType::Assisted
            && !in_array(Equipment::AssistedMachine, $equipment, true)
            && !in_array(Equipment::ResistanceBand, $equipment, true)) {
            $problems[] = 'an assisted exercise needs assisted_machine or resistance_band in its equipment';
        }
    }

    /**
     * `source` is null for exercises written for this app, or the row the exercise came from.
     * Only its dataset and id are stored; the rest is provenance for the README.
     *
     * @param list<string> $problems
     * @return array{?string, ?string}
     */
    private static function source(mixed $source, array &$problems): array
    {
        if ($source === null) {
            return [null, null];
        }
        if (!is_array($source)) {
            $problems[] = 'source must be null or an object';
            return [null, null];
        }
        if (array_key_exists('instructions', $source)) {
            $problems[] = 'source.instructions has moved to instructions';
        }
        $dataset = self::text($source['dataset'] ?? null, 'source.dataset', 40, $problems);
        $id = self::text($source['id'] ?? null, 'source.id', 120, $problems);
        return [$dataset, $id];
    }

    /** @param list<string> $problems */
    private static function text(mixed $value, string $field, int $max, array &$problems): string
    {
        if (!is_string($value) || trim($value) === '') {
            $problems[] = "{$field} must be text";
            return '';
        }
        if ($value !== trim($value) || str_contains($value, '  ')) {
            $problems[] = "{$field} \"{$value}\" has extra spaces";
        }
        if (mb_strlen($value) > $max) {
            $problems[] = "{$field} is longer than {$max} characters";
        }
        return $value;
    }

    /**
     * Form cues for the exercise screen: up to three, each one short sentence ending in a full
     * stop, none twice. An exercise programs can use has two or three.
     *
     * @param list<string> $problems
     * @return list<string>
     */
    private static function cues(mixed $value, bool $programmable, array &$problems): array
    {
        $cues = self::texts($value, 'cues', self::MAX_CUE, $problems);
        $count = count($cues);
        if ($programmable && ($count < 2 || $count > 3)) {
            $problems[] = "a programmable exercise has 2 or 3 cues; there are {$count}";
        } elseif ($count > 3) {
            $problems[] = "cues holds at most 3; there are {$count}";
        }
        $seen = [];
        foreach ($cues as $cue) {
            if ($cue !== '' && (!str_ends_with($cue, '.') || str_contains($cue, "\n"))) {
                $problems[] = "the cue \"{$cue}\" must be one line ending in a full stop";
            }
            if (isset($seen[self::fold($cue)])) {
                $problems[] = "the cue \"{$cue}\" is there twice";
            }
            $seen[self::fold($cue)] = true;
        }
        return $cues;
    }

    /**
     * The exercise screen's step-by-step instructions. An exercise programs can use has three to
     * six steps written for this app, each one or two short sentences ending in a full stop, none
     * twice. The rest keep their source dataset's steps, which can be longer, or have none.
     *
     * @param list<string> $problems
     * @return list<string>
     */
    private static function instructions(mixed $value, bool $programmable, array &$problems): array
    {
        $steps = self::texts($value, 'instructions', self::MAX_TEXT, $problems);
        if (!$programmable) {
            return $steps;
        }
        $count = count($steps);
        if ($count < 3 || $count > 6) {
            $problems[] = "a programmable exercise has 3 to 6 steps; there are {$count}";
        }
        $seen = [];
        foreach ($steps as $n => $step) {
            $number = $n + 1;
            if (mb_strlen($step) > self::MAX_STEP) {
                $problems[] = "step {$number} is longer than " . self::MAX_STEP . ' characters';
            }
            if ($step !== '' && (!str_ends_with($step, '.') || str_contains($step, "\n"))) {
                $problems[] = "step {$number} must be one line ending in a full stop";
            }
            if (isset($seen[self::fold($step)])) {
                $problems[] = "step {$number} repeats an earlier step";
            }
            $seen[self::fold($step)] = true;
        }
        return $steps;
    }

    /**
     * @param list<string> $problems
     * @return list<string>
     */
    private static function texts(mixed $value, string $field, int $max, array &$problems): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            $problems[] = "{$field} must be a list";
            return [];
        }
        $out = [];
        foreach ($value as $item) {
            $out[] = self::text($item, $field, $max, $problems);
        }
        return $out;
    }

    /**
     * @template T of BackedEnum
     * @param class-string<T> $enum
     * @param list<string> $problems
     * @return T|null
     */
    private static function one(string $enum, mixed $value, string $field, array &$problems): ?BackedEnum
    {
        $case = is_string($value) ? $enum::tryFrom($value) : null;
        if ($case === null) {
            $problems[] = sprintf('%s "%s" is not one of the known values', $field, is_scalar($value) ? $value : gettype($value));
        }
        return $case;
    }

    /**
     * @template T of BackedEnum
     * @param class-string<T> $enum
     * @param list<string> $problems
     * @return list<T>
     */
    private static function many(string $enum, mixed $value, string $field, array &$problems): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            $problems[] = "{$field} must be a list";
            return [];
        }
        $out = [];
        foreach ($value as $item) {
            $case = self::one($enum, $item, $field, $problems);
            if ($case === null) {
                continue;
            }
            if (in_array($case, $out, true)) {
                $problems[] = "{$field} lists {$case->value} twice";
                continue;
            }
            $out[] = $case;
        }
        return $out;
    }

    private static function fold(string $text): string
    {
        return mb_strtolower($text);
    }
}
