# Step 1: Your program

**Status: approved, in progress.** The owner answered the open questions in December 2026; the
answers are under "Decisions" at the end.

## Goal

A signed-in user answers a short training quiz and gets a 4-week program they would actually
follow. They can read all of it ahead of time: every week, every session, every exercise, and why
it was chosen.

**Checkpoint:** both users read their programs and answer three things: *Would you follow this?
Can you do every exercise where you train? What would you change?* Step 2 starts once the answers
are mostly "yes, yes, not much".

## In and out

| In step 1 | Not in step 1 |
|---|---|
| Training quiz (12 to 15 questions), editable later | Logging sets, weights, or workouts (step 2) |
| Claude writes a 4-week program; code checks it | Weight suggestions from history (step 3) |
| "Not quite": revise the draft with a note, before starting | Changing a program once it has started (steps 3 and 4) |
| Start the program on a chosen date | Chat, swaps (step 4) |
| Read-only program, week, session, and exercise views | Food, buddies, notifications, offline mode |
| Exercise library imported and cleaned up | Exercise images (see licensing) |
| Claude call log with token counts and cost | Sign-up screen (accounts are made with `bin/user.php`) |

## The flow

1. **First sign-in** goes to the quiz. The browser's timezone is saved without asking.
2. **Quiz:** one question per screen, back and forward, progress saved as you go.
3. **Making your program:** a waiting screen while Claude works (typically 30 to 90 seconds).
   It is safe to leave and come back.
4. **Your draft program:** what the program is and why (a short paragraph), the weekly
   schedule, and the four weeks at a glance. Two buttons: **Start this program** and **Not quite**.
   - *Not quite* asks "What should change?" (free text) and makes a revised draft from the
     current one. Each revision is a new draft; earlier drafts are kept but not shown.
   - *Start* asks for a start date (next Monday by default, or this week).
5. **Program views** (read-only):
   - **Week:** the training days of any week, past or future, with session names and focus.
   - **Session:** the exercises in order. For each: sets × reps (or time), effort target, rest,
     and a coaching note.
   - **Exercise:** the main muscles, the equipment, two or three short form cues, and the
     step-by-step instructions where the library has them.
6. **Retake the quiz** from settings. Until step 2 begins, a new answer set can produce a new
   program; once a program has started, it is archived and a new one replaces it.

## The quiz

Fourteen questions. Each says what it changes. The questions are defined on the server, which
validates the answers, so the app and the prompt can never disagree about them.

| # | Question | Answer | What it changes |
|---|---|---|---|
| 1 | What is your main goal? | One of: build muscle, get stronger, lose fat and keep muscle, general fitness | Rep ranges, rest, exercise order |
| 2 | How long have you been training consistently? | Under 6 months, 6 months to 2 years, over 2 years | Volume limits, exercise difficulty, week-to-week scheme |
| 3 | How many days a week can you train? | 2 to 6 | Number of sessions; the split |
| 4 | Which days can you train? | Weekday picker, optional; at least as many days as question 3 | The only days sessions go on |
| 5 | How long can a session be? | 30, 45, 60, 75, or 90 minutes | Exercises and sets per session (checked by code) |
| 6 | Where do you train? | Commercial gym, home gym, minimal equipment | Starting equipment list for question 7 |
| 7 | What equipment do you have? | Checklist, filled in from question 6 | Which exercises are allowed (checked by code) |
| 8 | Anything that hurts or limits you? | Checklist (lower back, knees, shoulders, elbows, wrists, hips, neck) plus a note | Exercise choices; explained in the rationale |
| 9 | Any exercises you will not do? | Pick from the library, optional | Hard exclusions (checked by code) |
| 10 | Any exercises you love? | Pick from the library, optional | Preferences Claude tries to keep |
| 11 | Anything to focus on? | Up to two: chest, back, shoulders, arms, glutes, legs, core | Extra volume for those areas |
| 12 | Do you want cardio too? | No cardio, a short finish at the end of some sessions, or easy sessions on free days | Cardio slots |
| 13 | Weights in pounds or kilograms? | lb or kg | Display only; saved to the account |
| 14 | Anything else your coach should know? | Free text, optional | Passed to Claude as written |

**Built.** `src/Quiz/Questions.php` defines the questions and their answer vocabularies (enums
in `src/Quiz/`); the app draws its screens from `GET /api/quiz`.

- **Saving.** Each screen saves its answer when you move on, back or forward. `PUT /api/quiz`
  takes any subset (`null` clears one) and saves all of it or none: a refused answer comes back
  as a plain message for that question. Lists are tidied (no repeats, in the order shown) and
  free text is trimmed. Reopening the quiz picks up after the last answer.
- **Read again, not trusted.** Saved answers are checked again whenever they are read. If a
  question or the library changes, an answer that no longer fits is dropped and asked again, and
  an exercise that left the list drops out of its list.
- **Units** are saved on the account (`users.units`), not with the answers.
- **Time zone.** On sign-in the app sends the browser's time zone (`PUT /api/account`) when it
  differs from the account's.
- **Where you train** fills in the equipment list: a commercial gym ticks everything; a home gym
  ticks barbell, plates, dumbbells, kettlebells, rack, flat and adjustable benches, pull-up bar,
  box and bands; minimal equipment ticks bands and a pull-up bar. The checklist offers the 31
  kinds of equipment the programmable exercises use, and a test keeps the two in step.
- **The exercise pickers** (questions 9 and 10) offer programmable exercises only, and only
  those the person can do with their equipment. An exercise cannot be on both lists. Up to 30
  exclusions and 10 favourites.
- **Required:** goal, experience, days, session length, where you train, equipment, cardio and
  units. The rest can be skipped. Free text is capped at 500 characters for the limitations note
  and 1,000 for question 14.
- **Answers that clash** (December 2026, after the first live program). Fewer days picked than
  days trained is refused, and so are easy cardio sessions when every picked day already has
  training. An earlier answer that makes a later one clash (training more days, say) is saved,
  and the quiz sends the person back to the later question; no program is made until it fits.
  Changed because the first live program put a cardio session on Sunday for someone who had
  picked Monday to Friday, and gave them six days when they had asked for four.

## What a program is

A program is a **template plus a schedule**, not four copies of every week.

- **Sessions** (A, B, C, ...): one per training day per week. Each has a name ("Upper A"),
  a focus, and an ordered list of **slots**.
- **Slots:** one exercise each, with sets, a rep range (or a time range), an effort target
  (reps in reserve), rest, an optional coaching note, and an optional superset group. **Each slot
  has a permanent id.** In step 2, logs attach to slot ids; in step 3, edits change a slot and
  keep its id where the intent continues.
- **Weeks:** code builds the four weeks from the sessions using a scheme chosen by experience,
  for example:

  | Experience | Week 1 | Week 2 | Week 3 | Week 4 |
  |---|---|---|---|---|
  | Under 6 months | Learn the movements, 3 reps in reserve | Build, 2 in reserve | Build, 2 in reserve | Push a little, 1 in reserve |
  | 6 months or more | Calibrate, 3 in reserve | Build, 2 in reserve | Push, 1 in reserve | Lighter week: two thirds of the sets, 3 in reserve |

  A slot's own effort target still applies when it is easier than the week's: an exercise written
  at 2 in reserve stays at 2 in week 3, never 1.

  Week 1 is calibration in every scheme: the user picks weights that leave the target reps in
  reserve. Step 2 records them; step 3 progresses from them.
- **Schedule:** code assigns sessions to the user's chosen days, spreading them so the same
  muscles are not trained on back-to-back days where it can avoid it.

Claude does not write week numbers, dates, or loads in step 1. It writes the sessions and slots,
a short rationale, and a one-line reason for each exercise choice.

## How a program gets made

```
answers ─► code picks the candidate exercises ─► Claude writes sessions and slots
        ─► code validates ─► (one repair round if needed) ─► saved as a draft
```

1. **Candidates (code).** From the library: exercises marked *programmable*, whose equipment the
   user has, minus the user's exclusions. This list goes in the prompt, so Claude can only choose
   real exercises the user can do.
2. **Generate (Claude).** One request to `claude-opus-5-5` with:
   - effort `high` (rare and important, so it is worth the extra thought); `thinking` is left out,
     which on this model means adaptive thinking;
   - structured output (`output_config.format`), a JSON schema for sessions, slots, rationale,
     and reasons;
   - the system prompt and candidate list first, marked for prompt caching, then the answers;
   - streaming, so a long response cannot time out the HTTP call;
   - server-side refusal fallbacks turned on (the recommended default; a fitness program should
     never trigger one, but if it does the request still completes).
3. **Validate (code).** Every rule below. If anything fails, the errors go back to Claude in the
   same conversation and it returns a corrected program. One repair round at most.
4. **Save.** The draft is stored with the answers it was made from, the prompt version, and the
   call log. If validation still fails, the draft is marked failed, the user sees "We could not
   make a program from these answers. Try again, or change an answer.", and the errors are logged.

**Revisions** use the same steps. Claude gets the current draft plus the user's note, and must
keep unchanged slots as they are.

**Long requests on shared hosting.** Generation may take longer than SiteGround lets a web
request run. The `POST` saves a *generating* program and returns at once; the work continues
after the response is sent (`Response::then()`), and the app polls until the program is ready or
failed.

Tested on dev on 2026-12-18 with a temporary probe, since removed: a request that slept for up
to 4 minutes after its response, writing a heartbeat every 10 seconds.

- **The work keeps running.** All 240 seconds of heartbeats were written, long after the client
  had gone, and a database query at the end worked on a connection that had been idle the whole
  time. No cron fallback is needed.
- **PHP runs as an Apache module** (`apache2handler`, PHP 8.4), not PHP-FPM, so
  `fastcgi_finish_request()` does not exist. `max_execution_time` is 120 seconds;
  `set_time_limit(0)` lifts it for the work.
- **The response did not end until the work did.** Headers and body arrived in 0.3 seconds, but
  the connection stayed open, so a browser reading the body would have waited the full four
  minutes. Fixed: a response that carries after-work now sends `Content-Length` and
  `Connection: close`, turns off compression, and flushes PHP's output buffers. Confirmed on dev:
  the client finishes in 0.3 seconds, with or without compression requested, while the work runs
  its full 30 seconds.

### Validation rules (code)

- Exactly as many training sessions as the training days chosen. With easy cardio sessions
  asked for, 1 or 2 of them as well, never more than the picked days left without training; they
  hold only cardio exercises.
- Every exercise is in the candidate list. No exercise twice in one session. 2 to 10 exercises
  a session.
- Sets 1 to 6 per slot, minimum not above maximum. The target's unit comes from the exercise:
  reps 1 to 30; holds 10 to 180 seconds (cardio 30 to 3,600); carries and sprints 10 to 400
  metres. Rest 30 to 300 seconds. Effort target 0 to 4 reps in reserve, required for reps and
  left empty for cardio.
- Supersets: 2 or 3 exercises next to each other, labelled A to D.
- **Time fits.** Estimated session length is no more than the chosen length plus 10%. Estimate:
  5 minutes of warm-up, then for each slot: 1.5 minutes to set up, its sets (45 seconds each for
  reps, the target time for a timed set), and rest between sets. A superset rests once between
  rounds. (Constants tuned with the users in the checkpoint.)
- **Cardio** follows the answer: none means none; a finisher means one cardio exercise at the
  end of at least one training session; separate sessions mean none in training sessions.
- **Weekly volume.** Hard sets per muscle group per week stay inside a band by experience: under
  6 months 6 to 12, then 8 to 16, then over 2 years 10 to 20. See "Built" below for how sets are
  counted and how the lower limit scales. The lower limit applies to chest, back, shoulders,
  quadriceps, hamstrings and glutes; arms, calves and core have only the upper limit. A focus
  area may go 4 sets higher.
- **Big before small.** In a session, an isolation exercise never comes before a compound lift
  (squat, hinge, lunge, push or pull) that works the same muscle group, as its main or a
  secondary muscle: rows before curls, presses before raises, squats before leg extensions.
  Claude is also asked to put core work late, to keep exercises on the same equipment together
  where that does not break the order, and to pair supersets at one station. (Added December
  2026, from the owner's review of the first live program.)
- Text fields have length limits. Claude is asked for a rationale under 120 words; code allows
  up to 140.

## The exercise library

Done. `database/seed/exercises.json` holds 981 exercises, cleaned up from the first version's
1002 (`database/seed/README.md` lists every change). `bin/seed-exercises.php` loads it into the
`exercises` and `exercise_aliases` tables. It checks every row first, can be run again safely,
and runs on every deploy after migrations.

1. **Cleanup.** Duplicate pairs such as push-up / pushups merged (34 in all), wrong aliases fixed,
   missing levels filled, the Olympic lifts removed, `plyo_box` merged into `box`, wrong load
   types fixed, `mechanic` dropped in favour of `pattern`.
2. **Programmable set.** 178 well-known exercises that Claude may prescribe, 16 of them added so
   every kind of setup has enough choices. The rest stay in the library for search, logging an
   extra exercise and swaps. A smaller, familiar list makes better programs and a smaller prompt.
   The owner is reviewing the list.
3. **Cues** (still to do). Each programmable exercise gets two or three short form cues, written
   once by Claude in a single batch run, reviewed by a person, and stored in the seed file. The
   library's longer step-by-step instructions are shown under them where they exist.

**Licensing** (checked December 2026):
- *free-exercise-db* exercise data, instructions included, is public domain (the Unlicense), so
  the instructions can be shown. Its **images are not cleared**: the project itself says not to
  assume they are public domain. Step 1 shows no images and never hot-links them.
- *2024 Adult Compendium* rows carry only names and MET values, which step 1 does not use. Cite
  the Compendium if MET values are ever shown.

## Data

| Table | Holds |
|---|---|
| `exercises` | slug, name, category, pattern, primary muscle, secondary muscles, equipment (all required), load type, level, programmable flag, cues, instructions, source. Written only by the seeder |
| `exercise_aliases` | other names for an exercise |
| `quiz_answers` | the user's current answers (JSON, with a schema version) |
| `programs` | user, status (generating, draft, failed, active, archived), the answers it was made from, rationale, start date, the draft it revises, prompt version, error |
| `program_sessions` | program, code (A, B, ...), name, focus, position, weekday |
| `program_slots` | session, position, exercise, sets, rep or time range, effort target, rest, note, superset group, reason. The id is permanent |
| `ai_calls` | user, purpose, model, status, input / output / cache tokens, cost, duration, request id, stop reason, error |

Weeks are computed from the scheme and are not stored in step 1. They will be stored once step 3
starts editing individual weeks.

## Endpoints

| Method and path | Does |
|---|---|
| `GET /api/quiz` | The questions, plus the user's saved answers |
| `PUT /api/quiz` | Save answers (partial answers allowed, all validated) |
| `PUT /api/account` | Save the browser's time zone |
| `POST /api/programs` | Start making a draft from the current answers |
| `GET /api/programs/current` | The active program, or the newest draft, with sessions, slots, and the four weeks |
| `GET /api/programs/{id}` | One program (used while polling a generation) |
| `POST /api/programs/{id}/revise` | Make a revised draft from a note |
| `POST /api/programs/{id}/start` | Start a draft on a date |
| `GET /api/exercises/{slug}` | One exercise with its cues |

## Testing

- The Claude client sits behind an interface. Tests use a fake that returns recorded responses,
  so the suite never calls Claude and never costs money.
- Validation rules each have tests with small hand-written programs, including the failure path
  and the repair round.
- `bin/program.php --email=... --dry-run` prints the exact prompt, the candidate count, and a
  token count (the free token-counting endpoint) without generating.
- The first live generations happen on dev, with your go-ahead.

## Cost

Rough figures for one generation with Claude Opus 5.5 ($4 per million input tokens, $20 per
million output tokens): about 10,000 input tokens (instructions, about 200 candidate exercises,
answers) and 8,000 to 15,000 output tokens, thinking included. That is about **$0.20 to $0.35 per
program**, and the same again for each revision. A repair round adds up to one more. For two users
with a few revisions each, step 1 should cost a few dollars in total. The `ai_calls` table gives
the real numbers.

## Built

December 2026. What the code does where the plan above left a choice, and where it differs.

- **Volume is counted two ways (a change from the plan).** The upper limit counts *direct* sets
  only: exercises whose primary muscle is in the group. The lower limit counts direct sets plus
  half of each secondary set. The library lists secondary muscles generously (rows list the
  shoulders, presses list triceps and shoulders), so counting half sets against the upper limit
  rejected ordinary programs: a standard upper/lower split came to about 21 shoulder sets, though
  only 6 of them were direct.
- **The lower limit scales with time.** Short weeks cannot hold the full band, so the lower limit
  is multiplied by training minutes a week ÷ 180 (at most 1), rounded down to a half set. Three
  hours a week or more gets the full band. A group with no candidate exercise (because of
  equipment or exclusions) has no lower limit.
- **Muscle groups:** back is lats, middle back and traps; core is abdominals and lower back;
  arms are biceps and triceps; the legs focus means quadriceps, hamstrings and calves.
- **Days.** Nothing goes on a day the person did not pick (none picked means any day). Code
  picks training days from the picked days: all of them when the count matches, otherwise the
  set with the fewest back-to-back days, then the shortest run of days in a row (so four of
  Monday to Friday is Mon, Tue, Thu, Fri, not three in a row), then the widest spacing. Sessions
  are then put on days so that consecutive days share as few muscle groups as possible. Training
  sessions are lettered in day order (A, B, C).
- **Easy cardio sessions** go only on picked days without training: one or two, never more than
  there are such days. The app shows them as optional, without a letter, and says what the week
  holds ("4 training days, plus 1 optional easy cardio day"). Their screen has no week tabs and
  none of the lifting advice: they are the same every week.
- **Revisions are new drafts.** "Not quite" makes a new draft from the old one and the note; the
  old draft is archived once the new one is saved, and stays as it was if the revision fails.
  Slot ids are new in each draft. They are permanent from the moment a program is started.
- **Failures** the user sees, each with a next step:
  - too few exercises for the equipment and exclusions (fewer than 8 strength and core
    candidates): checked before any call, so it costs nothing;
  - the coach could not be reached;
  - it took too long (a program still generating after 15 minutes is marked failed);
  - anything else, including a refusal or a program still invalid after the repair round: "We
    could not make a program from these answers. Try again, or change an answer."
  - a failed revision: "We could not revise your program from that note. Try again, or say it
    differently."
- **Limits:** 8 generations and revisions a day per user. One at a time: a second request while
  one is generating returns the one in progress.
- **Start:** "Next week" starts on the coming Monday; "this week" on this week's Monday, so a
  program started midweek shows the days already gone. Starting archives the previous active
  program and any other drafts.
- **The prompt** is versioned (`Prompt::VERSION`) and stored on each program. The user's own
  words (the limitations note and other notes) go in tags, with `<` and `>` replaced, so they
  cannot close the tag. `bin/program.php --email=... --dry-run` prints it.

## Later steps

Ideas from the owner's review of the first live program (December 2026), for after step 1.

- **Weights set by the program.** Rather than a one-rep-max test before the program starts,
  week 1 already finds working weights: each set stops with 3 reps left in the tank. Step 2 logs
  the weight and reps; from them the program can estimate each lift's maximum (weight and reps,
  plus the reps left) and set the weight for each later week, at the percentage that suits the
  rep target, rounded to the person's plates. It gives the same result without a heavy single
  done alone, works for exercises a max test does not suit (raises, curls, machines), and needs
  no extra test day.
- **Grouping by equipment** beyond what the prompt already asks for, if programs still send the
  person back and forth across the gym.

## Decisions

Answered by the owner, December 2026.

1. **The quiz:** the 14 questions as written.
2. **The week-to-week scheme:** code picks it from experience, as in the table above.
3. **Start date:** next Monday by default, with "start this week" as the other choice.
4. **Images:** none in step 1. Cues and the public-domain instructions instead; images come later.
5. **The programmable list:** the owner reviews the drafted list before programs are generated
   from it.
