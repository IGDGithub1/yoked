import { useEffect, useMemo, useRef, useState } from 'react';
import {
  ApiError,
  fieldError,
  type Answer,
  type Answers,
  type Limitations,
  type Macros,
  type Option,
  type Question,
  type QuizExercise,
  type QuizState,
  type TrainingDays,
} from './api';
import { HeightInput, MacrosInput, WeightInput, YearInput, paceQuestion } from './ProfileInputs';

/**
 * A run of questions, one per screen, saved as you go: the training quiz, and the profile.
 *
 * Each screen keeps a draft of its answer and saves it when you move on (back or forward), so
 * a closed tab loses at most the screen in front of you. The server checks every answer; its
 * message for a refused one shows on that screen. Questions the server says are skipped, given
 * the other answers, are stepped over.
 */

type Props<S extends QuizState> = {
  questions: Question[];
  /** The answers so far, as the server last gave them. */
  initial: S;
  save: (changes: Record<string, Answer | null>) => Promise<S>;
  /** The question to open on, from startingQuestion(). */
  start: number;
  /** The last question is done and every required question has an answer. */
  onFinished: (state: S) => void;
  /** Given when the answers were already complete: leave without going through to the end. */
  onClose?: ((state: S) => void) | undefined;
  /** The training quiz's exercise list, for its pickers. */
  exercises?: QuizExercise[];
  /** A line above the first question, saying what the questions are for. */
  lead?: string | undefined;
  /** A small heading above each question: which part of the run it is in. */
  section?: (question: Question) => string | null;
};

/** Where to pick up: after the last question answered, but never past one still missing. */
export function startingQuestion(questions: Question[], state: QuizState): number {
  const { answers, missing } = state;
  const skipped = state.skipped ?? [];
  let lastAnswered = -1;
  questions.forEach((q, i) => {
    // The weight unit always has a value (the account's), so it says nothing about progress.
    if (q.id !== 'units' && answers[q.id] !== undefined) {
      lastAnswered = i;
    }
  });
  let after = Math.min(lastAnswered + 1, questions.length - 1);
  while (after < questions.length - 1 && skipped.includes(questions[after]?.id ?? '')) {
    after++;
  }
  const firstMissing = questions.findIndex((q) => missing.includes(q.id));
  return firstMissing === -1 ? after : Math.min(after, firstMissing);
}

/** The next question to show from `from`, going `by` (1 or -1), stepping over skipped ones. */
function step(questions: Question[], from: number, by: 1 | -1, skipped: string[]): number {
  let to = from + by;
  while (to >= 0 && to < questions.length && skipped.includes(questions[to]?.id ?? '')) {
    to += by;
  }
  return to;
}

export function QuizFlow<S extends QuizState>({
  questions,
  initial,
  save,
  start,
  onFinished,
  onClose,
  exercises = [],
  lead,
  section,
}: Props<S>) {
  const [state, setState] = useState<S>(initial);
  const [index, setIndex] = useState(start);
  const question = questions[index] ?? questions[0]!;
  const [draft, setDraft] = useState<Answer | undefined>(() => initialDraft(question, initial.answers, questions));
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const heading = useRef<HTMLHeadingElement>(null);
  const skipped = state.skipped ?? [];

  // A new screen starts at the top, with the question read out by screen readers.
  useEffect(() => {
    window.scrollTo(0, 0);
    heading.current?.focus();
  }, [index]);

  /**
   * Save the draft if it changed. Null means it was refused and the message is showing.
   * Going forward, an answer that clashes with an earlier one is sent again even if unchanged,
   * so the server says what to change.
   */
  const commit = async (forward = true): Promise<S | null> => {
    const changes: Record<string, Answer | null> = {};
    if (!sameAnswer(draft, state.answers[question.id]) || (forward && state.missing.includes(question.id))) {
      // No days picked clears the answer: any day works.
      const cleared = draft === undefined || draft === '' || (question.type === 'weekdays' && isEmpty(draft));
      changes[question.id] = cleared ? null : draft;
    }
    // Where you train fills in the equipment list on the next screen.
    if (question.id === 'location' && typeof draft === 'string') {
      const defaults = equipmentDefaults(questions, draft);
      if (defaults && (draft !== state.answers.location || state.answers.equipment === undefined)) {
        changes.equipment = defaults;
      }
    }
    if (Object.keys(changes).length === 0) {
      return state;
    }

    setBusy(true);
    setError(null);
    try {
      const saved = await save(changes);
      setState(saved);
      return saved;
    } catch (e) {
      setError(fieldError(e, question.id) ?? (e instanceof ApiError ? e.message : 'Something went wrong. Try again.'));
      return null;
    } finally {
      setBusy(false);
    }
  };

  const show = (to: number, saved: S, message: string | null = null) => {
    const next = questions[to];
    if (!next) {
      return;
    }
    setIndex(to);
    setDraft(initialDraft(next, saved.answers, questions));
    setError(message);
  };

  const move = async (by: 1 | -1) => {
    // Going back is always allowed: an answer refused on the way back is left unsaved, since
    // the fix may be on an earlier screen.
    const saved = by < 0 ? ((await commit(false)) ?? state) : await commit();
    if (saved === null) {
      return;
    }
    const to = step(questions, index, by, saved.skipped ?? []);
    if (to >= 0 && to < questions.length) {
      show(to, saved);
    } else if (to < 0) {
      return;
    } else if (saved.complete) {
      onFinished(saved);
    } else {
      const missingAt = questions.findIndex((q) => saved.missing.includes(q.id));
      const answeredBefore = questions[missingAt]?.id ?? '';
      show(
        missingAt,
        saved,
        answeredBefore in saved.answers
          ? 'This answer no longer fits your other answers. Change it to go on.'
          : 'This one still needs an answer.',
      );
    }
  };

  const close = async () => {
    const saved = await commit();
    if (saved !== null) {
      onClose?.(saved);
    }
  };

  const shown = questions.filter((q) => !skipped.includes(q.id));
  const position = shown.indexOf(question) + 1 || index + 1;
  const last = step(questions, index, 1, skipped) >= questions.length;
  const first = step(questions, index, -1, skipped) < 0;
  const answered = !isEmpty(draft);
  const canContinue = !question.required || (draft !== undefined && draft !== '');
  const label = busy ? 'Saving…' : last ? 'Finish' : !question.required && !answered ? 'Skip' : 'Next';
  const sectionName = section?.(question) ?? null;

  return (
    <main className="page quiz">
      <div className="quiz-top">
        {!first ? (
          <button type="button" className="button--text" onClick={() => void move(-1)} disabled={busy}>
            Back
          </button>
        ) : (
          <span />
        )}
        <span className="quiz-count">
          {position} of {shown.length}
        </span>
        {onClose ? (
          <button type="button" className="button--text" onClick={() => void close()} disabled={busy}>
            Close
          </button>
        ) : (
          <span />
        )}
      </div>
      <div className="progress" aria-hidden="true">
        <span style={{ width: `${(position / shown.length) * 100}%` }} />
      </div>

      <div className="quiz-head">
        {lead !== undefined && index === 0 && <p className="quiz-lead">{lead}</p>}
        {sectionName !== null && <p className="eyebrow">{sectionName}</p>}
        <h1 id="question-title" ref={heading} tabIndex={-1}>
          {question.title}
        </h1>
        <p className="muted">{question.help}</p>
      </div>

      <AnswerInput
        key={question.id}
        question={question}
        exercises={exercises}
        answers={state.answers}
        worked={'targets' in state ? (state.targets as Macros | null) : null}
        value={draft}
        onChange={(value) => {
          setDraft(value);
          setError(null);
        }}
      />

      {error && (
        <p className="alert" role="alert">
          {error}
        </p>
      )}

      <div className="quiz-actions">
        <button type="button" className="button" onClick={() => void move(1)} disabled={busy || !canContinue}>
          {label}
        </button>
      </div>
    </main>
  );
}

type InputProps = {
  question: Question;
  exercises: QuizExercise[];
  answers: Answers;
  /** The profile's worked-out targets, once there are some. */
  worked: Macros | null;
  value: Answer | undefined;
  onChange: (value: Answer) => void;
};

function AnswerInput({ question, exercises, answers, worked, value, onChange }: InputProps) {
  switch (question.type) {
    case 'single':
    case 'number':
      return (
        <Choices question={question.rates ? paceQuestion(question, answers) : question} value={value} onChange={onChange} />
      );
    case 'multi':
      return (
        <Checklist
          name={question.id}
          options={question.options}
          value={asList(value)}
          max={question.max}
          onChange={onChange}
        />
      );
    case 'weekdays':
      return <Weekdays question={question} value={asTrainingDays(value, question)} daysPerWeek={answers.days_per_week} onChange={onChange} />;
    case 'equipment':
      return <EquipmentList question={question} value={asList(value)} onChange={onChange} />;
    case 'limitations':
      return <LimitationsInput question={question} value={asLimitations(value)} onChange={onChange} />;
    case 'exercises': {
      // An exercise can be loved or refused, not both, so each picker leaves out the other's.
      const other = question.id === 'favourite_exercises' ? 'excluded_exercises' : 'favourite_exercises';
      // Only what the person can do with their equipment; exercises that need none always fit.
      const have = asList(answers.equipment).map(String);
      const doable = exercises.filter((e) => e.equipment.every((item) => have.includes(item)));
      return (
        <ExercisePicker
          exercises={doable}
          all={exercises}
          value={asList(value).map(String)}
          hidden={asList(answers[other]).map(String)}
          max={question.max ?? 10}
          onChange={onChange}
        />
      );
    }
    case 'text':
      return <TextAnswer value={typeof value === 'string' ? value : ''} max={question.max_length ?? 1000} onChange={onChange} />;
    case 'year':
      return <YearInput value={value} onChange={onChange} />;
    case 'height':
      return <HeightInput value={value} answers={answers} onChange={onChange} />;
    case 'weight':
      return <WeightInput question={question} value={value} answers={answers} onChange={onChange} />;
    case 'macros':
      return <MacrosInput question={question} value={value} worked={worked} onChange={onChange} />;
  }
}

function Choices({ question, value, onChange }: { question: Question; value: Answer | undefined; onChange: (v: Answer) => void }) {
  // Short labels (the number of days) sit side by side as tiles.
  const tiles = question.options.every((o) => o.label.length <= 2);
  return (
    <fieldset className={tiles ? 'choices choices--tiles' : 'choices'} aria-labelledby="question-title">
      {question.options.map((option) => (
        <label key={String(option.value)} className="choice">
          <input
            type="radio"
            name={question.id}
            checked={value === option.value}
            onChange={() => onChange(option.value)}
          />
          {option.hint ? (
            <span>
              {option.label}
              <span className="choice-note">{option.hint}</span>
            </span>
          ) : (
            <span>{option.label}</span>
          )}
        </label>
      ))}
    </fieldset>
  );
}

type ChecklistProps = {
  name: string;
  options: Option[];
  value: (string | number)[];
  max?: number | undefined;
  onChange: (value: (string | number)[]) => void;
  /** Every option's value, in the order answers are kept. Defaults to `options`. */
  order?: (string | number)[];
};

function Checklist({ name, options, value, max, onChange, order }: ChecklistProps) {
  const full = max !== undefined && value.length >= max;
  const toggle = (option: string | number) => {
    const next = value.includes(option) ? value.filter((v) => v !== option) : [...value, option];
    onChange((order ?? options.map((o) => o.value)).filter((v) => next.includes(v)));
  };
  return (
    <div className="checklist">
      {options.map((option) => {
        const checked = value.includes(option.value);
        return (
          <label key={String(option.value)} className="check-row">
            <input
              type="checkbox"
              name={name}
              checked={checked}
              disabled={full && !checked}
              onChange={() => toggle(option.value)}
            />
            <span>{option.label}</span>
          </label>
        );
      })}
    </div>
  );
}

/**
 * The days someone can train, then how strictly to keep to them: a three-stop slider from "only
 * these days" to "any day, these first", shown once a day is picked.
 */
function Weekdays({
  question,
  value,
  daysPerWeek,
  onChange,
}: {
  question: Question;
  value: TrainingDays;
  daysPerWeek: Answer | undefined;
  onChange: (v: Answer) => void;
}) {
  const days = value.days;
  const rules = question.rules ?? [];
  const at = Math.max(0, rules.findIndex((r) => r.value === value.rule));
  const rule = rules[at];
  const anyDay = rules.length > 0 && at === rules.length - 1;
  const toggle = (day: string) => {
    const next = days.includes(day) ? days.filter((v) => v !== day) : [...days, day];
    onChange({ ...value, days: question.options.map((o) => String(o.value)).filter((v) => next.includes(v)) });
  };
  const setRule = (index: number) => {
    const picked = rules[index];
    if (picked) {
      onChange({ ...value, rule: String(picked.value) });
    }
  };
  return (
    <>
      <fieldset className="choices choices--tiles choices--week" aria-labelledby="question-title">
        {question.options.map((option) => (
          <label key={String(option.value)} className="choice">
            <input type="checkbox" checked={days.includes(String(option.value))} onChange={() => toggle(String(option.value))} />
            <span aria-hidden="true">{option.label.slice(0, 3)}</span>
            <span className="visually-hidden">{option.label}</span>
          </label>
        ))}
      </fieldset>
      {typeof daysPerWeek === 'number' && (
        <p className="muted">
          {days.length === 0
            ? `None picked: any day works. You train ${daysPerWeek} days a week.`
            : days.length >= daysPerWeek
              ? `${days.length} picked. You train ${daysPerWeek} days a week.`
              : anyDay
                ? `${days.length} picked. You train ${daysPerWeek} days a week, so the rest go on other days.`
                : `${days.length} picked. Pick at least ${daysPerWeek}: you train ${daysPerWeek} days a week.`}
        </p>
      )}
      {days.length > 0 && rule && (
        <div className="strictness">
          <label className="label" htmlFor="day-rule">
            How strictly?
          </label>
          <input
            id="day-rule"
            type="range"
            min={0}
            max={rules.length - 1}
            step={1}
            value={at}
            aria-valuetext={rule.label}
            onChange={(e) => setRule(Number(e.target.value))}
          />
          <div className="strictness-stops" aria-hidden="true">
            {rules.map((r, i) => (
              <button
                key={String(r.value)}
                type="button"
                tabIndex={-1}
                className={i === at ? 'is-on' : undefined}
                onClick={() => setRule(i)}
              >
                {r.label}
              </button>
            ))}
          </div>
          {rule.hint && <p className="note">{rule.hint}</p>}
        </div>
      )}
    </>
  );
}

function EquipmentList({ question, value, onChange }: { question: Question; value: (string | number)[]; onChange: (v: Answer) => void }) {
  const labels = new Map(question.options.map((o) => [o.value, o.label]));
  const order = question.options.map((o) => o.value);
  return (
    <>
      {(question.groups ?? []).map((group) => (
        <fieldset key={group.label} className="group">
          <legend className="label">{group.label}</legend>
          <Checklist
            name={question.id}
            options={group.values.map((v) => ({ value: v, label: labels.get(v) ?? v }))}
            value={value}
            order={order}
            onChange={onChange}
          />
        </fieldset>
      ))}
      <p className="muted">Exercises that need no equipment are always included.</p>
    </>
  );
}

function LimitationsInput({ question, value, onChange }: { question: Question; value: Limitations; onChange: (v: Answer) => void }) {
  return (
    <>
      <Checklist
        name={question.id}
        options={question.options}
        value={value.areas}
        onChange={(areas) => onChange({ ...value, areas: areas.map(String) })}
      />
      <label className="field">
        <span>
          Tell your coach more <span className="muted">(optional)</span>
        </span>
        <textarea
          rows={3}
          maxLength={question.max_length}
          value={value.note}
          placeholder="For example: a knee that clicks on deep squats"
          onChange={(e) => onChange({ ...value, note: e.target.value })}
        />
      </label>
    </>
  );
}

function ExercisePicker({
  exercises,
  all,
  value,
  hidden,
  max,
  onChange,
}: {
  /** The ones that can be added. */
  exercises: QuizExercise[];
  /** Every one, for naming what was picked before the equipment changed. */
  all: QuizExercise[];
  value: string[];
  hidden: string[];
  max: number;
  onChange: (v: Answer) => void;
}) {
  const [query, setQuery] = useState('');
  const input = useRef<HTMLInputElement>(null);
  const names = useMemo(() => new Map(all.map((e) => [e.slug, e.name])), [all]);
  const results = useMemo(
    () => search(exercises, query).filter((e) => !value.includes(e.slug) && !hidden.includes(e.slug)).slice(0, 8),
    [exercises, query, value, hidden],
  );
  const full = value.length >= max;

  return (
    <div className="picker">
      {value.length > 0 && (
        <ul className="chips" aria-label="Picked">
          {value.map((slug) => (
            <li key={slug} className="chip">
              {names.get(slug) ?? slug}
              <button
                type="button"
                aria-label={`Remove ${names.get(slug) ?? slug}`}
                onClick={() => onChange(value.filter((s) => s !== slug))}
              >
                ×
              </button>
            </li>
          ))}
        </ul>
      )}
      <label className="field">
        Search the exercise list
        <input
          ref={input}
          type="search"
          value={query}
          placeholder="Squat, row, curl…"
          autoComplete="off"
          enterKeyHint="search"
          disabled={full}
          onChange={(e) => setQuery(e.target.value)}
        />
      </label>
      {full && <p className="muted">That is as many as you can pick ({max}). Remove one to add another.</p>}
      {!full && query.trim() !== '' && results.length === 0 && (
        <p className="muted">Nothing on the list matches “{query.trim()}”.</p>
      )}
      {!full && results.length > 0 && (
        <ul className="results" aria-label="Matching exercises">
          {results.map((exercise) => (
            <li key={exercise.slug}>
              <button
                type="button"
                className="result"
                onClick={() => {
                  onChange([...value, exercise.slug]);
                  setQuery('');
                  input.current?.focus();
                }}
              >
                <span>{exercise.name}</span>
                <span className="result-add" aria-hidden="true">
                  Add
                </span>
              </button>
            </li>
          ))}
        </ul>
      )}
      {!full && <p className="muted">The list holds the exercises you can do with your equipment.</p>}
    </div>
  );
}

function TextAnswer({ value, max, onChange }: { value: string; max: number; onChange: (v: Answer) => void }) {
  return (
    <div className="field">
      <textarea
        aria-labelledby="question-title"
        rows={6}
        maxLength={max}
        value={value}
        onChange={(e) => onChange(e.target.value)}
      />
      <p className="muted counter">
        {value.length.toLocaleString()} / {max.toLocaleString()}
      </p>
    </div>
  );
}

/** Exercises whose name or other names hold every word typed, best matches first. */
function search(exercises: QuizExercise[], query: string): QuizExercise[] {
  const words = query.split(/\s+/).map(compact).filter((w) => w !== '');
  if (words.length === 0) {
    return [];
  }
  const whole = compact(query);
  return exercises
    .filter((e) => {
      const haystack = [e.name, ...e.aliases].map(compact).join('|');
      return words.every((w) => haystack.includes(w));
    })
    .sort((a, b) => Number(compact(b.name).startsWith(whole)) - Number(compact(a.name).startsWith(whole)));
}

/** Lower case, letters and digits only, so "pull up", "Pull-Up" and "pullup" all match. */
function compact(text: string): string {
  return text
    .toLowerCase()
    .normalize('NFD')
    .replace(/[^a-z0-9]/g, '');
}

function initialDraft(question: Question, answers: Answers, questions: Question[]): Answer | undefined {
  const saved = answers[question.id];
  if (saved === undefined && question.type === 'equipment') {
    const location = answers.location;
    return typeof location === 'string' ? equipmentDefaults(questions, location) : undefined;
  }
  return saved;
}

function equipmentDefaults(questions: Question[], location: string): string[] | undefined {
  return questions.find((q) => q.type === 'equipment')?.defaults?.[location];
}

function sameAnswer(a: Answer | undefined, b: Answer | undefined): boolean {
  const norm = (x: Answer | undefined) => JSON.stringify(x === '' ? null : (x ?? null));
  return norm(a) === norm(b);
}

function isEmpty(value: Answer | undefined): boolean {
  if (value === undefined || value === '') {
    return true;
  }
  if (Array.isArray(value)) {
    return value.length === 0;
  }
  if (typeof value === 'object') {
    if ('days' in value) {
      return value.days.length === 0;
    }
    if ('areas' in value) {
      return value.areas.length === 0 && value.note.trim() === '';
    }
    return false;
  }
  return false;
}

function asList(value: Answer | undefined): (string | number)[] {
  return Array.isArray(value) ? value : [];
}

function asLimitations(value: Answer | undefined): Limitations {
  return typeof value === 'object' && !Array.isArray(value) && 'areas' in value ? value : { areas: [], note: '' };
}

/** The days answer, from either shape: a plain list of days (the quiz's first version) means only those days. */
function asTrainingDays(value: Answer | undefined, question: Question): TrainingDays {
  const rule = question.default_rule ?? 'only';
  if (Array.isArray(value)) {
    return { days: value.map(String), rule };
  }
  return typeof value === 'object' && 'days' in value ? value : { days: [], rule };
}
