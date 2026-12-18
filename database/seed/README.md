# Exercise library seed (`exercises.json`)

The final exercise library of the classic (pre-alpha) Yoked app: 1002 exercises, sorted by
`slug`. One object per exercise.

## Provenance

Rebuilt offline from git `origin/main` (branch `classic`, commit 3e1da61) into a scratch MySQL
database, replaying the pipeline in the order the git history shows:

1. `bin/migrate.php`: migrations 001–022. `005_seed.sql` holds the 90 hand-written exercises and
   53 aliases. All migrations applied unchanged on MySQL 8.0.
2. `bin/import-exercises.php --commit`: imports `exercises_categorized.json` (1038 rows). 918
   created, 6 merged onto existing rows as aliases, 114 skipped (strongman, Olympic lifts, sprint
   drills, compendium aggregates, duplicate slugs, slugs we already had).
3. `bin/backfill-muscles.php --commit`: muscles and level, from the matched source row.
4. `bin/fix-duplicates.php --commit`: folds 6 plural duplicates into the original slug (the loser's
   name and slug become aliases). Also fixes two muscles.
5. `bin/backfill-muscles.php --commit` again. Commit bad0d5f re-ran it to fill `level`. This run
   gives the 504 / 245 / 44 level counts that the old code and commit message quote.
6. `fix-duplicates.php --commit` again. Step 5 overwrote one of the corrections from step 4
   (`cable-hip-adduction` went back to `quadriceps`), so this restores it to `adductors`. This is the
   only place the seed differs from a literal replay.

## Fields

| field | type | meaning |
|---|---|---|
| `slug` | string | Canonical id. Unique. |
| `name` | string | Display name. Unique. |
| `category` | enum | `strength` 601, `mobility` 140, `activity` 118, `core` 90, `cardio` 53. Activities could be logged but were never prescribed, except on an outdoors day. Mobility was only for warm-ups. |
| `pattern` | enum | Movement pattern. Used as the buddy skeleton slot and as the compound/accessory split. `isolation` 240, `cardio` 163, `other` 129, `horizontal_push` 81, `flexion` 72, `squat` 58, `horizontal_pull` 56, `hinge` 53, `vertical_push` 45, `plyometric` 30, `vertical_pull` 27, `lunge` 21, `anti_extension` 7, `anti_lateral_flexion` 7, `anti_rotation` 7, `carry` 4, `extension` 2. |
| `mechanic` | enum or null | `compound` 414, `isolation` 293, null 295. **The table has no such column.** This value is copied straight from the source row's `mechanic` and the old app never read it. It contradicts `pattern` in about 75 rows (for example 28 `isolation` patterns marked compound, and `plank` marked isolation). For pattern logic, use `pattern`. |
| `level` | enum or null | Skill floor: `beginner` 504, `intermediate` 245, `expert` 44, null 209. Null means unknown or not applicable (activities, most cardio, and the 57 originals with no source match). Null is never treated as "easy". |
| `load_type` | enum | What the log screen asks for: `weight` 551, `time` 311, `bodyweight` 130, `distance` 9, `assisted` 1 (load taken off, as on an assisted machine). |
| `equipment` | string[] | **Everything listed is required (AND).** `[]` means no equipment, which is 364 rows. Tokens: `barbell` 156, `dumbbell` 136, `cable_tower` 87, `kettlebell` 37, `selectorized` 31, `resistance_band` 25, `smith_machine` 19, `medicine_ball` 18, `foam_roller` 15, `pull_up_bar` 13, `exercise_ball` 12, `plate_loaded` 12, `plate` 10, `plyo_box` 9, `bench` 8, `trx` 7, `rack` 6, `upright_bike` 5, `rower` 5, `elliptical` 5, `treadmill` 5, `dip_station` 4, `back_ext_bench` 3, `leg_press` 3, `ab_wheel` 2, `battle_ropes` 2, `hurdle` 2, `hack_squat` 2, `jump_rope` 2, `assisted_machine` 1, `balance_board` 1, `dowel` 1, `incline_bench` 1, `cone` 1, `furniture_sliders` 1, `recumbent_bike` 1, `gymnastic_rings` 1, `climbing_rope` 1, `head_harness` 1, `stair_machine` 1, `box` 1, `pool` 1, `trap_bar` 1. |
| `primary_muscles` | string[] (0 or 1) | Stored as one nullable ENUM. Empty for 169 rows: 118 activities, 35 cardio, 16 mobility. |
| `secondary_muscles` | string[] | Up to ten. The old app's scripts wrote this field but no app code read it. |
| `aliases` | string[] | Other names that resolve to this exercise, sorted. 67 in total. |
| `source` | object or null | The `exercises_categorized.json` row this exercise came from or was matched to. Null for 57 of the 90 originals. |

**Muscle vocabulary** (both muscle fields): `quadriceps`, `hamstrings`, `glutes`, `calves`,
`adductors`, `abductors`, `chest`, `lats`, `middle_back`, `lower_back`, `traps`, `shoulders`,
`biceps`, `triceps`, `forearms`, `abdominals`, `neck`.

**`source`** has these fields:
- `dataset`: `free-exercise-db` (793 rows) or `2024-adult-compendium` (152 rows).
- `id`: the source row id.
- `match`: how the row was matched. `by_name` 933, `by_alias` 11, `by_key` 1 (normalised name). This is the same match the muscle backfill used.
- `instructions`: steps from the source. Empty for compendium rows.
- `images`: image URLs from the source. Empty for compendium rows.
- `met`: compendium MET value, or null. The old app never used it.

**How the old app filtered by equipment** (from `PlanSchema::availableAt`):
- `[]` is available everywhere.
- `full_gym` allows everything.
- `bodyweight` and `outdoors` allow only `[]`.
- `home_gym` requires the user's kit to cover every token. Home kit expands as follows:
  - `dumbbell` covers `dumbbell`, `incline_bench`, `box`
  - `barbell` covers `barbell`, `rack`, `trap_bar`, `plate`
  - `bench`, `resistance_band`, `pull_up_bar` and `kettlebell` each cover only themselves

**Columns left out:**
- `id`, `created_at`: bookkeeping.
- `parent_id`, `created_by`: NULL on every row, and no code reads them.
- `is_system`: 1 on every row. Only the test scripts read it.
- `demo_url`: no code in `src/` or `app/src/` reads it. Where it is set (761 rows), it always equals `source.images[0]`.

## Licensing

Checked December 2026:

- **`free-exercise-db`** ([yuhonas/free-exercise-db](https://github.com/yuhonas/free-exercise-db)):
  the exercise data, `instructions` included, is public domain under the Unlicense. The
  **images are not cleared**: the project's README says not to assume they are public domain and
  to review their copyright before public use. The `images` URLs are kept here as data only. Do
  not show or hot-link them until their rights are confirmed.
- **`2024-adult-compendium`**: only names and MET values are taken from it. Cite the Compendium
  of Physical Activities if MET values are ever shown.

The repository's own `LICENSE` (GPL-3.0) covers the app's code.
