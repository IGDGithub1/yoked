# How Yoked is built

These are the rules the rebuild follows. Each one comes from something that went wrong in the
first version (kept on the `classic` branch). When a decision is unclear, come back here.

## What the app is

A training coach that writes you a program, walks you through it in the gym, and adjusts it from
what you actually did, with a food log beside it for calories and macros. Training and food are
two tracks, built in tandem: when training waits on the users (a checkpoint, a test run), work
moves to food, and back. Buddies and everything else wait until both work for real people.
*(Changed December 2026, at the owner's request. Until then food waited for training.)*

## The rules

**1. Deep before wide.** Build one step, put it in front of both users, fix what they find, then
start the next step. No step starts while the one before it is shaky. This holds within each
track; and what the users find in either track is fixed before new work on the other continues.
*(Last time: 100k lines in six days, with the buddy and social code bigger than the logging
code.)*

**2. Rules in code, judgment in Claude.** Code owns anything with a right answer: dates and
schedules, weight math and unit conversion, progression, volume limits, equipment checks, time
estimates. Claude owns choices that need judgment: which exercises and split suit this person,
how to read a check-in, what to change and why, and how to explain it.

**3. Claude's output is checked before it is saved.** Claude answers in a fixed JSON shape
(structured outputs), then code validates it: every exercise exists, the equipment is available,
sessions fit the time, weekly volume is sane. Problems go back to Claude once, with the list of
errors. If it is still wrong, nothing is saved and the user sees a plain message.

**4. Small edits, never a rewrite.** After a program exists, changes happen as small named
edits (swap an exercise, change sets or reps, move a day), each with a reason and a record.
Claude never regenerates the whole week to change one thing. *(Last time: one giant JSON document
was regenerated every week and needed constant patching.)*

**5. Stable identity.** Every prescribed exercise in a program has a permanent id. Logs attach to
it; edits keep it when the intent continues (a swap keeps its place). History survives every
change. *(Last time: logs lost their link to the plan after any mid-week regeneration.)*

**6. Show the plan, all of it.** The user can see every week and session ahead of time, and why
each one looks the way it does. *(Last time: recipes were generated but no screen showed them,
and you could not look ahead in the week.)*

**7. The gym screen is sacred** (step 2 onward). One hand, big targets, readable at arm's length,
works with no signal, never loses a set.

**8. Short and respectful of time.** The training quiz is 12 to 15 questions, and every one
must change the program; if it does not, cut it. The profile (body, goals, food) is a separate,
short set of questions asked once; a profile question may be groundwork for a planned feature,
but only when the owner asks for it, and what is not needed yet can be skipped. *(Last time: 56
questions.)*

**9. Separate places for separate jobs.** Tests run against a throwaway local database. Dev is
its own site and database. Production is deployed by hand. Nothing in tests or local development
can reach dev or production. *(Last time: tests and `npm run dev` ran against the live site.)*

**10. Synchronous where a person is waiting.** If someone asks a question or taps a button, the
answer comes in that request (or in a job they can watch), not from a cron run minutes later.
*(Last time: chat replies went through a 15-minute cron job.)*

**11. Claude costs are visible.** Every call to Claude is logged with tokens and cost. Tests use a
fake client. A live call that costs money needs a person's go-ahead, and the first run of any new
prompt happens on dev.

**12. The repository is public.** No secrets, hostnames tied to accounts, database names, user
data or personal details are committed. Server settings live in `config.php` on the server and in
GitHub environment secrets.

## The plan

| Step | Name | What it delivers | Checkpoint |
|---|---|---|---|
| 1 | Your program | Short training quiz, a 4-week program from Claude, and read-only week and session views | Both users read their programs and say whether they would follow them |
| 2 | Gym mode | Today's checklist, set-by-set logging pre-filled from the plan, last time's numbers, rest timer, lb/kg, offline safety. Week 1 doubles as calibration | Both users train with it for two weeks |
| 3 | It adapts | Code progresses weights from the logs (double progression), a short weekly check-in, and a weekly Claude review that makes small edits with reasons | A full block run with adjustments that make sense |
| 4 | Coach | Chat with Claude that can make the same small edits, and a "swap this" button that asks why | Both users prefer asking the app to editing by hand |
| Later | | Lighter buddy features, more users | |

Food runs beside it, in tandem:

| Step | Name | What it delivers | Checkpoint |
|---|---|---|---|
| P | Your profile | Questions asked once when someone joins (body, weight goal, macros, diet), editable later; groundwork for both tracks | The owner fills it in and the targets look right |
| F1 | Track food | Calories, protein, carbs and fat for the day against targets: search in your own words, barcodes, usuals, by hand; weight; works with no signal | Both users log their food for two weeks |
| F2 | Later | Meal prep, recipes and shopping lists | |

The model is Claude Opus 5.5 (`claude-opus-5-5`) unless there is a measured reason to change it.
