# Step 2: Gym mode

**Status: approved, in progress.** Written December 2026, after the owner's review of step 1.
The owner answered the open questions on December 19, 2026; the answers are under "Decisions" at
the end. Batch 1, the server, is built; "Built" records where it differs from the plan.

## Goal

In the gym, the person opens Yoked, sees today's session, and logs every set with one hand and
a couple of taps. The weight and reps are already filled in. A rest timer runs between sets.
Nothing they log is ever lost, even with no signal. Week 1's logs give them their working
weights, and step 3 adjusts the program from those weights.

**Checkpoint:** the owner trains with it on dev for two weeks first. The second user joins when
the owner says it is ready, then trains with it for two weeks as well. Each answers three
questions:
- *Did it ever lose a set, count one twice, or get in your way?*
- *Was logging quicker than whatever you use now?*
- *What would you change?*

Step 3 starts once the answers are mostly "no, yes, not much".

## In and out

| In step 2 | Not in step 2 |
|---|---|
| Today: what is on today, and the rest of the week | Weights worked out by the program (step 3) |
| The gym screen: one exercise at a time, logging set by set | Changing the program: swaps, moving days (steps 3 and 4) |
| Weight and reps filled in from last time and the plan | Exercises the plan does not have |
| "Last time" and "Best yet" | Charts and progress graphs |
| A rest timer, including in supersets and cardio intervals | Notifications while the app is closed |
| Holds, carries and cardio timed in the app | Distance, pace or machine level for cardio |
| Works with no signal; a set is never lost or counted twice | A plate calculator |
| Finishing a workout, with a short note | The weekly check-in (step 3) |
| Past workouts and each exercise's recent sets | Claude: step 2 makes no calls to Claude |

## The flow

### 1. Today

The home screen of a started program gets a **Today** card above the week:

- **A session today, not done yet:** "Today · Week 2", the session's name and focus, how long
  it takes and how many exercises it has, and **Start**. This card is the screen's one yellow
  item: a yellow fill with ink text, as `docs/DESIGN.md` allows for today's workout.
- **A workout in progress:** **Carry on**, with how far along it is ("3 of 6 exercises").
- **Done today:** a tick, the time it took and the sets done, then the next session ("Next:
  Lower B, Thursday").
- **A rest day:** "Rest day. Next: Lower B, Thursday."
- **Also this week:** this week's sessions not done yet, each with Start. Doing one today is
  fine (see "Which session is today").
- **Optional sessions** (easy cardio, the week 3 bonus) show with "Optional", and can be
  started the same way.
- **Before the start date:** "Your program starts Monday 5 January", with no Start.
- **After week 4:** "You have finished your 4 weeks", with two buttons. **Run it again** copies
  the program to start the next Monday, and your weights carry over. **Make a new program** goes
  to the quiz.

### 2. Before you start

**Start** opens the session as it looks now (the read-only session screen from step 1), with
two additions: "Warm up for about 5 minutes first: easy cardio, then a light set of your first
exercise", and a full-width **Start workout** button. Pressing that button starts the clock and
creates the workout.

In week 1 the screen also says: "Week 1 finds your weights. Start light. If a set leaves more
than 3 reps in the tank, add weight for the next one."

### 3. The gym screen

This follows the reference screen you chose: "Gym mode" on the "Chosen look" page of the design
canvas.

- **Header:** a back arrow, the session's name, "Week 2 · Thursday", and **Finish**. The back
  arrow goes to the session list; the workout stays open.
- **Progress bar:** one segment per exercise: done in ink, the current one in violet, the rest
  pale. Tapping it opens the exercise list, where you can go to any exercise or skip one.
- **The exercise:** "Exercise 3 of 6" and the name. Tapping the name shows the form cues and
  steps in a sheet, without leaving the workout.
- **Chips:** sets × target ("3 × 8–10 reps"), reps in reserve ("2 in reserve") and rest ("Rest
  2:00"). Below them, the coaching note if the slot has one.
- **Last time:** "Last time, Mon 5 Jan: 50 lb × 10, 10, 9".
- **The sets card:**
  - Sets already logged are rows: a tick, "Set 1", "55 lb × 10", and "Best yet" in yellow
    where it applies. Tap a row to change or remove it.
  - Below the rows comes the next set ("Set 3 · last set"), with a stepper for each number and
    a full-width **Log set 3** button. The steppers have big minus and plus buttons; tapping the
    number itself opens the keypad.
  - After the last planned set, a small "Add a set" link logs an extra set.
- **Up next:** the next two exercises.

**After the last set of an exercise**, the screen moves straight to the next exercise not yet
done, with the rest timer already running. You rest while you walk to the next station.

**Supersets** take turns by themselves. In superset A, set 1 of A1 is followed by set 1 of A2
with no rest. The rest comes after each round, then set 2 of A1. The screen says "Superset A ·
1 of 2".

**Timed sets** (planks, wall sits, cardio) have a big **Start** instead of steppers. It counts up
next to the target, and **Done** logs the time. You can also type the time and log it, for
example from the treadmill's display. Cardio intervals are timed sets with the rest timer
between rounds.

### 4. The rest timer

- It starts when a set is logged, at the slot's rest time. In a superset, it starts after the
  round's last exercise.
- It is the dark strip with yellow digits from the reference screen. It has **Skip** and **+30 s**.
- It counts from the time the set was logged, not from the last tick, so it is still right
  after the screen locks and wakes.
- At zero it says "Rest over" and stays until the next set. It beeps, and on Android it also
  vibrates. A switch on the strip turns the beep off on that phone.
- The screen stays on while a workout is open.

### 5. Finish

**Finish** works at any time. If sets are left, it asks first: "Finish now? 4 sets are not
logged."

The summary shows:
- how long the workout took;
- the sets done out of the sets planned;
- any exercises skipped;
- up to three bests (a yellow mark, matching the badge).

An optional "How did it go?" field holds up to 500 characters; step 3's weekly review will read
it. **Done** returns to Today.

A workout left open, because the phone died or you forgot, is finished by itself 4 hours after
its last logged set, with what was logged.

### 6. Afterwards

- **The week view** ticks the sessions done, with the day they were done. A session from a past
  week that was never done says "Not done", in grey. No red: it is not an error.
- **A done session** opens its log. A set can still be changed or removed there, for fixing a
  typo.
- **The exercise screen** gains a "Your sets" card: the last five times you did it, newest
  first, and your best.

## Which session is today

- The program's weeks run Monday to Sunday from the start date, in the account's time zone.
- A session can be done on any day of its own week. If it is done on a different day, it still
  counts for its week, and the log keeps the date it was done.
- Each session is done once a week. Starting it again opens the same workout.
- The bonus session belongs to week 3 only. Easy cardio sessions can be done any week.
- A week's sessions not done by Sunday night are "not done". The program does not move. A
  "pause a week" edit fits step 3.

## Logging each kind of exercise

What the set asks for comes from the exercise's load type, and what it says comes from its
equipment. Counts are of the 178 exercises a program can use.

| Kind | How many | Asks for | Notes |
|---|---|---|---|
| Barbell, trap bar, Smith machine | 27 | Weight, reps | Barbell and trap bar: the total, bar included. Smith machine: the plates added |
| Dumbbells, kettlebells | 40 | Weight, reps | "Weight per dumbbell": one dumbbell's weight |
| Cables and machines | 38 | Weight, reps | The number on the stack, or the plates loaded |
| Medicine ball | 2 | Weight, reps | The ball's weight |
| Bands | 11 | Band, reps | Light, medium, heavy or extra heavy. Needs a library change (below) |
| Bodyweight | 42 | Reps | Includes the ball leg curl once the library is fixed |
| Assisted | 2 | Assistance, reps | The machine's help in weight, or the band that helps; less help is progress |
| Holds | 3 | Seconds | Plank, side plank, wall sit |
| Carries | 2 | Weight per hand, metres | Farmer and suitcase carries |
| Cardio | 11 | Time | Each interval round is a set |

**Reps left.** The last set of each exercise also asks how many more reps you could have done:
a row of small buttons (0, 1, 2, 3, 4+), already set to this week's target. Other sets assume
the target.

**Limits** (the app checks them, and the server checks them again):
- weight from 0 to 1,500 lb or 700 kg, with at most two decimals;
- reps 0 to 100;
- holds up to 10 minutes;
- cardio up to 3 hours;
- carries up to 1,000 metres.

The stepper moves weight by 5 lb or 2.5 kg, and holds and cardio by 5 seconds or 1 minute. Any
other value can be typed.

**Units.** Weights are shown in the account's unit (quiz question 13). A logged weight is kept
exactly as it was entered, with its unit. If the account's unit changes later, old logs are
shown converted, rounded to 0.5 lb or 0.25 kg.

## Filling in the numbers

The aim is that most sets are logged with one tap on **Log set**.

- **Weight:**
  1. The weight this slot was last logged with: the same set number if it exists, otherwise the
     last set.
  2. Otherwise, the last weight logged for this exercise anywhere, such as an earlier program.
  3. Otherwise empty, with "Pick a weight you could lift for 2 more reps" (this week's reps in
     reserve). **Log** stays off until a weight is entered.
- **Reps:** last time's reps for this set at this slot, otherwise the top of the target range.
- **Within a workout,** each new set starts from the set you just logged.
- **Holds and cardio:** this week's target time.
- **"Last time"** comes from this slot. If there is nothing there, it comes from this exercise
  in an earlier program, and says so.
- **"Best yet"** marks a set that no earlier set of the same exercise matches or beats on both
  counts: more weight for at least as many reps, or more reps with at least as much weight. For
  bodyweight it is more reps; for holds, longer; for assisted exercises, less help for at least
  as many reps. It is never shown the first time you do an exercise.
- **Range hint.** After a set, one line under the steppers, from a rule in code:
  - two or more reps above the range: "That was light: add weight for the next set";
  - below the range: "Below the range: take a little off, or keep it and aim for 8".

  It changes nothing by itself.

## Never losing a set

The rule from `docs/PRINCIPLES.md` is that the gym screen never loses a set. The design:

1. **The phone first.** Logging writes the set to the phone's storage (IndexedDB) before
   anything else, and shows it as logged at once. Sending it to the server happens in the
   background and never holds up the screen.
2. **Ids made on the phone.** Every workout and set gets an id (a UUID) on the phone, and the
   server stores it. Sending the same change twice changes nothing, so the app can retry as
   often as it needs to.
3. **A queue of changes,** sent oldest first in one request (`POST /api/sync`). There are four
   kinds: start a workout, log or change a set, remove a set, finish a workout. The app sends:
   - after each change;
   - every 30 seconds while anything is waiting;
   - when the connection comes back;
   - when the app opens.
4. **Newer wins.** Each change carries the time it was made on the phone. An older change never
   overwrites a newer one, and a removed set stays removed.
5. **What the gym needs is on the phone.** Whenever the app opens with a connection, it fetches
   the current week (`GET /api/gym`) and keeps it: the targets, last time, bests, and any open
   workout. With no signal, it uses that copy. "Last time" includes sets logged on the phone
   that have not been sent yet.
6. **The app opens with no signal.** A service worker keeps the app's own files on the phone.
   - It is served through PHP at `/sw`, marked never to be cached, because the host caches
     `.js` files for a year (see `CLAUDE.md`). The name has no `.js`, so the host's nginx never
     takes it (see "Built").
   - `index.html` is fetched fresh when there is a connection and comes from the phone when
     there is not. The other files have content-hashed names, so they are kept as they are.
   - A new version of the app takes over the next time the app opens, never in the middle of a
     workout.
7. **Quiet about saving.** When everything is sent, the header shows nothing. While something
   waits, it shows a small cloud and "2 sets saved on this phone". Only after a day of failed
   attempts does it show a plain message saying what to do.
8. **Signing out and signing in.**
   - Signing out with unsent changes asks first.
   - "Keep me signed in" lasts 60 days. If the sign-in has expired, unsent changes wait for the
     next sign-in to the same account, and are never sent as another account.
9. **A refused change** should not happen, because the app checks the same limits as the
   server. If one does, it is kept on the phone and shown on its workout with the reason, and
   the server logs it.
10. **Storage that lasts.** The app asks the browser to keep its storage. On an iPhone, Safari
    may clear the data of a site that has not been opened for seven days unless it is on the
    home screen, so the app suggests adding Yoked to the home screen the first time a workout
    starts.

## Data

Migration `0006_workouts.sql` adds two tables. Nothing existing changes.

| Table | Holds |
|---|---|
| `workouts` | user, program, session, week, the phone's id, the date it was done (local), started and finished times, open or finished, the note, and when it last changed on the phone. Normally one per session per week (see "Built") |
| `workout_sets` | workout, slot, exercise, set number, the phone's id, then whichever of these the exercise asks for: weight and its unit, band, reps, seconds, metres, reps left. Also when it was logged, when it last changed on the phone, and when it was removed |

- **Sets point at slots.** A set refers to its slot's permanent id, as `docs/PRINCIPLES.md`
  requires. It also stores the exercise, so "last time" and bests can follow an exercise from
  one program to the next.
- **Slots are never deleted.** A program that is replaced is archived, never deleted, so a
  slot's logs keep their link to it.
- **A removed set** keeps its row, marked removed. That way a late change from another phone
  cannot bring it back.
- **Weeks are still worked out, not stored.** A workout records which week it belongs to.

## Endpoints

| Method and path | Does |
|---|---|
| `GET /api/gym` | The current week of the active program: today's date, each session's state (to do, open, done, not done), and for every slot this week the targets, last time and best. Also any open workout, with its sets |
| `POST /api/sync` | Applies queued changes in order and returns each one's result. Every change is checked: the slot must be in the person's own program and in that workout's session, and the numbers must be within the limits |
| `GET /api/workouts/{id}` | One workout with its sets, for the summary and past workouts |
| `GET /api/exercises/{slug}/history` | Your recent sets of one exercise |
| `POST /api/programs/{id}/repeat` | Run a finished program again: a copy, with new slot ids, starting this week or next (see "Built") |
| `GET /sw` | The service worker, through PHP, never cached (see "Built") |

`GET /api/programs/current` also gains, for each session in each week, whether it was done and
on which day.

Every write carries the CSRF token, checked once in `App::handle`. The app already fetches a
fresh token and tries again when one has expired. Sync is rate limited per account.

## Library changes

The seed file needs two fixes before logging can work:

- **A `band` load type** for the 11 exercises where a band is the resistance:
  - the nine marked "weight" today: band curl, band good morning, band pushdown, band row,
    cross over with bands, external rotation with band, lateral raise with bands, seated band
    hamstring curl, and shoulder press with bands;
  - the two marked "bodyweight": band pull-apart and monster walk.

  These ask which band instead of a weight.
- **The band-assisted pull-up** becomes `assisted`, with a band instead of a weight as its help.
- **The ball leg curl** is marked "weight" but takes none: it becomes `bodyweight`.

The library's README records the changes, as before.

## Testing

**Server**, through `TestClient`:
- sending the same change twice gives one set;
- an older change arriving after a newer one is ignored;
- a removed set stays removed when a late change for it arrives;
- another user's slot or workout is refused;
- each kind of exercise accepts only its own fields, within the limits;
- week and date rules hold in the person's time zone around midnight and the clock change, using
  `FrozenClock`;
- the choices for pre-filled numbers, last time and bests are tested;
- an open workout finishes by itself after 4 hours.

**Offline, end to end**, with Playwright against the local server: with the network off, log
sets and reload the app, then turn the network back on and check every set is in the database
exactly once. The same test runs with an expired sign-in and with two tabs open. These tests
run locally and in CI.

**Claude:** none. Step 2 makes no calls to Claude, and the tests never need `FakeClaude`.

## Cost

Nothing. Step 2 makes no calls to Claude.

## Build order

Three batches. Each goes to the branch, then to dev with your go-ahead:

1. **Server:** the tables, sync, the gym data, the library change, and their tests.
2. **The screens, online first:**
   - Today;
   - the session before you start;
   - the gym screen with the rest timer;
   - finishing a workout;
   - past workouts and exercise history;
   - "Run it again" at the end of the 4 weeks.
3. **No signal:**
   - the phone's storage and the queue;
   - the service worker;
   - the offline tests.

After the third batch, the owner trains with it on dev.

## Decisions

Answered by the owner, December 19, 2026: the suggestion on every question.

1. **Reps left:** asked on the last set of each exercise only, already set to the target.
2. **How weights are counted:** barbells and the trap bar as the total, bar included; dumbbells
   and kettlebells as one dumbbell's weight; the Smith machine as the plates added. The screen
   says which, next to the number.
3. **Bands:** light, medium, heavy, extra heavy.
4. **The end of a rest:** a beep, with a switch to turn it off, and a vibration on Android. The
   screen stays on during a workout. The owner trains with an Android phone and the second user
   with an iPhone, so both are tested.
5. **Missed sessions:** the program keeps to the calendar; "pause a week" comes with step 3.
6. **The end of the 4 weeks:** both "Run it again" and "Make a new program" are offered.
7. **How you log now:** nothing named.

**Decided already:** the owner tests alone on dev first. Production needs its one-time setup
(`docs/DEPLOY.md`, which includes retiring the old app) before the second user joins.

## Built

Batch 1, the server, December 2026. What the code does where the plan above left a choice, and
where it differs.

- **What each exercise records** is decided by its load type, category and equipment
  (`src/Workouts/SetKind.php`): weight and reps, band and reps, reps, assistance (a weight, or a
  band) and reps, a hold in seconds, cardio in seconds, or a carry's weight and metres. A test
  checks the counts in the table under "Logging each kind of exercise" against the library.
- **Weights** can be any value up to the limit with at most two decimals, not only quarters,
  so a weight is kept exactly as it was entered.
- **Two workouts for one session and week can exist.** If two phones start the same session
  while offline, both workouts are kept, so neither phone's sets are lost. The program's week
  shows the open one, or else the latest. Normally the app opens the existing workout instead.
- **The date is not checked against the week.** A workout's date can fall outside the week it
  names. Refusing it would refuse every set logged in it.
- **A removed set stays removed,** even when a later edit of it arrives from another phone.
- **Phone clocks.** A change dated later than the server's clock is stored at the server's time,
  so a phone whose clock runs fast cannot lock out the changes that follow.
- **Each change is answered on its own:** saved or refused, with a plain reason. A refused change
  does not stop the ones after it. Sending a saved change again answers "saved" and changes
  nothing. At most 200 changes a request; 1,200 requests an hour per account.
- **Open workouts finish by themselves** 4 hours after their last change, checked when the gym
  data or the program is fetched. The finish time is the last set's (the start, with no sets).
  A set that arrives later, from a phone that was offline, moves the finish time to it. Finishing
  it on the phone replaces the guess and saves the note.
- **"Last time"** comes from finished workouts only: the newest one with this slot, or else the
  newest with the same exercise in another slot or program. The gym data says which.
- **"Best yet":** a set is a best when no earlier set of the same exercise matches or beats it
  on every count: weight (compared in kg) and reps; band and reps; less help and reps; seconds;
  weight and metres. The first set ever, a set of 0 reps, and cardio are never bests. The gym
  data sends each exercise's bests so far, the sets nothing else beats, so the phone can tell
  with no signal. The app's copy of the rule must match `src/Workouts/Best.php`.
- **`GET /api/gym`** returns today's date and the week, the units, the active program (the same
  as `programs/current`), any open workouts with their sets, and three lookups: the program's
  exercises by slug (name, what they record, what the weight means, cues, instructions), last
  time by slot, and bests by exercise. Each session's state (to do, open, done, not done) is
  worked out on the phone from the program's days and today's date, so it stays right offline.
- **`GET /api/exercises/{slug}/history`** returns the last 5 workouts with the exercise, newest
  first, and the best set.
- **The library change:** a new load type `band` (25 exercises, 11 of them programmable), and
  `assisted` now covers the band-assisted pull-up. The seed file checks that a band exercise
  lists a band, and an assisted one a machine or a band. The ball leg curl is bodyweight.

Batch 2, the screens, December 2026. Checked in a browser at phone sizes (390 and 320 pixels
wide) against a local server; the beep, the vibration and keeping the screen on need a real
phone.

- **The app's code** is in `app/src/gym/`: the rules (`rules.ts`, the app's copy of the
  server's checks, "best yet", the plan of a session's sets, superset turns and the numbers
  filled in), the store of the gym data and the changes waiting to be sent (`store.ts`), Today,
  the gym screen with its sheets, the rest strip, the fields, and the exercise's history. Helpers
  shared with the program screens are in `app/src/lib.ts`.
- **Changes are sent as they happen,** in batches of up to 200. If sending fails, the app tries
  again every 30 seconds and when the phone comes back online, and keeps showing what was logged.
  Until batch 3 the waiting changes are kept in memory only: closing the app before they are
  sent loses them.
- **Today's yellow:** the week's row for today has a tint and a "Today" label, not a yellow
  badge, so the Today card stays the screen's one yellow item.
- **Today:** a workout in progress says how many exercises are done and how many sets are
  logged ("2 of 6 exercises · 9 sets logged"). "Next:" gives the date when the next session is in
  the following week ("Monday, Dec 21"), so it is not read as this week's Monday.
- **Run it again** asks "This week" or "Next week", as starting a program does, instead of always
  the next Monday. It is offered once the four weeks are over (the server refuses it before).
  The copy has the same sessions and slots with new ids, and the old program is archived. The
  weights carry over because "last time" falls back to the same exercise in an earlier program.
- **The chips** say "2 in the tank", the words of the program screens, not "2 in reserve".
  An exercise of one set (a walk) has no rest chip and no "last set".
- **The back arrow** on the gym screen goes to Today, whose card says **Carry on**.
- **Reps left** is asked on an exercise's last planned set, for exercises counted in reps, when
  the week has a target; it starts at the target.
- **The range hint** shows for targets in reps only. For bands it says to try a heavier band; for
  assisted exercises, to take less help.
- **"Best yet" on an exercise's last set** shows in the summary and the log: the screen has
  already moved to the next exercise.
- **Skipping** an exercise is kept on the phone, not sent: the summary lists as skipped any
  exercise with no sets. The progress bar shows a skipped exercise dashed. The rest strip and the
  skips are not kept if the page is reloaded; the sets are.
- **A past workout** opens its log from the week. Its note can be changed there with **Save
  note**, and a set fixed or removed.
- **The narrowest phones** (320 pixels wide) get the weight and reps steppers one above the
  other, so a number like 135 is never cut off; the rest strip drops its clock icon there.
- **`POST /api/programs/{id}/repeat`** takes `week` ("this" or "next") and answers 201 with the
  new program; 400 before the four weeks are over or for a program that is not active, and 404
  for someone else's.

Batch 3, working with no signal, December 2026. Checked by the offline tests below and in a
browser against a local server; adding Yoked to a home screen and airplane mode need a real phone.

- **The service worker is at `/sw`, not `/sw.js`.** The host's nginx serves anything ending in
  `.js` from disk with a year's cache before Apache sees the request, whatever `.htaccess` says.
  `.htaccess` sends `/sw` to the front controller, and `src/Routes/OfflineRoutes.php` answers it
  with `Cache-Control: no-store`. It is made from `src/Offline/service-worker.js`: PHP fills in
  the files the built `index.html` names (the page, the script, the styles, the icons, the
  manifest) and a version from the page's hash, so every deploy is a new worker. With no build it
  answers 404. Only the built app registers it; `npm run dev` does not.
- **What the worker keeps:** the page, fetched fresh when there is a signal and taken from the
  phone when there is not, or after 4 seconds of waiting; and the built files, which never change
  under their names. The page also hands it the fonts it loaded before the worker was running.
  It never touches `/api/`.
- **The app keeps a copy of every answer it fetches** (`app/src/storage.ts`, IndexedDB), per
  account. With no signal, or when the server takes more than 8 seconds, it uses the copy, so
  the program, Today, past workouts and exercise history all open offline. Signing out forgets the
  account's copies, but not its waiting changes.
- **A journal for the moment of a tap.** IndexedDB finishes writing a moment after the tap, and a
  reload in that moment lost the change in testing. So each change is first written to
  `localStorage`, which is immediate, and leaves it once IndexedDB has it. Opening the app moves
  anything left there into IndexedDB.
- **Tabs.** Two tabs of Yoked share what waits: a change in one tells the others to read storage
  again (`BroadcastChannel`), and sending holds a lock (Web Locks), so two tabs do not send the
  same changes at once. Each change has its own id, so sending one twice would change nothing.
- **Only for its own account.** What waits is kept with the account that made it. `POST
  /api/sync` takes `account`, and answers 409 if someone else is signed in. With 401 or 409 the
  app stops trying, and the status line says "2 sets saved on this phone. Sign in again to send
  them." with a **Sign in** button. Signing in to another account shows none of it; signing in to
  the same one sends it.
- **The status line** is on the gym screen and on the home screen, under the header. It counts
  sets ("2 sets", "1 set"), or says "Changes" for a finish or a note. After a day of failed
  attempts it says the changes are safe and to open Yoked where there is a signal.
- **Signing out with changes waiting asks first:** "2 sets on this phone have not been sent yet.
  If you sign out, they wait here and are sent the next time you sign in as …", with **Stay
  signed in** and **Sign out anyway**.
- **After signing in, the app opens at Today,** not at the address it was on: that could be a
  workout of the account that was signed in before.
- **A refused change** is kept (the last 50) and shown on its workout, as before, and the server
  now writes it to the PHP error log (`App::log()`, silent in tests).
- **Storage that lasts:** starting a workout asks the browser to keep the site's storage
  (`navigator.storage.persist()`). The hint to add Yoked to the home screen shows once, on the
  gym screen, on an iPhone in Safari outside the home screen app.
- **The phone's copy of a workout** wins over the server's while it has changes waiting, or when
  it changed after the gym data was fetched. Once fresh gym data arrives, workouts with nothing
  waiting are removed from the phone.
- **The offline tests** are in `app/e2e/offline.spec.ts`, run with `npm run e2e` in `app/`:
  - with the network off, log sets, reload, turn it back on: each set reaches the server once;
  - the same with two tabs open, each logging sets of the same workout;
  - with the sign-in expired: another account sees nothing, then the same account sends them.

  Playwright starts its own server on port 8091 with its own database (`yoked_e2e_test`, rebuilt
  by `tests/e2e/setup.php` on every run), against the built app. CI runs them in an `e2e` job.

### The preview on dev

Asked for by the owner, whose program started after batch 2 reached dev. It exists on dev only;
in production and in tests its routes answer 404 and the session says `qa: null`.

- **A card at the bottom of the home screen** ("Preview gym mode", dashed) opens a demo account
  with a copy of the person's program, already under way: **Week 2** (week 1 logged, the
  default), **Week 1** (nothing logged), or **Four weeks done** (every week logged, with Run it
  again). **Back to my account** returns; **Start the preview over** replaces everything in it.
- **The demo account** is the person's email with "+demo" (`sam+demo@example.com`), with their
  password, units, time zone and quiz answers, and "(demo)" after their name. It can be signed in
  to on another phone; there the way back is to sign out.
- **The sets for past weeks are made up** by `src/Qa/Demo.php`: plausible numbers for each kind
  of exercise that rise a step a week, logged through `Sync` like the phone's, so "last time" and
  "best yet" have something to show.
- **On a rest day,** the copy's days move round the week by the same number of days so that its
  first training day falls today, and the Today card has a session to show. The order of the
  days and the gaps between them are kept.
- **It is always a copy of the owner's program,** even when started over from inside the demo.
  Making the copy uses `Programs::copy()`, which Run it again uses too.
- `POST /api/qa/demo` takes `stage` (`week1`, `week2`, `finished`); `POST /api/qa/leave` goes
  back. Both answer `{user, csrf, qa}`. The routes are in `src/Routes/QaRoutes.php`, the card in
  `app/src/QaPreview.tsx`.

### The owner's review of the preview

The owner went through the preview and found the screens too noisy: notes and tips read once
stood in the way of the workout. They also asked why every set stops short of failure. Changed
after that review, December 2026; where it differs from the batch 2 notes above, this wins.

**Effort**

- **The last set of machine and cable work goes all out** (`src/Programs/Effort.php`), when all
  of these hold:
  - the goal is Build muscle or Tone up;
  - it is week 2 or later, and not the lighter week;
  - the exercise is strength work, not core, with a weight or assistance on a machine or a
    cable;
  - it uses no free weight (barbell, dumbbell, kettlebell, trap bar, Smith machine);
  - it is not a squat or a hinge, so the leg press, hack squat and hip thrust machines stay
    short.

  The week's target says so (`all_out` on each slot), and the gym screen labels that set "last
  set, all out" and does not ask how many reps were left after it. The other sets keep their
  target.
- **Free weights always stop at least 1 rep short**, whatever a slot says. The hardest week's
  floor stays 1, so all-out sets come only from the rule above, never from Claude's `rir`.
- **The prompt** asks Claude for the hardest week's effort, usually 1 or 2, and never to tell
  the person to go to failure, or how many reps to leave, in a note or a reason: code shows the
  effort for each set.
- **Plain words:** "Stop 2 reps short" and "All out" replace "in the tank" and "in reserve",
  on every screen and in the week notes (`WeekScheme`). The question after a set is "Reps you
  had left". Week 1's note leaves the reps to week 1's tip and the effort below it, which
  already say them: "Get the form right first." for beginners, "Settle into each exercise
  before the weeks build." for the rest.

**Quieter screens**

- **The week line:** "Week 2: Build" with its dates and an ⓘ replaces the note boxes on the
  session and home screens. It opens a sheet with the week's note, week 1's tip, what the effort
  words mean, and on the home screen what the week holds and "Missed a day?".
- **The session screen** starts with a warm-up row (see "The warm-up machine" below). Each exercise is a compact card: its name,
  sets and reps (with "per side" when its note says so), and the coach's reason, kept because it
  explains the choice and the order. Tapping the name opens a sheet with the note, the effort,
  the form cues and the steps, and a link to the exercise's own page.
- **The gym screen** leads with the exercise, one line of sets, reps, effort and rest, and last
  time, then the set. The form cues and the steps are behind **How to** (or a tap on the name),
  in the same sheet.
- **Optional sessions** say why in one muted line (an easy day, or the hardest week's bonus).
- **The week list** shows each session's length, not its focus, once the program has started.
- **No "Also this week"** on the home screen: it repeated the week list below it. Any session
  starts from the week list, where one from earlier in the week, not done, says "Not done yet"
  ("Not done" once its week is over). The owner chose this after seeing the round above.

### The warm-up machine

The owner asked, on December 20, for the warm-up to name a machine rather than say "easy
cardio". Code picks it (`src/Programs/WarmUp.php`), so a program already under way gets one with
no new program and no call to Claude:

- **From the person's own machines,** as ticked in the answers the program was made from:
  treadmill, upright or recumbent bike, rower, elliptical, stair climber.
- **A cardio day** warms up easy on the machine it uses. One with no machine (a run, ropes, a
  pool) gets a brisk walk.
- **A lifting day that is mostly legs** (at least two in three of the exercises that work one
  half, by main muscle; core and cardio count for neither) warms up on a bike, which loosens the
  knees and hips without impact: upright bike, recumbent bike, elliptical, rower, treadmill,
  stair climber, the first the person has.
- **Any other lifting day** warms up on the rower, which works the back and shoulders as well as
  the legs: rower, elliptical, treadmill, upright bike, recumbent bike, stair climber.
- **No machine at all:** "A brisk walk or marching on the spot".

Each session in the program carries it as `warm_up` (`{slug, name}`, or null for easy cardio
and with no machine). The row reads "Warm-up · Rowing Machine" and "5 min at an easy pace, then
a light set of your first exercise" ("then into the session" on a cardio day). The machine's
name opens the same sheet as an exercise, with how to set it up and use it; the gym data carries
the machines' steps, so the sheet opens with no signal. The time is unchanged: 5 minutes
(`Rules::WARM_UP_SECONDS`), and the prompt still tells Claude not to list warm-up exercises.
