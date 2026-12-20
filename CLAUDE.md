# Yoked

A training coach: a short quiz, a program written by Claude, a gym screen for logging, and a
program that adapts from what you did; and beside it, a food log for calories and macros. This is
a rebuild; the first version is on the `classic` branch for reference only. Nothing from it
carries over except the exercise seed and, at the owner's request, the design of its food log
(rewritten to this codebase's rules; see `docs/specs/food-tracking.md`).

Read `docs/PRINCIPLES.md` before changing anything substantial. The current step's spec lives in
`docs/specs/`. Deploys are in `docs/DEPLOY.md`.

## Current state

- Done: accounts (sign-in, remember-me, CSRF, rate limiting), migrations, health check, CI,
  deploys to dev and production, an app shell (sign-in) in the chosen look.
- Done for the owner: step 1, "Your program" (`docs/specs/01-your-program.md`). Its decisions are
  at the end of the spec, and its "Built" section records where the code differs from the plan:
  the exercise library (cleaned up twice, with form cues and step-by-step instructions checked
  by code; see `database/seed/README.md`), the quiz, the Claude client, program generation, the
  program screens, and two rounds of changes from the owner's reviews on dev. The owner tests
  alone on dev until they bring in the second user.
- In progress: step 2, "Gym mode" (`docs/specs/02-gym-mode.md`), approved. Batch 1, the
  server (workouts and sets, `POST /api/sync`, the gym data, history, the `band` load type), is
  on dev. Batch 2, the screens (Today, the gym screen and rest timer, finishing, past workouts,
  exercise history, "Run it again"), is on dev, with a dev-only preview (a demo account with a
  copy of the owner's program, already under way; see the spec's "Built"). Batch 3, working with
  no signal (the phone's storage and queue, the service worker at `/sw`, the offline tests), is
  on dev, and so is a round of changes from the owner's review of the preview (the last set of
  machine and cable work goes all out for muscle and tone; quieter screens, with detail behind
  sheets). Next: the owner trains with it on dev, from the program that starts Monday, Dec 21.
  The owner trains on Android and the second user on iPhone; test both.
- Approved, not started: step 3, "It adapts" (`docs/specs/03-it-adapts.md`): next time's weights
  set by code from the logs, a weekly check-in and review by Claude with small named changes,
  pause a week, and calorie targets that follow the weight trend. The owner took every
  suggestion (December 20). Batch 1 (weights from the logs, code only) starts once the owner's
  first two weeks of training are done and their fixes are in; batches 2 to 4 after the second
  user's two weeks.
- Food runs in tandem with training (`docs/PRINCIPLES.md`, "The plan"): when training waits on
  the users, work moves to food. The profile (`docs/specs/profile.md`, approved) is built and on
  dev: the questions a new account answers first, a nudge for existing accounts, targets worked
  out by code, and a bottom bar with Training, Food and You. The owner fills it in and checks
  the targets. Food tracking (`docs/specs/food-tracking.md`, approved) is under way: batch 1, the
  server (foods, favourites and weights through `POST /api/sync`, the day, usuals, search by
  Claude, barcodes through Open Food Facts), and batch 2, the screens (the day with its rings,
  the add panel with usuals, scan, search and by hand, amounts, stars, weight), are on dev, and
  so is batch 3 (a barcode reader loaded for the iPhone, the food tests with no signal). The
  owner has added `food.user_agent` to `config.php` on dev; production needs it before food goes
  live (the food spec, "Before testing"). Next: the owner tests food on dev, on both phones. What
  the owner finds while training is fixed first.
- The look is chosen: `docs/DESIGN.md`. Use its tokens from `app/src/styles.css`; follow its
  rules for yellow. The app icon is the Yolk; its files come from `app/scripts/icons.mjs`. The
  first version's look is not to be reused.

## Stack

- PHP 8.4, no framework. `Yoked\` → `src/` (PSR-4). Composer, with the official Anthropic PHP SDK.
- MySQL 8. Plain SQL migrations in `database/migrations/NNNN_name.sql`, applied in order.
- React 19 + TypeScript + Vite in `app/`, built to `app/dist`, served as static files.
- SiteGround shared hosting: Apache behind nginx, SSH on port 18765, no Node on the server.

## Commands

```bash
composer check                         # PHPStan (level 8), then PHPUnit
vendor/bin/phpunit --filter SessionTest
cd app && npm run build                # typecheck + build
cd app && npm run build && npm run e2e # offline tests (Playwright; own server and yoked_e2e_test)
php -S 127.0.0.1:8080 bin/dev-router.php
php bin/migrate.php [--status]
php bin/seed-exercises.php             # make the exercise tables match the seed file
php bin/user.php create --email=... --name="..."
php bin/program.php --email=... --dry-run          # print the prompt and schema; sends nothing
php bin/program.php --email=... --check=reply.json  # check a program written offline against the rules
```

Tests need local MySQL; defaults are in `phpunit.xml.dist` (`yoked_test`, user `yoked`). The test
bootstrap drops and recreates that database on every run and refuses any name not ending `_test`.
It seeds the exercise library once; the per-test truncate keeps it. A test that changes the library
wraps the change in `rolledBack()`.

## Layout

```
src/App.php              wiring, routing, error handling: App::handle(Request, Session): Response
src/Routes/*Routes.php   one class per area; register() adds its routes
src/Http/                Request, Response, Router, sessions, cookies, HttpError
src/Auth/ src/Security/  accounts, remember-me tokens, CSRF, rate limits
src/Db/                  Db (thin PDO wrapper), Migrator
src/Exercises/           exercise vocabularies (enums), seed file checks, the Seeder
src/Quiz/                the training quiz: questions, answer vocabularies (enums), checks
src/Profile/             the profile: questions, answers, body weights, Targets (calories and macros)
src/Ai/                  the Claude client (interface, SDK implementation, CallLog to ai_calls)
src/Programs/            candidates, rules, prompt, validator, schedule, weeks, the Generator
src/Workouts/            logging: set kinds and checks, bests, Sync (changes from the phone), gym data
src/Food/                the food log: foods and their checks, FoodChanges (food through Sync), the
                         day and usuals, search by Claude, barcodes (cache, then Open Food Facts)
src/Qa/                  the preview on dev: a demo account with a program under way (QaRoutes)
src/Offline/             the service worker's template and the code that fills it in (served at /sw)
public_html/             .htaccess and api/index.php, the only PHP the web server can reach
bin/                     CLI scripts (they 404 over the web) and deploy scripts
tests/                   PHPUnit; tests/Support has TestCase, TestClient, FrozenClock, FakeClaude
tests/e2e/setup.php      the offline tests' database and people
app/src/                 the React app; api.ts is the only place that calls the server
app/src/storage.ts       the phone's storage (IndexedDB): copies of answers, the queue, workouts
app/src/gym/             gym mode: Today, the gym screen, rest timer, logging rules, the store
app/src/Quiz.tsx         one question a screen, for the training quiz and the profile
app/src/You.tsx          the You tab and the bottom bar
app/src/food/            the Food tab: the day, the add panel, amounts, the scanner (zxing.ts is the
                         reader loaded where the browser has none), and the store (days and
                         usuals, with the phone's changes on the gym's queue)
app/e2e/                 Playwright tests: sets and food with no signal, two tabs, an expired
                         sign-in, the rings, and scanning with a fake camera (barcode.ts)
database/seed/           exercises.json, the library's source of truth, and its README (fields, cleanup)
```

## Rules

**Product**
- Rules in code, judgment in Claude. Claude's output is validated by code before it is saved.
- After a program exists, change it with small named edits, never by regenerating it.
- Program slots have permanent ids; logs and edits refer to them.

**Security and secrets (the repository is public)**
- Never commit `config.php`, keys, hostnames tied to an account, database names or user data.
  Server settings live in `<site>/config.php` (above `public_html`) and in GitHub environment
  secrets.
- Never put a password in a command-line argument. `bin/user.php` reads it from the terminal or
  `YOKED_PASSWORD`.
- Every write request carries the CSRF token; `App::handle` checks it once, before routing.
  Handlers never check it themselves.
- A failed CSRF check returns **403**, not 419: SiteGround's nginx turns unknown status codes
  into 500.

**Claude API**
- Model `claude-opus-5-5`. Use the official PHP SDK, structured outputs for anything code reads,
  and streaming for long requests. Set `effort` explicitly (its default on this model is medium).
- **Never call the live API yourself, for any reason**: not for tests, not to try a prompt, not
  even free endpoints such as token counting (`--count`). The owner runs every live call, by hand,
  on dev. The first version burned through credit by testing against the API.
- Tests use `FakeClaude`. To try a prompt change offline, print it with `bin/program.php --dry-run`,
  have a subagent play the coach and write the JSON, and check it with `--check`. The local
  config has no API key; keep it that way.
- Log every call (tokens, cost, duration, stop reason) to `ai_calls` once that table exists.

**Database**
- Migrations are additive within a release: production migrates before the new code goes live,
  so the old code must keep working. Drop or rename in a later release.
- Never edit an applied migration; add a new one. Number them in sequence.
- Store times in UTC (the connection sets `time_zone='+00:00'`); convert with the user's
  `timezone` for display.
- The exercise library comes from `database/seed/exercises.json`, seeded on every deploy. Change
  the file, never the tables. Keep slugs stable: exercises are referred to by id.

**Hosting quirks**
- nginx caches `.js`, `.css` and other static files for a year, so built assets must have hashed
  names (Vite does this) and `index.html` must never be cached (`.htaccess` handles it). A future
  service worker must be served through PHP so its headers can be controlled.
- Requests time out on shared hosting. Anything slow (Claude generation) returns at once and
  finishes after the response is sent (`Response::then()`); the app polls. Dev runs PHP as an
  Apache module, not FPM: the work runs on, and the response's `Content-Length` is what lets the
  browser stop waiting (see the step 1 spec).

**Code**
- `declare(strict_types=1)`, `final` classes, typed properties, PHPStan level 8 with no
  baseline and no ignores. Fix the cause, not the warning.
- User-facing error messages are plain sentences that say what to do next.
- Every endpoint gets tests through `TestClient`, which runs requests through `App::handle` with
  real sessions, cookies and CSRF.

**Git**
- Commit messages say what changed and why. Do not push to `main` or `classic` without the
  owner's go-ahead; `main` deploys to dev automatically.
