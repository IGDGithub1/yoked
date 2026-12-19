# Food tracking

**Status: approved; batches 1 (the server), 2 (the screens) and 3 (no signal and both phones)
on dev.** Written December 2026; the owner answered the questions on December 19, 2026
(under "Decisions" at the end). It is built once the profile (`docs/specs/profile.md`) is done,
since its targets come from there. The owner asked for it while step 2's checkpoint runs: "I'd like
to be able to start nutrition tracking in this first version. Meal prep and shopping lists can wait
for future versions, but a way to track calories and macros." It is built from the first version's
food log (the `classic` branch), which worked well.

## Goal

The person logs what they eat in a few taps and sees, at a glance, where the day stands against
their calories, protein, carbs and fat. Foods they eat often are one tap. A new food is found by
typing what they ate in their own words, or by scanning its barcode.

**Checkpoint:** both users log their food for two weeks, alongside their training. Each answers:
- *Was logging a meal quick enough that you kept doing it?*
- *Did the numbers look right for what you ate?*
- *What would you change?*

**Food and training are built in tandem** (`docs/PRINCIPLES.md`, changed at the owner's request):
when training waits on the users, work moves to food. What the owner finds while training is still
fixed first, and food never touches the gym screen.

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

The **Food** tab of the bottom bar (icons with labels: Training, Food, You), described in the
profile spec. It is hidden on the gym screen, in the questions and on sign-in.

### 2. Targets

They come from the profile: worked out by code, or the person's own numbers
(`docs/specs/profile.md`, "Targets"). If the profile is not done, Food asks for it before its
first day. The You tab shows how the targets were worked out, and changes them.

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

One migration, additive, after the profile's (which adds `body_weights`):

- `food_entries`: one row per food eaten: person, local date, meal, a client id (made on the
  phone, unique, so a retry changes nothing), name, serving text, serving grams, the numbers for
  one serving, the amount in servings, source (search, barcode, usual, hand, quick) and its
  reference (a barcode), times. The day's totals are summed, never stored.
- `food_favourites`: person, name, serving, numbers. Usuals come from `food_entries`.
- `food_barcodes`: the shared cache, per 100 g.

Dates are the person's local dates (their `timezone`); times are UTC, as everywhere.

## Endpoints

- `GET /api/food/day?date=` — the day: entries by meal, totals, targets, the weight.
- `GET /api/food/usuals` — recent foods and favourites.
- `POST /api/food/search` — `{query}` → foods to add. Not queued: it needs a signal.
- `GET /api/food/barcode/{code}` — the food for a barcode.
- Changes to entries, favourites and weights go through `POST /api/sync`, as sets do, so they
  queue offline.

## Testing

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

1. **Server:** the migration, the day, entries and weights through sync, favourites and usuals,
   search, barcodes; tests.
2. **Screens:** the Food tab, the day with its rings, the add panel with its four ways, amounts,
   other days, weight.
3. **No signal and both phones:** the queue for food, scanning on iPhone, the Playwright tests,
   then onto dev for the owner.

## Decisions

Answered by the owner, December 19, 2026.

1. **Targets** come from a profile asked when someone joins, with weight now, target weight,
   macro goals and dietary restrictions: groundwork for the food side as it grows. It has its own
   spec, `docs/specs/profile.md`, built first.
2. **Carbs:** total, with fibre shown.
3. **Search:** by Claude, as in the first version.
4. **Scanning on iPhone:** load the scanner when it is first needed.
5. **No signal:** food uses the gym's queue; search and scan need a signal.
6. **Weight:** one a day, with worked-out targets following it.
7. **The bar uses icons,** leaving room for more tabs later.
8. **Meals:** Breakfast, Lunch, Dinner and Snacks, with usuals first.

The owner also changed the principles: food and training are built in tandem, so food work does
not wait for step 2's checkpoint.

## Before testing

The owner does this on each site before testing food there (noted December 19, 2026):

- [x] **dev:** add `food.user_agent` to `config.php` (in the site folder, above `public_html`),
  inside a `'food' => [ ... ]` section, as `config.example.php` shows: an app name, a version
  and a way to reach the owner, such as `'Yoked/1.0 (an email address)'`. Open Food Facts asks
  apps that look up barcodes to say who they are. Without it a plain name is sent and scanning
  still works.
- [ ] **production:** the same, before food goes live.
- [ ] Searching needs `anthropic.api_key`, already set on dev for programs.

## Built

### Batch 3: no signal and both phones

On dev, December 19, 2026, the same day as batches 1 and 2.

- **Scanning on the iPhone.** Safari has no barcode reader built in, so the app brings one:
  ZXing compiled to WebAssembly (`zxing-wasm`, MIT; ZXing-C++ itself is Apache 2.0), behind the
  same `BarcodeDetector` the browsers have (`barcode-detector`, MIT). `food/zxing.ts` is loaded
  only when Scan opens on a browser without a reader of its own, or with one that cannot read
  food barcodes (Android without Google Play services). Chrome on Android keeps its own.
- **Served by Yoked, never a CDN.** The `.wasm` file (959 KB) is part of the build, under
  `/assets/` with a hashed name; `.htaccess` gives it the type browsers need to compile it as it
  downloads, and caches it like the other built files. The host does not compress it (checked on
  dev), so an iPhone's first scan downloads about 1 MB; after that the browser and the service
  worker keep it. barcode-detector carries its own copy of the code that loads the `.wasm`, made
  for one version of it, so the build stops if the two packages disagree (`vite.config.ts`):
  upgrade them together.
- **The camera and the reader start together,** since on the iPhone the reader is a download. If
  it does not load (no signal the first time): "The scanner did not load. Type the number under
  the barcode instead." Scanning needs a signal for the lookup in any case.
- **Tests** (`app/e2e/`): food added from usuals with no signal shows on the rings at once,
  survives a reload, and reaches the server once (`food.spec.ts`); search and a typed barcode add
  to the day, and the rings match what the server adds up, with search and barcodes answered in
  the browser, never by Claude or Open Food Facts; and a barcode filmed by Chromium's fake camera
  is read by the loaded reader, with its `.wasm` from Yoked and nothing fetched from another site
  (`scan.spec.ts`, the barcode drawn by `barcode.ts`). Chromium on Linux has no reader of its
  own, so it takes the iPhone's path. `tests/e2e/setup.php` gives two people a profile and
  yesterday's food, for usuals.
- **Both phones.** These tests run in Chromium only (this environment has no WebKit). Left for
  the phones themselves, on dev: on the iPhone, from the home screen, Scan asks for the camera,
  reads a barcode, and a food added with no signal is sent once back in signal; on Android, the
  same with Chrome's own reader.

### Batch 2: the screens

On the branch, December 2026 (`app/src/food/`). Where it differs from the plan above, or settles
what it left open:

- **The queue came early.** Food changes go on the gym's queue from this batch
  (`food/store.ts`, `enqueue()` in `gym/store.ts`), so logging works with no signal already. The
  screen shows the server's day with the phone's changes on top: those still waiting, and those
  sent since the day was fetched; once they are sent, the day is fetched again. Totals are worked
  out on the phone the same way as on the server (`food/numbers.ts`). Batch 3 keeps the
  Playwright tests, the scanner for iPhone, and both phones.
- **The add panel is open at the top of the day,** as in the first version: logging is the job
  on this screen. Add food on a meal draws it under that meal instead, with that meal chosen;
  choosing another meal in the panel does not move it. Never mind (or Done, once something was
  added) puts it back at the top. The way last used and the usuals' filter outlast the panel.
- **Which meal at first:** today, by the clock (breakfast before 11, lunch before 4, then
  dinner); another day, the first of breakfast, lunch and dinner with nothing in it, else snacks.
- **Usuals:** starred first, then the rest, each with the foods eaten at this meal first. The
  first eight show, then "Show all"; a filter box once there are more than six. One tap adds a
  usual at the amount last eaten. Each add says "Added … to Lunch." with **Undo**.
- **Search** results each show their numbers for the amount chosen, an amount button and
  **Add**; **Add all** adds the rest. No signal: "Searching needs a signal. Add it by hand, or
  from your usuals."
- **Scan** uses the barcode reader built into the browser where there is one (Chrome on
  Android). Elsewhere, until batch 3 loads a scanner for iPhone, it says the browser cannot scan
  yet and the number is typed; the number can always be typed. A found food is shown to confirm
  with its amount, and a guess is labelled as one.
- **By hand** is one form: a name, a serving (1 serving when left empty), its weight if known,
  calories, and any of protein, carbs, fibre and fat. Without a name it is a quick add ("Quick
  add", source `quick`).
- **A food eaten** shows its name, its amount and its calories, with a star. Tapping it opens
  how much: ½, 1, 1½ or 2 servings apply in one tap; a number of servings or grams is saved with
  Save; Remove is there too. There is no swipe to remove.
- **The rings** show whole numbers: calories in violet, the macros in ink. Past its target a ring
  is full, and its spoken name says "past the target".
- **Weight** is a line under the rings, in the person's units. When a new weight reaches the
  server, the profile is fetched again, since the targets follow it.
- **Days:** arrows, and "Back to today" on any other day; none after today. A day the phone has
  never had, opened with no signal, starts empty and says so.

### Batch 1: the server

On the branch, December 2026. Where the code differs from the plan above, or settles what it
left open:

- **Changes through `POST /api/sync`**, four new kinds beside the gym's (`src/Food/FoodChanges.php`):
  - `food` adds or changes a food eaten: `{ id, at, date, meal, food, amount, unit, source,
    reference? }`, where `food` is `{ name, serving, serving_g, calories, protein, carbs, fibre,
    fat }` for one serving. The id is the entry's, made on the phone; the whole entry is sent
    each time, and the newest wins.
  - `food_remove` `{ id, at }`: removed stays removed.
  - `favourite` `{ id, at, food, reference?, starred }`: a food is its name and serving
    (without regard to case or accents), so the star on any entry finds the same favourite. An
    unstar is kept, so a star sent late cannot undo it.
  - `weight` `{ id, at, date, kg }`: the profile's body weights, one a day.
- **An amount is servings or grams** (`unit`); grams need the serving's weight. Quick adds and
  foods by hand may leave protein, carbs, fibre and fat empty; they count as nothing in the
  totals. Calories are always needed.
- **A day can be logged up to today anywhere in the world** (a day past today in UTC), so every
  time zone's today works without the server knowing which one the phone is in; not before 2000.
- **The day** (`GET /api/food/day`) gives each entry with its numbers for one serving and for
  what was eaten, whether it is starred, the totals, the day's weight, the targets (null until
  the profile is done) and the person's today.
- **Usuals** (`GET /api/food/usuals`): starred favourites first, by name, with the numbers they
  were starred with; then foods eaten in the last 90 days, most often first, at most 60. Each has
  the amount last eaten, how many times, and at which meals, so the add panel can put a meal's
  own usuals first.
- **Search checks a food's grams and calories.** Claude's reply also gives **alcohol**, in
  grams, used only for the check: without it a beer or a glass of wine fails "calories within
  reason of 4/4/9", since alcohol holds 7 kcal a gram. A food is dropped when its calories are
  more than 20 kcal or a fifth from 4 per gram of protein and carbs, 2 per gram of fibre (inside
  the carbs), 9 per gram of fat and 7 per gram of alcohol; when it has more fibre than carbs; or
  when its grams of protein, carbs, fat and alcohol weigh more than the serving. Found nothing,
  or Claude declined: an empty list. Claude could not be asked, or its reply was cut off or
  unreadable: 503, "Searching is not working right now. Add it by hand, or from your usuals."
- **Barcodes:** a lookup Open Food Facts cannot answer (down, slow) says so (503) rather than
  ask Claude. **Claude's guess at an unknown code is not kept,** so a wrong guess does not stick
  for 90 days; it counts as a search against the 60 an hour, and calls are logged with purpose
  `food_barcode`. Barcode lookups are limited to 120 an hour. Open Food Facts' name gets its
  brand in front when the name lacks it; energy given only in kJ is converted; a drink's
  millilitres are taken as grams.
- **Settings:** `food.user_agent` in `config.php` is the User-Agent sent to Open Food Facts
  (an app name and a way to reach the owner); without it a plain one is sent.
- **Checked:** `tests/FoodTest.php` (the day, sync twice changing nothing, another account's
  entry, every check, favourites, usuals, weights, time zones) and `tests/FoodSearchTest.php`
  (search with FakeClaude: two foods, dropped foods, a refusal, failures, the limit; barcodes with
  a fake Open Food Facts: the cache, a guess, unknown codes, an outage; Open Food Facts' answers
  read, and the request it is sent, with canned HTTP responses).
