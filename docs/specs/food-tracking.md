# Food tracking

**Status: draft, waiting on the owner's answers** to the questions at the end. Written December
2026. The owner asked for it while step 2's checkpoint runs: "I'd like to be able to start
nutrition tracking in this first version. Meal prep and shopping lists can wait for future
versions, but a way to track calories and macros." It is built from the first version's food
log (the `classic` branch), which worked well.

## Goal

The person logs what they eat in a few taps and sees, at a glance, where the day stands against
their calories, protein, carbs and fat. Foods they eat often are one tap. A new food is found by
typing what they ate in their own words, or by scanning its barcode.

**Checkpoint:** both users log their food for two weeks, alongside their training. Each answers:
- *Was logging a meal quick enough that you kept doing it?*
- *Did the numbers look right for what you ate?*
- *What would you change?*

**Training still comes first** (`docs/PRINCIPLES.md`: "Food, buddies and everything else wait
until training works for real people"). The owner chose to start food now, while step 2's
checkpoint runs, so:
- anything the owner finds while training on step 2 is fixed before food work continues;
- food never touches the gym screen, and the gym screen keeps working with no signal;
- step 3 ("It adapts") starts on its own checkpoint, as planned.

If the owner approves this spec, `docs/PRINCIPLES.md` gets a Food row in "The plan", and
`CLAUDE.md` notes that the food model ports from `classic` (the one exception, with the
exercise seed, to "nothing carries over").

## In and out

| In | Not now |
|---|---|
| Logging food to Breakfast, Lunch, Dinner or Snacks, on any day | Meal plans, meal prep and recipes |
| Calories, protein, carbs and fat for the day, against targets | Shopping lists |
| Fibre, shown but without a target | Micronutrients (vitamins, sodium and so on) |
| Targets worked out by code from a few questions, and editable | Targets that adjust from the weight trend (step 3) |
| Finding a food by typing it, by its barcode, or by hand | Photos of meals |
| Recent and favourite foods, one tap each | Sharing food with the other user |
| Changing an amount, which rescales the numbers | Water, alcohol units, supplements |
| Logging body weight | Body measurements and photos |
| Works with no signal, except searching and scanning | Charts and weekly reports |

## What carries over from the first version

Its food log survived real daily use, first in a keto tracker and then in the first Yoked.
These parts carry over, rewritten to this codebase's rules (strict types, PHPStan level 8, tests
through `TestClient`):

- **Search in your own words, answered by Claude.** "6 oz chicken and a cup of rice" returns two
  foods, each with a serving and its numbers. It was the reason the first version was pleasant to
  use. Structured output, so the reply is data, not text to parse; every number required, so a
  missing one cannot silently become zero.
- **Barcodes:** the server looks the code up in Open Food Facts, caches the answer (90 days,
  shared, since a packet is the same for everyone), and asks Claude about the number only when
  Open Food Facts does not know it. The phone only turns the camera's picture into digits.
- **Favourites first, then scan, then search.** Eating is repetitive: the same few breakfasts
  cover most mornings. Search is the slowest and the only way that costs money, so it is the
  fallback for a new food, not the front door.
- **An amount is one number, and the server rescales.** Each food keeps its numbers for one
  serving; changing the amount to 1½ servings, or to 180 g, multiplies them.
- **The day as rings,** one per number, with the number inside. **No verdicts:** a ring past its
  target is drawn full and says so; it never turns red. A mid-afternoon "over on fat" is
  scolding, and scolding is how food logs get abandoned.
- **Fibre kept on every food**, which a training app wants.

Left behind, because they belonged to the meal plans:
- "Ate as planned", substitutions and skipped meals;
- the two-week baseline before any targets;
- three snack slots (they existed so a plan could prescribe each one);
- the per-meal calorie nudge (+50 for the oil). A **quick add** replaces it: a food with only a
  name and numbers, which does the same job in one model instead of two.

## The flow

### 1. Where it lives

A bar at the bottom of the app with two tabs, **Training** and **Food**. It is hidden on the gym
screen, in the quiz and on sign-in, so those keep the whole screen.

### 2. Setting targets (once)

The first time Food opens, one short screen, "About you", asks what the targets need. None of it
goes into the training quiz, which stays at its 14 questions.
- **For the calorie formula: male, female, or prefer not to say.** The screen says that this is
  the only reason it asks.
- **Year of birth.**
- **Height** (feet and inches, or centimetres, by the account's units).
- **Weight** (lb or kg, by the account's units).
- **Outside the gym, how much do you move?** Mostly sitting / On my feet some of the day / On my
  feet most of the day, or physical work.
- **What do you want your weight to do?** Lose / Lose slowly / Keep / Gain slowly. Filled in from
  the training goal: Lose weight → Lose, Tone up → Lose slowly, Build muscle → Gain slowly, the
  rest → Keep.

Code works the targets out (below) and shows them with one line on how. **Change** lets the
person set any of the four by hand; **Work them out again** goes back to the formula. Claude is
not involved: targets have a right answer for a formula, so they are rules in code.

### 3. The day

- **The date at the top,** with arrows to the day before and after, and **Today** to come back.
- **Four rings:** calories, protein, carbs, fat, each "1,640 of 2,300". Fibre is a line under
  them ("Fibre 22 g").
- **Four meals:** Breakfast, Lunch, Dinner, Snacks. Each shows its foods (name, amount,
  calories) and its total, with **Add food**.
- **Weight:** a small line, "Weight · Add today's", that opens a number field. One weight a day;
  a new one replaces the day's.

### 4. Adding a food

**Add food** opens one panel, under the meal it came from, with that meal chosen (it can be
changed). The panel remembers the last way used. Four ways in, in this order:

1. **Usuals:** foods eaten recently, most frequent first, and starred favourites at the top. One
   tap adds a food with its last amount. A filter box narrows the list.
2. **Scan:** the camera finds the barcode; the food comes back with its serving to confirm. A
   field to type the number is always there too.
3. **Search:** type what you ate, in your own words. Results come back one per food, each with
   an amount control and **Add**; **Add all** adds every one. While waiting: "Looking it up…".
4. **By hand:** a name, a serving, and the numbers; or a **quick add** with only calories (and
   macros if known).

Every food added shows its amount as a button: ½, 1, 1½, 2, or a number of servings or grams.
A star saves it as a favourite. Swiping or **Remove** takes it off.

### 5. Without signal

Food logging uses the same queue as the gym's sets (`app/src/storage.ts`): each food added,
changed or removed gets its own id on the phone, waits there, and is sent once. Usuals, by hand
and changing amounts work with no signal. Search and scan need it, and say so: "Searching needs
a signal. Add it by hand, or from your usuals."

## Targets (the rules)

All in `src/Food/Targets.php`, each tested with known people.

- **Resting calories** (Mifflin–St Jeor): 10 × weight in kg + 6.25 × height in cm − 5 × age,
  then + 5 for male, − 161 for female, − 78 for prefer not to say (halfway).
- **Daily calories** = resting × activity. Activity starts at 1.2 for mostly sitting, 1.3 on
  their feet some of the day, 1.45 most of the day; each training day a week in their program
  adds 0.05 (4 days: + 0.2).
- **The weight goal:** Lose − 20 %, Lose slowly − 10 %, Keep 0, Gain slowly + 10 %. Never below
  resting calories.
- **Protein:** 2.0 g per kg when losing, 1.8 otherwise, of a reference weight: their weight, or
  the weight at a BMI of 27 for their height if that is lower, so a high body weight does not ask
  for more protein than anyone needs.
- **Fat:** 30 % of calories, and at least 0.6 g per kg of the reference weight.
- **Carbs:** what is left.
- Calories round to the nearest 10, grams to the nearest 5.
- **A new weight** works calculated targets out again; targets set by hand stay as they are.

## Finding foods (the rules)

- **Search** sends the typed text to Claude (`claude-opus-5-5`, effort low: it is recall, not
  reasoning) with a short system prompt: a nutrition database, USDA-level values, scale to the
  amount given or use one standard serving, one result per food named. Structured output: per
  food, `name`, `serving` (as a person says it, "1 cup"), `serving_g`, `calories`, `protein`,
  `carbs` (total), `fibre`, `fat`. Code checks each one (no negatives, calories within reason of
  4/4/9 from the macros, a name) and drops what fails. Each call is logged to `ai_calls`
  (purpose `food_search`). 60 searches an hour per person.
- **Barcodes:** digits only (8 to 14). Cache, then Open Food Facts (per 100 g, scaled to the
  packet's serving, or 100 g when it has none), then Claude on the number, marked as a guess.
  Open Food Facts asks apps to identify themselves; the User-Agent comes from `config.php`.
- **Tests never call either service.** `FakeClaude` answers searches; a fake answers for Open
  Food Facts. As everywhere: no live Claude calls from development; the owner tries search by
  hand on dev.

## Data

One migration (`0007_food.sql`), additive:

- `food_profiles`: one row per person: sex for the formula, birth year, height, movement, weight
  goal, and the four targets with whether each was calculated or set by hand.
- `food_entries`: one row per food eaten: person, local date, meal, a client id (made on the
  phone, unique, so a retry changes nothing), name, serving text, serving grams, the numbers for
  one serving, the amount in servings, source (search, barcode, usual, hand, quick) and its
  reference (a barcode), times. The day's totals are summed, never stored.
- `food_favourites`: person, name, serving, numbers. Usuals come from `food_entries`.
- `food_barcodes`: the shared cache, per 100 g.
- `body_weights`: person, local date, kilograms. Step 3 reads it too.

Dates are the person's local dates (their `timezone`); times are UTC, as everywhere.

## Endpoints

- `GET /api/food/day?date=` — the day: entries by meal, totals, targets, the weight.
- `GET /api/food/usuals` — recent foods and favourites.
- `POST /api/food/search` — `{query}` → foods to add. Not queued: it needs a signal.
- `GET /api/food/barcode/{code}` — the food for a barcode.
- `PUT /api/food/profile` — "About you"; returns the targets. `PUT /api/food/targets` sets them
  by hand, or back to calculated.
- Changes to entries, favourites and weights go through `POST /api/sync`, as sets do, so they
  queue offline.

## Testing

- Targets: worked examples for each sex option, each goal, the floor, and the BMI-27 reference.
- Every endpoint through `TestClient`; search and barcode with the fakes, including a bad reply
  from Claude, an unknown barcode, and the rate limit.
- Sync: food changes sent twice change nothing; someone else's entry cannot be changed.
- Playwright: add a food with no signal from usuals, reload, and see it reach the server once;
  the rings add up.
- Both phones: Android (Chrome) and iPhone (Safari, from the home screen).

## Cost

Searching is the only cost: about 1 cent a search on Opus 5.5 at low effort, from the first
version's prompt (a few hundred tokens each way). Ten searches a day would be about $3 a month
per person; usuals and barcodes cost nothing, and most logging is usuals after the first week.
`ai_calls` records the real figure.

## Build order

1. **Server:** the migration, targets, the day, entries through sync, favourites and usuals,
   search, barcodes, weights; tests.
2. **Screens:** the tab bar, "About you" and targets, the day with its rings, the add panel with
   its four ways, amounts, other days, weight.
3. **No signal and both phones:** the queue for food, scanning on iPhone, the Playwright tests,
   then onto dev for the owner.

## Questions for the owner

1. **Targets.** Worked out by code from the short "About you" screen above, and editable. Or
   would you rather type your own and skip the questions? *Recommended: worked out, editable.*
2. **Carbs: total or net?** The first version counted net carbs (total minus fibre), from its keto
   roots. Total is what US labels lead with and what most trackers count. *Recommended: total,
   with fibre shown underneath; net could be a setting later.*
3. **Search by Claude,** as in the first version, at about 1 cent a search on Opus 5.5? The
   alternative is the USDA's free database: exact for plain foods, but it cannot read "chicken
   and rice" as two foods, and its names are clumsy ("Chicken, broilers or fryers, breast, meat
   only, cooked, roasted"). *Recommended: Claude. Once you have tried it on dev, a cheaper model
   could be compared by hand.*
4. **Scanning on iPhone.** Android's Chrome reads barcodes itself; iPhone's Safari cannot. Either
   the iPhone loads a scanner when it is first needed (about 1 MB, once, then kept), or iPhone
   users type the number. *Recommended: load the scanner, so both phones scan.*
5. **Without signal.** Food logging uses the gym's queue, so everything but search and scan works
   offline. Or keep food online-only for now, which is simpler. *Recommended: the queue; it is
   already built and tested.*
6. **Weight.** A weight line on the food screen, one a day, with calculated targets following it.
   *Recommended: yes; step 3 will want the trend.*
7. **The tab bar,** Training and Food, hidden on the gym screen. *Recommended: yes.*
8. **Meals:** Breakfast, Lunch, Dinner and Snacks, with usuals (recent and starred) first in the
   add panel. *Recommended: yes.*
