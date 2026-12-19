# Your profile

**Status: approved and built** (see "Built" at the end); on dev for the owner to fill in. Written
December 2026. The owner asked for it before food tracking: "We'll need some basic questions in the
onboarding of new users (current weight, target weight, macro goals, dietary restrictions, etc).
These will help with targets and goals for nutrition as this side of the app grows. We won't be
hooking into everything yet, but building the groundwork for future features."

## Goal

The facts about a person that both tracks draw on, asked once when they join and changed any
time: their body, the weight they are aiming for, how they want their macros set, and how they
eat. Food tracking (`docs/specs/food-tracking.md`) works its targets out from it. Some answers
feed nothing yet: they are groundwork, and each says what it is for.

**Checkpoint:** the owner fills it in on dev, and the targets it gives look right.

## In and out

| In | Not now |
|---|---|
| The questions below, asked when a new account first signs in | Meals a day, eating windows, cooking time, budget (with meal prep, F2) |
| The same answers changed later, from a **You** tab | Body measurements and photos |
| Calorie and macro targets worked out by code, or set by hand | Targets that adjust from the weight trend (step 3) |
| Weight now, kept as the first of the body weights | A weight chart |
| A bottom bar with icons: Training, Food, You | Changing email or password in the app |

## The questions

Built with the training quiz's parts (`src/Quiz`): the same question types, the same checks on
the server, the same look, one question to a screen. Three short sections. Questions marked
*optional* have **Skip**; nothing else is optional because the targets need it.

**Your body**
1. **Units.** "Pounds and inches, or kilograms and centimetres?" Moved here from the training
   quiz, which then has 13 questions: height and weight come first now, and they need it.
2. **For the calorie formula: male, female, or prefer not to say?** The screen says it is only
   used to estimate the calories you burn.
3. **Year of birth.**
4. **Height:** feet and inches, or centimetres.
5. **Weight now.** Saved as today's body weight, the first of many (food tracking logs more).

**Your goal**
6. **A weight you are aiming for**, or "No, about where I am now". Within 1 kg (2 lb) of today's
   weight counts as keeping it.
7. **How fast?** Only when the target differs: **Gently** or **Steadily**, each with what it
   means for them in plain numbers ("about ½ lb a week").
8. **Outside the gym, how much do you move?** Mostly sitting / On my feet some of the day / On my
   feet most of the day, or physical work.

**Your food**
9. **How should your macros be set?** Balanced, worked out for you / Higher protein / Lower carb
   / My own numbers (calories, protein, carbs and fat, typed in on the same screen).
10. **How do you eat?** *Optional.* Everything / Vegetarian / Vegan / Pescatarian.
11. **Any of these?** *Optional, several.* Halal, Kosher, Gluten-free, Dairy-free.
12. **Any food allergies?** *Optional, several.* Peanuts, Tree nuts, Milk, Eggs, Fish, Shellfish,
    Soy, Wheat, Sesame.
13. **Anything else you don't eat?** *Optional, a line of text.*

What each one is for:

| Questions | Used by |
|---|---|
| 1 | Everything: weights, heights, food amounts |
| 2–9 | Food tracking's targets (F1). Weight is also for step 3's check-in |
| 10–13 | Groundwork: meal prep and recipes (F2), and the coach (step 4), so suggestions fit |

## Targets (the rules)

Code, in `src/Profile/Targets.php`, tested with worked examples. Claude is not involved: a
formula has a right answer. Targets are worked out when asked for, from the answers, the latest
body weight and the training quiz, so a new weight changes them at once. Own numbers are used as
typed.

- **Resting calories** (Mifflin–St Jeor): 10 × weight in kg + 6.25 × height in cm − 5 × age,
  then + 5 for male, − 161 for female, − 78 for prefer not to say (halfway).
- **Daily calories** = resting × activity. Activity starts at 1.2 for mostly sitting, 1.3 on
  their feet some of the day, 1.45 most of the day; each training day a week in the training quiz
  adds 0.05 (4 days: + 0.2).
- **The goal:** a share of body weight a week, at 7,700 kcal a kilogram, taken off or added to
  the daily calories. Losing gently 0.25 % a week, steadily 0.5 %; gaining gently 0.15 %,
  steadily 0.3 %; keeping 0. Never below resting calories. (The draft took a share of the
  calories instead; see "Built".)
- **Protein**, from a reference weight (their weight, or the weight at a BMI of 27 for their
  height if that is lower, so a high body weight does not ask for more protein than anyone
  needs): balanced and lower carb, 1.8 g per kg, 2.0 when losing; higher protein, 2.2.
- **Fat and carbs:** balanced and higher protein, fat 30 % of calories (25 % for higher protein),
  carbs the rest; lower carb, carbs 25 % of calories, fat the rest. Fat is never below 0.6 g per
  kg of the reference weight.
- **Own numbers** are checked: when protein × 4 + carbs × 4 + fat × 9 is more than 10 % from the
  calories, the screen says so and offers to make the calories match.
- Calories round to the nearest 10 first; protein and fat are worked out from them and round to
  the nearest 5 g; carbs are what the rounded figures leave, rounded to 5 g. Fibre has no target.

An example, worked by hand and in `tests/TargetsTest.php`: male, 45, 180 cm, 90 kg, mostly
sitting, training 4 days, gaining gently, balanced. Resting 1,805; daily 1,805 × 1.4 = 2,527;
gaining 0.15 % of 90 kg a week is 148.5 kcal a day, so 2,680 kcal (about 0.14 kg a week).
Reference weight 87.5 kg (BMI 27), protein 155 g (157.5); fat 90 g (89.3); carbs 315 g (what is
left: 312.5).

## The flow

- **A new account,** on its first sign-in: "About you" (the 13 questions), then the training quiz,
  then the program. The first screen says why: "A few questions about you. They set your food
  targets, and help your coach."
- **Accounts that exist already** (the owner's, the second user's, the demo): the Training screen
  shows a quiet card, "Finish your profile · 2 minutes", until it is done; training is never held
  up by it. Food asks for it before its first day, since the targets need it.
- **The You tab:**
  - your profile, a section at a time, each with **Change**;
  - your targets, with how they were worked out, and **Set my own** or **Work them out again**;
  - your training answers, with **Change answers** and **New program** (moved from the bottom of
    the Training screen, which gets quieter);
  - units, and **Sign out** (moved from the Training screen's header).
- **The demo account** gets a copy of the profile and the weight, like the quiz answers.

## The bottom bar

Icons with a short label under each: **Training** (a dumbbell), **Food** (a fork and knife),
**You** (a person). The labels stay because an icon alone gets misread, and they still leave room
for five tabs on the smallest phone (320 px), for what comes later (the coach, step 4). The
current tab is violet, the others grey. Drawn in the app's own line style as inline SVG, so no
icon library is added. Hidden on the gym screen, in the quiz and the profile questions, and on
sign-in; it sits above the iPhone's home bar.

## Data

One migration, additive:
- `profile_answers`: like `quiz_answers` (user, version, answers as JSON, times). Adding a
  question later needs no migration.
- `body_weights`: user, local date, kilograms, times; one a day, a new one replacing the day's.
  Food tracking logs more; step 3 reads the trend.
- Units stay on `users`. Targets are not stored: they are worked out each time.

## Endpoints

- `GET /api/profile`: the questions, the answers, what is missing, and the targets.
- `PUT /api/profile`: saves answers, checked like the quiz's; "weight now" saves today's body
  weight. Answers 400 with a message per question when something is wrong, as the quiz does.
  Own numbers are the macros answer, so they are saved here too.
- The session says whether the profile is complete, so the app knows to ask.

## Testing

- Targets: the worked example above, each sex option, each goal and pace, the floor, the BMI-27
  reference, each macro style, own numbers that do and do not add up.
- Every endpoint through `TestClient`; the quiz without its units question; old quiz answers that
  still hold a units answer.
- The demo copies the profile.
- Browser: a new account goes profile, quiz, program; an existing account sees the card and can
  train without filling it in; the bar at 320 px on both phones.

## Build order

One batch: the server and its tests, then the screens (the questions, the You tab, the bar), then
onto dev for the owner to fill in. Food tracking (F1) follows.

## Decisions

The owner's answer to the six questions (December 2026): "go with your suggestions on all six".

1. **The questions:** the 13 above. Meals a day, eating windows, cooking time and budget wait for
   meal prep.
2. **Units move** from the training quiz to the profile; the quiz has 13 questions.
3. **The You tab** takes the profile, the targets, the training answers, New program and Sign
   out; the Training screen keeps only training.
4. **Accounts that exist** get a quiet "Finish your profile" row; Food asks for the profile
   first; training is never held up.
5. **Macro styles:** Balanced, Higher protein, Lower carb, My own numbers. No keto preset.
6. **The bar:** icons with short labels under them.

## Built

On the branch, December 2026. Where the code differs from the plan above:

- **The goal is a share of body weight a week**, not a share of the calories. A share of the
  calories gave the same deficit to someone of 60 kg and someone of 120 kg; a share of body
  weight is how fast someone actually loses or gains, and it lets the pace question say what it
  means in their own numbers ("Losing about 1 lb a week"). The worked example above uses it.
  The owner kept it (December 19, 2026).
- **No `PUT /api/profile/targets`.** Own numbers are the answer to the macros question, saved
  with `PUT /api/profile` like any other answer; "Work them out again" is choosing a worked-out
  style there. The You tab's **Change targets** opens that question.
- **400, not 422,** for a refused save, the same as the quiz.
- **Answers:** `src/Profile/` holds the questions (`ProfileQuestions`), their checks and saving
  (`Profile`), body weights (`BodyWeights`: one a day on the person's own calendar; a weight
  entered earlier never replaces a later one, for phones sending late) and the targets
  (`Targets`). The quiz's question parts are reused, with four new kinds: year, height, weight
  and macros. Heights are stored in cm and weights in kg; the app converts.
- **The questions skip "How fast?"** when there is no target, or the target is within 1 kg; the
  server says which questions are skipped, and the count on screen leaves them out.
- **The app:** the quiz's screens now run any list of questions (`app/src/Quiz.tsx`), with the
  profile's inputs in `app/src/ProfileInputs.tsx` and unit conversions in `app/src/units.ts`.
  Own numbers start from the worked-out targets, and the screen adds up the macros and offers
  **Use N kcal** when they do not match the calories. The You and Food tabs and the bar are in
  `app/src/You.tsx`. Targets show with an ⓘ that explains, in sentences, how they were set.
- **The training quiz still accepts a units answer** from an app opened before the change, and
  saves it to the account.
- **The dev preview** (the demo account) moved with Sign out to the bottom of the You tab.
- **Checked:** `tests/ProfileTest.php` (endpoints), `tests/TargetsTest.php` (the rules, each
  worked by hand), the quiz and demo tests, the offline tests (Sign out from the You tab; an
  account with no profile trains as before), and a walk through both kinds of account at 320 and
  390 px.
