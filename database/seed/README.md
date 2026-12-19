# Exercise library seed (`exercises.json`)

The exercise library: 981 exercises, one object per exercise. This file is the source of truth.
`bin/seed-exercises.php` makes the `exercises` and `exercise_aliases` tables match it. The deploy
runs it after migrations every time, and the test bootstrap runs it once per test run.

To change the library, edit this file and deploy. The seeder checks every row first (unknown
fields, unknown values, duplicate names or aliases) and changes nothing if any row is wrong.

- **Keep slugs stable.** An exercise keeps its database id for as long as its slug is in the
  file, and programs and logs refer to that id.
- **Removing a slug deletes the exercise.** Once programs refer to exercises, the database will
  refuse to delete one that is in use, and the seed rolls back. To retire an exercise that is in
  use, keep it and set `programmable` to `false`.

## Fields

| field | type | meaning |
|---|---|---|
| `slug` | string | Canonical id: lowercase letters and digits joined by hyphens, at most 80 characters. Unique. |
| `name` | string | Display name, at most 120 characters. Unique, ignoring case. |
| `category` | enum | `strength` 583, `mobility` 138, `activity` 118, `core` 89, `cardio` 53. Programs use strength, core and cardio. Mobility is for warm-ups. Activities (sports, chores) can be logged but are never prescribed. |
| `pattern` | enum | Movement pattern: `isolation` 238, `cardio` 163, `other` 128, `horizontal_push` 75, `flexion` 68, `squat` 58, `horizontal_pull` 53, `hinge` 48, `vertical_push` 43, `plyometric` 32, `vertical_pull` 25, `lunge` 22, `anti_extension` 7, `anti_lateral_flexion` 7, `rotation` 7, `carry` 3, `extension` 2, `anti_rotation` 2. |
| `level` | enum or null | Skill floor: `beginner` 530, `intermediate` 239, `expert` 41, null 171. Null means unknown or not applicable. It is never read as "easy". |
| `load_type` | enum | What the log screen asks for: `weight` 505, `time` 311, `bodyweight` 133, `band` 25 (which band: light, medium, heavy or extra heavy), `distance` 5, `assisted` 2 (help taken off the body's weight: a weight on an assisted machine, or the band that helps). A `band` exercise must list `resistance_band`; an `assisted` one `assisted_machine` or `resistance_band`. |
| `equipment` | string[] | **The exercise needs everything listed (AND).** `[]` means no equipment, which is 363 rows. The tokens are below. |
| `primary_muscles` | string[] (0 or 1) | The main muscle. Stored as one nullable column. Empty for 169 rows: 118 activities, 35 cardio, 16 mobility. |
| `secondary_muscles` | string[] | Up to eight. Never repeats the primary muscle. |
| `aliases` | string[] | Other names that find this exercise, 98 in all. Unique across the library, ignoring case, and never another exercise's name. |
| `programmable` | boolean | Whether Claude may choose this exercise when it writes a program. 178 are: 146 strength, 21 core, 11 cardio. Only strength, core and cardio exercises can be. |
| `cues` | string[] | Form cues for the exercise screen: two or three for each programmable exercise, none for the rest so far. See "Form cues" below. |
| `instructions` | string[] | The exercise screen's step-by-step instructions. Programmable exercises have three to six written for this app (see "Step-by-step instructions" below); the rest keep their source's steps, and 171 have none. |
| `source` | object or null | The dataset row this exercise came from. Null for 48 exercises written for this app. |

**Equipment tokens:** `barbell` 150, `dumbbell` 128, `cable_tower` 81, `kettlebell` 37,
`resistance_band` 28, `selectorized` 26, `smith_machine` 20, `medicine_ball` 18, `pull_up_bar` 16,
`foam_roller` 15, `bench` 15, `exercise_ball` 12, `plate_loaded` 12, `box` 10, `plate` 10, `rack` 10,
`incline_bench` 7, `upright_bike` 5, `rower` 5, `dip_station` 5, `elliptical` 5, `treadmill` 5, `trx` 5,
`leg_press` 3, `back_ext_bench` 2, `hurdle` 2, `hack_squat` 2, `jump_rope` 2, `ab_wheel` 1,
`assisted_machine` 1, `balance_board` 1, `battle_ropes` 1, `dowel` 1, `cone` 1, `furniture_sliders` 1,
`recumbent_bike` 1, `gymnastic_rings` 1, `climbing_rope` 1, `head_harness` 1, `stair_machine` 1,
`pool` 1, `trap_bar` 1. `selectorized` is a pin-loaded machine; `plate_loaded` is a machine you
load with plates.

**Muscle vocabulary** (both muscle fields): `quadriceps`, `hamstrings`, `glutes`, `calves`,
`adductors`, `abductors`, `chest`, `lats`, `middle_back`, `lower_back`, `traps`, `shoulders`,
`biceps`, `triceps`, `forearms`, `abdominals`, `neck`.

Every vocabulary is an enum in `src/Exercises/`. The database stores the values as text, so a new
token is a code change, not a migration.

**`source`** has these fields. Only `dataset` and `id` are stored in the database; the rest is
kept here as provenance.
- `dataset`: `free-exercise-db` (781 rows) or `2024-adult-compendium` (152 rows).
- `id`: the source row's id.
- `match`: how the old app matched the row: `by_name` 924, `by_alias` 8, `by_key` 1 (normalised name).
- `images`: image URLs from the source. Not shown anywhere (see Licensing).
- `met`: compendium MET value, or null. Not used.

## Cleanup for the rebuild (December 2026)

The first version of this file was the old app's final library, unchanged (1002 rows). Before
the rebuild used it, these changes were made:

- **34 duplicates merged.** Two rows for one exercise, such as `pullups` and `pull-up`, or
  `barbell-deadlift` and `conventional-deadlift`. The surviving row keeps its own slug, name,
  pattern, equipment, primary muscle and load type. It takes the other row's source, level and
  secondary muscles where it had none, and the other row's name becomes an alias.
- **Wrong aliases fixed.** "Chin-Up" was an alias of `pull-up`, "Hanging Leg Raise" of
  `hanging-knee-raise`, and "Triceps Pushdown" of `rope-pushdown`, although each is its own
  exercise in the library. Each alias moved to the right exercise or was dropped, along with
  the source data it had brought in.
- **Three Olympic lifts removed** (`clean`, `dumbbell-clean`, `kettlebell-dead-clean`). They need
  coaching the app cannot give.
- **`plyo_box` renamed `box`**, so a box is one piece of equipment.
- **Equipment completed** where a row left out what the exercise plainly needs, such as a bench
  for dumbbell flyes or a rack for good mornings.
- **Levels, load types, patterns and muscles corrected** where they were missing or wrong for the
  programmable exercises. Where a merge brought in a level too high for the exercise, it was
  lowered (front squat, farmer carry, reverse lunge, step-up).
- **16 exercises added** so every kind of setup has enough choices, such as the pike push-up,
  bodyweight split squat, band row and wall sit. They have no source; their instructions were
  written later (see "Step-by-step instructions").
- **`programmable` and `cues` added; `mechanic` removed.** `mechanic` came from the source data,
  no code read it, and it contradicted `pattern` in about 75 rows.
- **Small fixes:** six rows listed the primary muscle again as a secondary one, and one row had
  an empty instruction step.

The owner reviews the programmable list before programs are generated from it.

## Muscle fixes after the first prompt test (December 2026)

An offline test of the program prompt found muscle data that skewed the weekly volume counts. A
primary muscle counts a full set toward its group and a secondary one counts half. The
programmable hinge, squat and lunge exercises and the glute and hamstring isolation exercises
were checked, and seven rows changed:

- **`glute-bridge` is primary glutes, secondary hamstrings.** It was the other way round: the
  old app's hand-written row said hamstrings, and the merge with "Butt Lift (Bridge)" kept that.
  The other bridges and hip thrusts were already primary glutes.
- **Empty secondary muscles filled in** from the same exercise done with other equipment. All
  three were hand-written rows with no source: `db-romanian-deadlift` gets glutes and lower back,
  like the stiff-legged dumbbell and Smith rows; `walking-lunge` gets calves, glutes and
  hamstrings, like the barbell and bodyweight walking lunges; `bulgarian-split-squat` gets
  glutes and hamstrings, like the bodyweight one.
- **The goblet and kettlebell front squats match `front-squat`** (calves, glutes, hamstrings).
  `goblet-squat` loses `shoulders`, which counted holding the weight as half a shoulder set.
  `kettlebell-goblet-squat` gains calves and `front-squats-with-two-kettlebells` gains
  hamstrings.

Unless the person refuses exercises, no group gains or loses a lower limit in any equipment
setup: with no equipment at all there is still an exercise that is primary glutes
(`single-leg-glute-bridge`, `glute-kickback`) and one that is primary hamstrings
(`natural-glute-ham-raise`).

## Form cues (December 2026)

Each of the 178 programmable exercises has form cues: 173 have three and 5 have two (a wall sit,
and the bikes, elliptical and walking). They were written offline by Claude, in six batches that
followed one style guide, with no API calls:

- One sentence each, an instruction in plain words, ending in a full stop. Writers kept them to
  70 characters; code allows 80.
- In order: the set-up, the key point, then the most common fault, put as what to do.
- Nothing about load, reps or tempo targets; the program sets those. No "make sure" or "try to".
- British spelling, like the rest of the app.
- Written for the equipment the row lists, and taken from its instructions where they are sound.
  Where the instructions are dated or wrong (knees never past the toes, very wide hands on a
  push-up), the cues leave the point out rather than repeat it.

`SeedFile` checks them on every seed: a programmable exercise has two or three, any exercise has
at most three, and each is one line ending in a full stop, at most 80 characters, and not there
twice. To change a cue, edit it here.

## Step-by-step instructions (December 2026)

The exercise screen shows the instructions under the cues. They used to come from the source
dataset (`source.instructions`), which left 34 programmable exercises with none, mostly the
hand-written rows. The rest read like the old bodybuilding book they came from: "Tip:" and "Note:"
asides, references to a chapter that isn't there, hand spacing in inches, calorie claims, knees
never past the toes, and a few copied from another exercise.

So `instructions` is now its own field. The 178 programmable exercises have instructions
written for this app, offline by Claude in six batches from one style guide, with no API calls.
They sit alongside the cues and never contradict them:

- Three to six steps: set up, the movement, the way back, then how to finish or swap sides.
- One or two short sentences a step, written to the person, ending in a full stop. Writers kept
  them to 200 characters; code allows 250.
- No numbers for load, sets, reps, tempo or rest, no measurements, no calorie or medical claims,
  no "Tip:" or "Note:" labels. Safety is a step where it applies (safety bars, a safety key).
- Written for the equipment the row lists; where it lists none but needs a surface, everyday
  options (a bench, step or sturdy chair).
- British spelling.

`SeedFile` checks a programmable exercise's steps on every seed: three to six, each one line
ending in a full stop, at most 250 characters, none twice. Exercises programs never use keep the
dataset's steps unchanged, or have none. The old text of the programmable exercises is in git
history and in the source dataset, by `source.id`.

## Second cleanup (December 2026)

The cue and instruction writers flagged data that didn't match the exercise. Changed:

- **Names.** `air-bike` is now "Bicycle Crunch": "Air Bike" usually means the fan bike, a cardio
  machine. `knee-hip-raise-on-parallel-bars` is now "Captain's Chair Knee Raise", which is what
  its steps describe; its old name and "Vertical Knee Raise" are aliases.
- **A `rotation` pattern.** The twisting core exercises (`russian-twist`, `cable-woodchop`,
  `cable-russian-twists`, `pallof-press-with-rotation`, `medicine-ball-full-twist`,
  `plate-twist`, `seated-barbell-twist`) were `anti_rotation` or `flexion`. As a beginner core
  exercise tagged anti-rotation, the woodchop could open a session as its core wake-up.
- **Muscles.** `suitcase-carry` is primary abdominals (it was forearms only), with forearms, lower
  back and traps secondary. `rope-jumping` is primary calves and `front-box-jump` primary
  quadriceps (both were the other leg muscle). `monster-walk` gains glutes,
  `plie-dumbbell-squat` adductors and `cable-hammer-curls-rope-attachment` forearms.
- **Equipment.** `barbell-lunge` needs a rack and `smith-machine-incline-bench-press` an incline
  bench. Exercises that need only a surface found at home (incline and decline push-ups, the
  bodyweight Bulgarian split squat, the natural glute-ham raise) still list none; their steps
  name everyday options.
- **`mountain-climbers`** is a core exercise, primary abdominals (it was strength, primary
  quadriceps), with quadriceps and shoulders secondary.
- **More secondary muscles** where they were missing or wrong: `assisted-pull-up` matches the
  other pull-ups (biceps, middle back); the three rear-delt flys match `band-pull-apart` (middle
  back, traps); `bird-dog` gains glutes and lower back, `face-pull` traps and `overhead-slam`
  abdominals and shoulders. `pallof-press` drops chest and triceps, and `barbell-glute-bridge`
  and `barbell-hip-thrust` drop calves, like the other bridges.
- **Equipment.** `smith-machine-overhead-shoulder-press` needs a bench, which its cues use.
- **Levels.** `stair-machine`, `standing-dumbbell-calf-raise`, `face-pull`, `ab-crunch-machine`,
  `db-shoulder-press` and `dumbbell-floor-press` are beginner; `parallel-bar-dip` is
  intermediate, since few beginners can do a bodyweight dip.
- **Cues that named equipment the row doesn't list, or were unclear.** `box-squat` says "box or
  bench", `bodyweight-bulgarian-split-squat` and `seated-band-hamstring-curl` "bench or chair";
  the barbell glute bridge no longer needs a padded bar and the Arnold press no longer a back
  pad. The woodchop says "far knee" and "near foot", the rope overhead extension faces away from
  a high pulley, the farmer carry pushes the floor away rather than through the heels, and the
  monster walk uses one band.

Left as they are, on purpose: dips stay `horizontal_push`, because the pattern finds stand-ins and
a dip stands in for a bench press or push-up better than for an overhead press; and
`trap-bar-deadlift` stays primary quadriceps, which suits the trap bar more than a straight bar.
Names that are only untidy (plurals such as "Crunches", dashes such as "Lateral Raise - With
Bands") are unchanged for now.

## Load types for logging (December 2026)

Step 2 logs sets, so the load type has to say what a set records. Band exercises were `weight`,
which would have asked for a number in pounds or kilograms that a band does not have.

- **`band`, new:** the 22 exercises whose only equipment is a band and which were `weight`, nine
  of them programmable (band curl, band good morning, band pushdown, band row, cross over with
  bands, external rotation with band, lateral raise with bands, seated band hamstring curl,
  shoulder press with bands). Also three that were `bodyweight` but are resisted by a band:
  `band-pull-apart` and `monster-walk` (both programmable) and `banded-glute-walk`. The band
  dislocate keeps `bodyweight`: its band is a handle, not resistance.
- **`band-assisted-pull-up`** becomes `assisted`: the band helps, so a lighter band is progress.
- **`ball-leg-curl`** becomes `bodyweight`: it was `weight` but takes none.

Programs are unchanged: a band exercise's target is still reps.

## Provenance of the original file

Rebuilt offline from git `origin/main` (branch `classic`, commit 3e1da61) into a scratch MySQL
database, replaying the old app's pipeline in the order the git history shows:

1. `bin/migrate.php`: migrations 001–022. `005_seed.sql` holds the 90 hand-written exercises and
   53 aliases.
2. `bin/import-exercises.php --commit`: imports `exercises_categorized.json` (1038 rows). 918
   created, 6 merged onto existing rows as aliases, 114 skipped (strongman, Olympic lifts, sprint
   drills, compendium aggregates, duplicate slugs, slugs already present).
3. `bin/backfill-muscles.php --commit`: muscles and level, from the matched source row.
4. `bin/fix-duplicates.php --commit`: folds 6 plural duplicates into the original slug and fixes
   two muscles.
5. `bin/backfill-muscles.php --commit` again, to fill `level` (commit bad0d5f).
6. `fix-duplicates.php --commit` again, because step 5 overwrote one of step 4's corrections
   (`cable-hip-adduction` back to `quadriceps`). This is the only place the original file
   differed from a literal replay.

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
