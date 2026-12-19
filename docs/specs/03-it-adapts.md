# Step 3: It adapts

**Status: draft, for the owner's review.** Written December 19, 2026, before the owner's first
week of training with gym mode. The open questions are at the end, under "Questions", each with
a suggestion. Building waits for the owner's answers, and for step 2's checkpoint (see question 1).

## Goal

The program keeps up with you. Code sets each exercise's weight and reps for next time from what
you actually lifted, so you never have to work out what to put on the bar. Once a week, a short
check-in tells the coach how the week went, and Claude makes a few small, named changes to the
program, each with a reason you can read and undo. A week you cannot train can be paused. If you
log your weight, your calorie target follows the trend.

**Checkpoint** (from `docs/PRINCIPLES.md`): both users run a full block, four weeks, with it.
Each answers:
- *Were the weights it set about right?*
- *Did the weekly changes make sense, and did you keep them?*
- *Did it miss anything you would have changed yourself?*

Step 4, the coach, starts once the answers are mostly "yes, yes, no".

## In and out

| In step 3 | Not in step 3 |
|---|---|
| Next time's weight and reps, set by code from your logs | Percentages of a tested one-rep max; a max-test day |
| Why each weight was chosen, in one line | Charts and progress graphs |
| A weekly check-in: four short questions | Chat with the coach (step 4) |
| A weekly review by Claude: up to 3 small changes, each with a reason and Undo | Changing the program by hand, or "swap this" (step 4) |
| Pause a week | Moving single sessions to other days |
| Every change recorded; past weeks shown as they were | A new program written mid-block |
| Calorie targets that follow the weight trend, when you say yes | Changing your own typed-in macros |

## The flow

### 1. Weights set for you

From the second time you do an exercise, the gym screen fills in the weight and reps the program
set, not just last time's. Under the exercise's line, one line says why:

- "Up from 95 lb: last time's sets had reps to spare."
- "Same weight: aim for 9 this time."
- "Down to 90 lb: the last two times fell short of 8. Build back up from here."
- "Aim for 17: the next dumbbell up is too big a jump."
- "Same as before your week off."

The person can still change any number before logging, as now. Whatever they lift is what
counts: next time builds from the sets they logged, not from what was suggested.

The session screen shows the weight next to each exercise once it is known ("3 × 8–10 · 100 lb").
Only the next time is known: later weeks depend on how this one goes.

### 2. The weekly check-in

On the Monday of each week from week 2, a card at the top of Today asks about the week just gone:
"How was week 2? · about a minute". It is not the yellow card (that stays today's workout). It
stays until the week ends, and **Not this week** puts it away. Four questions, one screen:

1. **How did last week feel?** Too easy / About right / Tough but fine / Too much.
2. **Anything hurting?** No / Sore, but it eases / Pain in… (lower back, knees, shoulders,
   elbows, wrists, hips, neck, somewhere else). With pain, the screen says: "Stop anything that
   makes it worse. If it is sharp, or still there in a few days, see a doctor or physio."
3. **Your weight.** Only when none was logged in the last 7 days, filled in with the last one.
   Optional.
4. **Anything else your coach should know?** Optional, up to 300 characters.

**Send** needs a signal: the coach reads it. The app says so when there is none, and keeps the
answers until there is.

### 3. The weekly review

Sending the check-in starts the review. "Your coach is reading your week…" shows while it runs,
usually under a minute; the app can be left and the review finishes anyway.

Then Today shows **Week 3 from your coach**: two to four sentences on the week, and the changes,
each in plain words with its reason and **Undo**:

> **Incline dumbbell press → Machine chest press**
> Your shoulder was sore after both pressing days. The machine keeps the path fixed while it
> settles.

> **Leg curl: 3 sets → 4**
> Every set hit the top of the range with reps to spare, and hamstrings are your lowest-volume
> group.

Or: "No changes this week. Keep going." That is the usual answer: most weeks need none.

Changed exercises show a small "Changed in week 3" line on the session screen, which opens the
reason. The program's week line sheet lists the week's changes.

### 4. Pause a week

On the home screen's week sheet, next to "Missed a day?", and on the check-in: **Pause a week**,
for illness, travel or a busy week.

- **This week** is offered only while nothing of this week is logged; otherwise **Next week**.
- The paused week has no sessions. Today says "Paused this week. Week 3 starts Monday, Jan 11."
- Every week after it moves one week later. Nothing logged moves.
- **Undo** until the paused week has started.
- The first time each exercise comes back after a pause, its weight stays where it was.

### 5. Your calorie target

When the check-in has enough weights to see a trend, and the person's goal is to lose or gain,
the review's card can end with one line from code, never from Claude:

> Your weight is down about 0.2 lb a week; the plan is 1 lb. Lower your daily target by 100
> kcal, to 1,880? **Yes** / **Not now**

The rules are under "Calorie targets from the weight trend".

## Next time's weight (the rules)

Code, in `src/Progress/`, tested with worked examples like the targets. Claude is not involved:
the weight for a number of reps has a right answer, near enough.

**What each set tells.** The last set of an exercise asks how many reps were left (step 2). Its
reps plus the reps left are the **reps in hand** at that weight: "10, with 3 left" is 13 in hand.
"4+" counts as 4, and an all-out set as 0 left. From the weight and the reps in hand, code
estimates the most the person could lift once:

  strength = weight × (1 + reps in hand ÷ 30)

and from that, the reps in hand at any other weight:

  reps in hand at a weight = 30 × (strength ÷ that weight − 1)

The **aim** at a weight is its reps in hand less next time's reps left (the effort of the week the
next session falls in, as the program screens show it), rounded down.

**Choosing the weight.** Weights move in steps from the weight last used, so a gym with odd
weights still works (52.5 lb dumbbells go to 57.5):

| Equipment | Step (lb) | Step (kg) |
|---|---|---|
| Barbell, trap bar (the total) | 5 | 2.5 |
| Smith machine (the plates added) | 5 | 2.5 |
| Dumbbells (one dumbbell) | 5 | 2 |
| Kettlebells | 5 | 4 |
| Cables and machines | 10 | 5 |
| Carries (each hand) | 5 | 2 |

1. **The aim at the same weight is in the range:** keep the weight, aim for that many reps.
2. **Above the range:** go up to the heaviest weight, in whole steps, whose aim is still in the
   range; at most 10 % heavier, or one step where a single step is more than 10 %. If no step up
   keeps the aim in the range, keep the weight and aim above the range ("Aim for 17").
3. **Below the range, the first time:** keep the weight, aim for the bottom of the range.
4. **Below the range twice running:** go down to the heaviest weight whose aim reaches the bottom
   of the range, and tell the weekly review.
5. **The lighter week** keeps the weight and aims for the bottom of the range.
6. **After a pause,** the weight stays and the aim is the bottom of the range.

**A worked example.** Barbell bench press, 3 × 8–10, in lb, intermediate.

| Week | Effort | Set by code | Logged | Reps in hand | Strength |
|---|---|---|---|---|---|
| 1 | 3 left | (you pick) | 95 × 10, 10, 10, 3 left | 13 | 136 |
| 2 | 2 left | 100 × 8: at 95 the aim is 11, above the range; at 100 it is 8; at 105 it would be 6 | 100 × 9, 9, 8, 2 left | 10 | 133 |
| 3 | 1 left | 100 × 9: the aim at 100 is 9; at 105 it would be 7 | 100 × 10, 9, 9, 1 left | 10 | 133 |
| 4 | 3 left, lighter | 100 × 8: the lighter week keeps the weight | | | |

**Other kinds of exercise:**
- **Bodyweight:** the aim is reps in hand less the effort, above the range if need be. Two
  times running above the range is "ready for a harder version", for the weekly review.
- **Bands:** above the range, the next band up (light, medium, heavy, extra heavy), aiming for the
  bottom of the range; at extra heavy, the same flag.
- **Assisted:** above the range, one step less help, aiming for the bottom of the range.
- **Holds, carries' distance and cardio** keep step 2's targets; the review can change them.

**Where it comes from.** The slot's last finished workout; for a slot new to this exercise (a
swap, or a new program), the same exercise's last time elsewhere, as "last time" does now. An
exercise never done gets step 2's "Pick a weight you could lift for 2 more reps".

**Worked out, not stored.** Next time's numbers are worked out from the logs whenever the gym data
is fetched, and sent with it (`next`, by slot: the weight, the aim and the line that says why).
They are on the phone for the gym with no signal. If the phone holds newer sets for a slot than
the server has seen, the gym screen falls back to last time, as now.

**Run it again** carries on from the last block: week 1 of the copy is a lighter start from where
you left off (its effort, 3 left, gives a slightly lighter weight), not a new search for weights.
Its week note says so.

## The weekly review (Claude)

**Rules in code, judgment in Claude.** Code works out every fact about the week; Claude reads
them with the check-in and decides what, if anything, to change.

**What code sends** (one request, `claude-opus-5-5`, effort `high`, structured output, streaming,
refusal fallbacks, the instructions and program first and cached):
- the person: goal, experience, days, session length, the quiz's limitations;
- the check-in's answers, the person's own words in tags as in the program prompt;
- the program: sessions and slots with their ids, exercises, sets, ranges, effort, rest, notes
  and supersets, as this week runs them;
- the week just gone: each session done or not, the day and how long it took against the
  estimate; each exercise's sets (weight × reps, reps left), exercises skipped, and the "How did
  it go?" notes;
- code's flags: below the range twice; above the range with no step up that fits; ready for a
  harder version; skipped twice running; sessions running more than 10 % over their time;
- next time's weights as code set them;
- the candidate exercises for a swap (the same list as program generation, from the current
  equipment and exclusions);
- the last three reviews' summaries and changes, so it does not undo itself week to week;
- the coming week: its label and effort.

**What Claude answers:** a summary for the person, under 80 words, and up to 3 changes, each one
of these, with a reason under 30 words:

| Change | What it does |
|---|---|
| `swap` | Another exercise in the same slot. The slot keeps its id, so its history stays with it |
| `sets` | One set more or fewer |
| `reps` | A new rep (or time) range |
| `rest` | A new rest time |
| `note` | A new coaching note, or none |
| `ease_off` | Code takes about 10 % off next time's weight (in whole steps), until the reps are back in the range |

**What code checks** before anything is saved:
- the slots are in this program; no slot changed twice; at most 3 changes;
- a swapped-in exercise is a candidate, not already in that session, and the same sort of
  exercise as the slot (a core wake-up stays a core wake-up; a cardio slot stays cardio);
- the step 1 limits on sets, ranges and rest;
- the program with the changes still passes step 1's rules: weekly volume per muscle group,
  sessions that fit their time, big before small, supersets.

Problems go back to Claude once, with the list. If it is still wrong, nothing is saved, and the
card says: "Your coach could not finish this week's review. Your program carries on as it was.
Try again later." Code's weights carry on either way.

**When changes apply:** from the coming sessions, including this week's sessions not yet done.
Past weeks keep showing what they were.

**Limits:** one review a week; a failed one can be tried twice more. The check-in itself costs
nothing.

**The prompt** is versioned and stored with each review, like the program's.
`bin/review.php --email=... --dry-run` prints it and sends nothing; a subagent plays the coach
offline and `--check=reply.json` runs the checks on its answer. The owner runs the first live
review, by hand, on dev.

## Calorie targets from the weight trend

Code, in `src/Profile/Trend.php`, tested with worked examples. The food spec and the profile spec
left this for step 3.

- **The trend:** a straight line through the last 21 days' weights, from the profile, the food
  log and the check-in. It needs at least 6 weights over at least 14 days.
- **Only when it means something:** a goal to lose or gain weight, targets worked out by code
  (never the person's own numbers), food logged on at least 5 of the last 7 days, and those days
  averaging within 10 % of the calorie target. Days well over the target say so instead: "Your
  logged days averaged 2,350 kcal against 2,100. The target is fine: the days ran over."
- **The suggestion:**
  - losing or gaining at less than half the planned rate: 100 kcal further from maintenance;
  - losing faster than one and a half times the plan: 100 kcal back.
- **Limits:** at most 300 kcal from the worked-out target in all; never below resting calories;
  at most one change in 14 days. A new goal or pace in the profile starts again from zero.
- **The person decides** (question 8). A change is stored and the macros are worked out again
  from the new calories by the profile's rules: protein stays, fat and carbs follow.

## Data

Migration `0009_adapts.sql`. Additive only: nothing existing changes shape.

| Table | Holds |
|---|---|
| `program_pauses` | program, the Monday the pause starts, when it was made and undone |
| `checkins` | user, program, the week it is about, the answers (JSON), when it was sent |
| `reviews` | the check-in, status (running, done, failed), summary, prompt version, the call log, error |
| `program_edits` | program, slot, kind, the week it applies from, before and after (JSON), reason, source (the weekly review now; the coach in step 4), when it was undone |
| `target_adjustments` | user, the change in kcal, the date, the reason, whether the person said yes |

- **Weeks are still worked out.** A pause moves every later week by seven days. Workouts keep the
  week they were logged in, so nothing logged changes.
- **A slot row holds its current values.** Showing an earlier week undoes, in memory, the edits
  that came after it, so the program screens show each week as it ran (principle 6).
- **Undo** marks the edit undone and puts the slot back. Undoing a change no longer the latest on
  its slot is refused, with "Undo the later change first."

## Endpoints

| Method and path | Does |
|---|---|
| `GET /api/gym` | Gains `next`, by slot: the weight, the aim and why |
| `GET /api/programs/current` | Gains the pauses, the edits with their reasons, each week's slots as they ran, and this week's check-in and review if any |
| `POST /api/programs/{id}/pause` | `week`: "this" or "next" |
| `DELETE /api/programs/{id}/pause/{pause}` | Undo a pause that has not started |
| `POST /api/programs/{id}/checkins` | The answers; starts the review after the response is sent; answers 202 with the review |
| `GET /api/reviews/{id}` | The review, for polling |
| `POST /api/reviews/{id}/retry` | Try a failed review again |
| `POST /api/edits/{id}/undo` | Undo one change |
| `POST /api/targets/adjustments/{id}` | `yes` or `no` to a suggested calorie change |

Every write carries the CSRF token, checked once in `App::handle`. Every endpoint is tested
through `TestClient`.

## Testing

- **Next time's weight:** the worked example above, each rule (in range, above with a step, above
  with no step that fits, below once, below twice, the lighter week, after a pause), each kind of
  exercise, odd weights, both units, a weight logged in the other unit, a new slot falling back to
  the exercise's last time.
- **Weeks with pauses:** which week is today, in the person's time zone around midnight and the
  clock change (`FrozenClock`); a pause this week refused once something is logged.
- **The review:** with `FakeClaude` only. A good answer is saved with its changes; a bad one goes
  back once, then is saved if fixed; still bad, nothing is saved; a refusal, a timeout and a
  failed call each leave the program as it was. Each check above has its own failing case.
- **Edits:** a swap keeps the slot's id and its history; Undo; past weeks shown as they ran.
- **The trend:** worked examples for each rule and limit.
- **Offline:** the gym screen uses `next` with no signal (Playwright); the check-in waits for a
  signal and says so.
- **Never the live API.** Tests use `FakeClaude`; prompts are tried offline with `--dry-run`, a
  subagent and `--check`.

## Cost

Code's weights, pauses and trends cost nothing. The review is one call a week per person: about
6,000 tokens in (most of it cached after the first) and up to about 3,000 out with thinking, so
roughly 5 to 10 cents a review, or about 40 cents a month per person. `ai_calls` records the real
figure.

## Build order

Four batches. Each goes to the branch, then to dev with the owner's go-ahead:

1. **Weights from your logs** (code only): the rules and their tests, `next` in the gym data, the
   gym screen's numbers and its "why" line, the session screen's weights, Run it again carrying
   on.
2. **Pause a week, and the record of changes:** pauses, edits, past weeks as they ran, Undo.
3. **The check-in and the weekly review:** the questions, the prompt and its checks,
   `bin/review.php`, the review card, Claude's changes.
4. **Calorie targets from the weight trend.**

## Questions

Each has a suggestion; answer "go with your suggestions" or change any of them.

1. **When building starts.** The plan says step 3 starts after step 2's checkpoint: your two
   weeks, then the second user's. *Suggestion:* build batch 1 (code only, no Claude) once your
   first two weeks are done and what you found is fixed, so the second user's weeks and your third
   week get weights set for them; batches 2 to 4 after the second user's two weeks.
2. **How weights are set.** (a) From the reps in hand on the last set, as above: it uses the
   reps-left answer, and moves from week 1 to week 2 in one go. (b) Plain double progression:
   the same weight until every set reaches the top of the range, then one step up. Simpler, but
   it ignores the reps left, so week 1's light weights take longer to catch up. *Suggestion:* (a).
3. **Weight steps.** The table above, the same for everyone; any weight can still be typed.
   Or ask once, in the first check-in, for your gym's smallest dumbbell and machine jumps.
   *Suggestion:* the table, changed later if the checkpoint shows it is wrong.
4. **The coach's changes:** applied at once, each with Undo, or each waiting for **Keep** before
   it applies. *Suggestion:* applied at once with Undo: most weeks bring none, and a change
   waiting for a tap is a change usually never made.
5. **How many changes a week:** at most 3. *Suggestion:* 3.
6. **The check-in's questions:** the four above. *Suggestion:* these four; the week's logs say
   the rest.
7. **No check-in, no review.** A week with no check-in has no review; code's weights carry on.
   Or the review runs on the logs alone, at a cost each week. *Suggestion:* no check-in, no
   review.
8. **The calorie target:** suggested by code and changed only when you say yes, or changed by
   itself with a line saying so. *Suggestion:* only when you say yes.
9. **Pauses:** at most two in a block, or any number. *Suggestion:* at most two; a block paused
   more than that is better started again.
