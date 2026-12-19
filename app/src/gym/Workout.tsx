import { useCallback, useEffect, useRef, useState, type ReactNode, type RefObject } from 'react';
import { getWorkout, type Gym, type LastTime, type LoggedSet, type Program, type SetValues, type Workout } from '../api';
import { message, parseDate } from '../lib';
import { SetFields, Timer } from './Fields';
import { RestStrip, unlockSound, useWakeLock, type Rest } from './Rest';
import {
  afterLog,
  asks,
  clean,
  clock,
  counts,
  firstUp,
  isBest,
  isDone,
  isTimed,
  plan,
  prefill,
  problem,
  rangeHint,
  setsText,
  setText,
  targetText,
  type PlanItem,
} from './rules';
import { adopt, editSet, finish, lastTime, logSet, removeSet, setsOnPhone, useGym } from './store';
import { BestBadge, Tick } from './marks';
import { HomeScreenHint, SaveStatus } from './SaveStatus';
import { minutes } from './Today';

/**
 * A workout: the gym screen while it is open, its log once it is finished.
 *   #/workout/{id}        the gym screen, or the log
 *   #/workout/{id}/done   the log just after finishing, with "How did it go?" and Done
 */
export function WorkoutRoute({ id, fresh, program }: { id: string; fresh: boolean; program: Program }) {
  const state = useGym();
  const workout = state.workouts[id];
  const [error, setError] = useState<string | null>(null);
  const known = workout !== undefined;
  // Wait for what the phone kept: an open workout is there, with no signal too.
  const ready = state.ready;
  useEffect(() => {
    if (known || !ready) {
      return;
    }
    let live = true;
    getWorkout(id)
      .then((r) => live && adopt(r.workout))
      .catch((e: unknown) => live && setError(message(e)));
    return () => {
      live = false;
    };
  }, [id, known, ready]);

  if (error !== null && !workout) {
    return (
      <main className="page">
        <BackLink />
        <p className="alert" role="alert">
          {error}
        </p>
      </main>
    );
  }
  if (!workout || !state.gym) {
    return <main className="page" aria-busy="true" />;
  }
  const session = program.sessions.find((s) => s.id === workout.session_id);
  if (!session) {
    return (
      <main className="page">
        <BackLink />
        <p className="note">This workout is from an earlier program.</p>
      </main>
    );
  }
  const items = plan(session, program.weeks[workout.week - 1]);
  return workout.status === 'open' ? (
    <GymScreen workout={workout} items={items} gym={state.gym} />
  ) : (
    <WorkoutLog workout={workout} items={items} gym={state.gym} fresh={fresh} />
  );
}

function BackLink() {
  return (
    <nav className="top-nav">
      <a href="#/">‹ Today</a>
    </nav>
  );
}

// What the screen remembers about each open workout while you move around the app.
type Ui = { slot: number | null; skipped: Set<number>; rest: Rest | null; hint: { slot: number; text: string } | null };
const memory = new Map<string, Ui>();

function useUi(id: string): [Ui, (part: Partial<Ui>) => void] {
  const [ui, setUi] = useState<Ui>(() => memory.get(id) ?? { slot: null, skipped: new Set(), rest: null, hint: null });
  const update = useCallback(
    (part: Partial<Ui>) =>
      setUi((old) => {
        const next = { ...old, ...part };
        memory.set(id, next);
        return next;
      }),
    [id],
  );
  return [ui, update];
}

type Sheet = { kind: 'none' } | { kind: 'list' } | { kind: 'cues'; slug: string } | { kind: 'finish'; left: number } | { kind: 'edit'; set: LoggedSet };

/**
 * Earlier sets of an exercise, for "best yet": the server's bests, this phone's other workouts
 * (some may not have reached the server), and this workout's sets.
 */
function earlier(gym: Gym, workout: Workout, items: PlanItem[], slug: string, except?: string): SetValues[] {
  const slots = new Set(items.filter((i) => i.slot.exercise.slug === slug).map((i) => i.slot.id));
  return [
    ...(gym.bests[slug] ?? []),
    ...setsOnPhone(gym, slug, workout.id),
    ...workout.sets.filter((s) => slots.has(s.slot_id) && s.id !== except),
  ];
}

function GymScreen({ workout, items, gym }: { workout: Workout; items: PlanItem[]; gym: Gym }) {
  useWakeLock();
  const state = useGym();
  const [ui, setUi] = useUi(workout.id);
  const [sheet, setSheet] = useState<Sheet>({ kind: 'none' });
  const done = counts(workout.sets);
  const chosen = ui.slot !== null && items.some((i) => i.slot.id === ui.slot) ? ui.slot : null;
  const currentId = chosen ?? firstUp(items, done, ui.skipped);
  const item = items.find((i) => i.slot.id === currentId);
  const index = item ? items.indexOf(item) : -1;
  const left = items.reduce((n, i) => n + (ui.skipped.has(i.slot.id) ? 0 : Math.max(0, i.sets - (done.get(i.slot.id) ?? 0))), 0);
  const refused = state.refused.filter((r) => r.workout === workout.id);
  const heading = useRef<HTMLHeadingElement>(null);
  useEffect(() => {
    heading.current?.focus({ preventScroll: true });
  }, [currentId]);
  const onAlerted = useCallback(() => setUi({ rest: ui.rest ? { ...ui.rest, alerted: true } : null }), [ui.rest, setUi]);

  const finishNow = () => {
    finish(workout.id);
    memory.delete(workout.id);
    window.location.hash = `#/workout/${workout.id}/done`;
  };
  const askFinish = () => (left > 0 ? setSheet({ kind: 'finish', left }) : finishNow());

  const log = (values: SetValues) => {
    if (!item) {
      return;
    }
    unlockSound();
    const exercise = gym.exercises[item.slot.exercise.slug];
    if (!exercise) {
      return;
    }
    const logged = workout.sets.filter((s) => s.slot_id === item.slot.id);
    const number = logged.reduce((m, s) => Math.max(m, s.set), 0) + 1;
    const best = isBest(exercise.kind, values, earlier(gym, workout, items, exercise.slug));
    logSet(workout.id, item.slot.id, number, values, best);
    const after = new Map(done).set(item.slot.id, (done.get(item.slot.id) ?? 0) + 1);
    const { next, rest } = afterLog(items, item.slot.id, after, ui.skipped);
    const hint = rangeHint(exercise.kind, values.reps, item.target);
    setUi({
      slot: next,
      rest: rest && item.slot.rest_seconds > 0 && next !== null ? { from: Date.now(), seconds: item.slot.rest_seconds, alerted: false } : null,
      hint: hint ? { slot: item.slot.id, text: hint } : null,
    });
  };

  const weekday = parseDate(workout.done_on).toLocaleDateString(undefined, { weekday: 'long' });

  return (
    <main className="page gym">
      <header className="gym-header">
        <a className="icon-button" href="#/" aria-label="Back to today">
          <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
            <path d="M15 18l-6-6 6-6" />
          </svg>
        </a>
        <div className="gym-title">
          <p className="gym-session">{workout.session_name}</p>
          <p className="muted gym-when">
            Week {workout.week} · {weekday}
          </p>
        </div>
        <button type="button" className="button--text" onClick={askFinish}>
          Finish
        </button>
      </header>

      <button type="button" className="segments" aria-label={`Exercise ${index + 1} of ${items.length}. Show every exercise`} onClick={() => setSheet({ kind: 'list' })}>
        {items.map((i) => (
          <span
              key={i.slot.id}
              className={
                i === item
                  ? 'segment segment--now'
                  : ui.skipped.has(i.slot.id)
                    ? 'segment segment--skipped'
                    : isDone(i, done, ui.skipped)
                      ? 'segment segment--done'
                      : 'segment'
              }
            />
        ))}
      </button>

      {refused.length > 0 && (
        <p className="alert" role="alert">
          A change was not saved: {refused[refused.length - 1]!.error}
        </p>
      )}
      <SaveStatus />
      <HomeScreenHint />

      {!item ? (
        <section className="card stack">
          <h1 ref={heading} tabIndex={-1} className="exercise-name">
            Every set is logged
          </h1>
          <p className="muted">Well done. Finish the workout to see how it went.</p>
          <button type="button" className="button" onClick={finishNow}>
            Finish workout
          </button>
        </section>
      ) : (
        <Current
          key={item.slot.id}
          item={item}
          index={index}
          count={items.length}
          workout={workout}
          gym={gym}
          ui={ui}
          heading={heading}
          onLog={log}
          onEdit={(set) => setSheet({ kind: 'edit', set })}
          onCues={() => setSheet({ kind: 'cues', slug: item.slot.exercise.slug })}
          onSkipRest={() => setUi({ rest: null })}
          onMoreRest={() => setUi({ rest: ui.rest ? { ...ui.rest, seconds: ui.rest.seconds + 30, alerted: false } : null })}
          onAlerted={onAlerted}
        />
      )}

      {item && <UpNext items={items} from={index} done={done} skipped={ui.skipped} />}

      {sheet.kind === 'list' && (
        <ExerciseList
          items={items}
          current={currentId}
          done={done}
          skipped={ui.skipped}
          onGo={(slot) => {
            setUi({ slot });
            setSheet({ kind: 'none' });
          }}
          onSkip={(slot) => {
            const skipped = new Set(ui.skipped);
            if (skipped.has(slot)) {
              skipped.delete(slot);
            } else {
              skipped.add(slot);
            }
            setUi({ skipped, slot: slot === currentId ? null : ui.slot });
          }}
          onClose={() => setSheet({ kind: 'none' })}
        />
      )}
      {sheet.kind === 'cues' && <Cues gym={gym} slug={sheet.slug} onClose={() => setSheet({ kind: 'none' })} />}
      {sheet.kind === 'finish' && (
        <Dialog title="Finish now?" onClose={() => setSheet({ kind: 'none' })}>
          <p>
            {sheet.left} set{sheet.left === 1 ? ' is' : 's are'} not logged.
          </p>
          <button type="button" className="button" onClick={finishNow}>
            Finish
          </button>
          <button type="button" className="button button--soft" onClick={() => setSheet({ kind: 'none' })}>
            Keep going
          </button>
        </Dialog>
      )}
      {sheet.kind === 'edit' && <EditSet set={sheet.set} workout={workout} items={items} gym={gym} onClose={() => setSheet({ kind: 'none' })} />}
    </main>
  );
}

/** The exercise being done: its targets, last time, the rest, the sets so far and the next one. */
function Current({
  item,
  index,
  count,
  workout,
  gym,
  ui,
  heading,
  onLog,
  onEdit,
  onCues,
  onSkipRest,
  onMoreRest,
  onAlerted,
}: {
  item: PlanItem;
  index: number;
  count: number;
  workout: Workout;
  gym: Gym;
  ui: Ui;
  heading: RefObject<HTMLHeadingElement | null>;
  onLog: (values: SetValues) => void;
  onEdit: (set: LoggedSet) => void;
  onCues: () => void;
  onSkipRest: () => void;
  onMoreRest: () => void;
  onAlerted: () => void;
}) {
  const exercise = gym.exercises[item.slot.exercise.slug];
  const [adding, setAdding] = useState(false);
  const logged = workout.sets.filter((s) => s.slot_id === item.slot.id).sort((a, b) => a.set - b.set);
  const number = logged.reduce((m, s) => Math.max(m, s.set), 0) + 1;
  const last = lastTime(gym, workout.id, item.slot.id);
  if (!exercise) {
    return <p className="alert">This exercise could not be found. Go back and open the workout again.</p>;
  }
  const kind = exercise.kind;
  const finished = logged.length >= item.sets;
  const timed = isTimed(kind);
  const askRir = asks(kind).reps && item.rir !== null && number >= item.sets;
  const lastLine = last ? `${last.source === 'slot' ? 'Last time' : 'Last time you did this'}, ${shortDate(last.date)}` : null;

  return (
    <>
      <section className="exercise">
        <p className="label">
          Exercise {index + 1} of {count}
          {item.group !== null && ` · Superset ${item.group}, ${item.place} of ${item.groupSize}`}
        </p>
        <h1 ref={heading} tabIndex={-1} className="exercise-name">
          <button type="button" className="exercise-name-button" onClick={onCues}>
            {exercise.name}
            <span className="visually-hidden">: form cues and steps</span>
          </button>
        </h1>
        <ul className="target-chips">
          <li>{targetText(item.sets, item.target)}</li>
          {item.rir !== null && <li>{item.rir} in the tank</li>}
          {item.slot.rest_seconds > 0 && item.sets > 1 && <li>Rest {restText(item.slot.rest_seconds)}</li>}
        </ul>
        {item.slot.note && <p className="small">{item.slot.note}</p>}
        {last && lastLine && (
          <p className="last-time">
            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
              <circle cx="12" cy="12" r="9" />
              <path d="M12 7v5l3 2" />
            </svg>
            <span>
              {lastLine}: <strong>{setsText(kind, last.sets, gym.units)}</strong>
            </span>
          </p>
        )}
      </section>

      {ui.rest && <RestStrip rest={ui.rest} onSkip={onSkipRest} onMore={onMoreRest} onAlerted={onAlerted} />}

      <section className="card sets-card">
        {logged.map((s) => (
          <button key={s.id} type="button" className="set-row" onClick={() => onEdit(s)}>
            <span className="set-tick" aria-hidden="true">
              <Tick />
            </span>
            <span className="set-number">Set {s.set}</span>
            <span className="set-values">{setText(kind, s, gym.units)}</span>
            {s.best && <BestBadge />}
            <span className="visually-hidden">. Change or remove</span>
          </button>
        ))}
        {finished && !adding ? (
          <div className="set-add">
            <p className="muted small">All {item.sets} sets done.</p>
            <button type="button" className="button--text" onClick={() => setAdding(true)}>
              Add a set
            </button>
          </div>
        ) : (
          <NextSet
            key={`${item.slot.id}:${number}`}
            kind={kind}
            means={exercise.weight}
            item={item}
            number={number}
            logged={logged}
            last={last}
            gym={gym}
            timed={timed}
            askRir={askRir}
            hint={ui.hint?.slot === item.slot.id ? ui.hint.text : null}
            onLog={(values) => {
              setAdding(false);
              onLog(values);
            }}
          />
        )}
      </section>
    </>
  );
}

function NextSet({
  kind,
  means,
  item,
  number,
  logged,
  last,
  gym,
  timed,
  askRir,
  hint,
  onLog,
}: {
  kind: Gym['exercises'][string]['kind'];
  means: Gym['exercises'][string]['weight'];
  item: PlanItem;
  number: number;
  logged: LoggedSet[];
  last: LastTime | undefined;
  gym: Gym;
  timed: boolean;
  askRir: boolean;
  hint: string | null;
  onLog: (values: SetValues) => void;
}) {
  const [values, setValues] = useState<SetValues>(() =>
    prefill({ kind, units: gym.units, setNumber: number, earlier: logged, last, target: item.target, rir: item.rir, askRir }),
  );
  const [error, setError] = useState<string | null>(null);
  const needsWeight = asks(kind).weight && values.weight === null;
  const label = number > item.sets ? 'extra set' : number === item.sets && item.sets > 1 ? 'last set' : null;

  const submit = (v: SetValues) => {
    const checked = clean(kind, v);
    const wrong = problem(kind, checked);
    if (wrong) {
      setError(wrong);
      return;
    }
    onLog(checked);
  };

  return (
    <div className="next-set">
      <p className="next-set-title">
        <span className="next-set-number" aria-hidden="true">
          {number}
        </span>
        Set {number}
        {label && ` · ${label}`}
      </p>
      {timed ? (
        <>
          <Timer target={item.target} onDone={(seconds) => submit({ ...values, seconds: Math.min(seconds, kind === 'cardio' ? 10800 : 600) })} />
          <details className="type-time">
            <summary>Or enter the time</summary>
            <div className="type-time-body">
              <SetFields kind={kind} means={means} units={gym.units} target={item.target} values={values} onChange={(v) => { setValues(v); setError(null); }} askRir={false} />
              {error && (
                <p className="alert" role="alert">
                  {error}
                </p>
              )}
              <button type="button" className="button log-button" onClick={() => submit(values)}>
                Log set {number}
              </button>
            </div>
          </details>
        </>
      ) : (
        <>
          <SetFields kind={kind} means={means} units={gym.units} target={item.target} values={values} onChange={(v) => { setValues(v); setError(null); }} askRir={askRir} />
          {needsWeight && <p className="hint">Pick a weight you could lift for {item.rir ?? 2} more reps.</p>}
          {hint && !needsWeight && <p className="hint">{hint}</p>}
          {error && (
            <p className="alert" role="alert">
              {error}
            </p>
          )}
          <button type="button" className="button log-button" disabled={needsWeight} onClick={() => submit(values)}>
            Log set {number}
          </button>
        </>
      )}
    </div>
  );
}

function UpNext({ items, from, done, skipped }: { items: PlanItem[]; from: number; done: Map<number, number>; skipped: Set<number> }) {
  const next = [...items.slice(from + 1), ...items.slice(0, from)].filter((i) => !isDone(i, done, skipped)).slice(0, 2);
  if (next.length === 0) {
    return null;
  }
  return (
    <section>
      <h2 className="label">Up next</h2>
      <ul className="rows">
        {next.map((i) => (
          <li key={i.slot.id}>
            <span className="row-name">{i.slot.exercise.name}</span>
            <span className="muted small">{targetText(i.sets, i.target)}</span>
          </li>
        ))}
      </ul>
    </section>
  );
}

// Sheets

function Dialog({ title, onClose, children }: { title: string; onClose: () => void; children: ReactNode }) {
  const panel = useRef<HTMLDivElement>(null);
  useEffect(() => {
    panel.current?.focus();
    const key = (e: KeyboardEvent) => e.key === 'Escape' && onClose();
    document.addEventListener('keydown', key);
    return () => document.removeEventListener('keydown', key);
  }, [onClose]);
  return (
    <div className="overlay" onClick={onClose}>
      <div ref={panel} className="panel stack" role="dialog" aria-modal="true" aria-label={title} tabIndex={-1} onClick={(e) => e.stopPropagation()}>
        <div className="panel-head">
          <h2>{title}</h2>
          <button type="button" className="button--text" onClick={onClose}>
            Close
          </button>
        </div>
        {children}
      </div>
    </div>
  );
}

function ExerciseList({
  items,
  current,
  done,
  skipped,
  onGo,
  onSkip,
  onClose,
}: {
  items: PlanItem[];
  current: number | null;
  done: Map<number, number>;
  skipped: Set<number>;
  onGo: (slot: number) => void;
  onSkip: (slot: number) => void;
  onClose: () => void;
}) {
  return (
    <Dialog title="Exercises" onClose={onClose}>
      <ul className="rows exercise-list">
        {items.map((i, n) => {
          const count = done.get(i.slot.id) ?? 0;
          const isSkipped = skipped.has(i.slot.id);
          return (
            <li key={i.slot.id} className={i.slot.id === current ? 'is-current' : undefined}>
              <button type="button" className="row-button" onClick={() => onGo(i.slot.id)}>
                <span className="row-name">
                  {n + 1}. {i.slot.exercise.name}
                </span>
                <span className="muted small">
                  {isSkipped ? 'Skipped' : `${count} of ${i.sets} sets`}
                  {i.group !== null && ` · Superset ${i.group}`}
                </span>
              </button>
              {(count < i.sets || isSkipped) && (
                <button type="button" className="button--text" onClick={() => onSkip(i.slot.id)}>
                  {isSkipped ? 'Undo skip' : 'Skip'}
                </button>
              )}
            </li>
          );
        })}
      </ul>
    </Dialog>
  );
}

function Cues({ gym, slug, onClose }: { gym: Gym; slug: string; onClose: () => void }) {
  const exercise = gym.exercises[slug];
  if (!exercise) {
    return null;
  }
  return (
    <Dialog title={exercise.name} onClose={onClose}>
      {exercise.cues.length > 0 && (
        <>
          <h3 className="label">Form cues</h3>
          <ul className="cues">
            {exercise.cues.map((c) => (
              <li key={c}>{c}</li>
            ))}
          </ul>
        </>
      )}
      {exercise.instructions.length > 0 && (
        <>
          <h3 className="label">Step by step</h3>
          <ol className="steps">
            {exercise.instructions.map((s) => (
              <li key={s}>{s}</li>
            ))}
          </ol>
        </>
      )}
    </Dialog>
  );
}

function EditSet({ set, workout, items, gym, onClose }: { set: LoggedSet; workout: Workout; items: PlanItem[]; gym: Gym; onClose: () => void }) {
  const item = items.find((i) => i.slot.id === set.slot_id);
  const exercise = item ? gym.exercises[item.slot.exercise.slug] : undefined;
  const [values, setValues] = useState<SetValues>(set);
  const [error, setError] = useState<string | null>(null);
  if (!item || !exercise) {
    return null;
  }
  const save = () => {
    const checked = clean(exercise.kind, values);
    const wrong = problem(exercise.kind, checked);
    if (wrong) {
      setError(wrong);
      return;
    }
    editSet(workout.id, set.id, checked, isBest(exercise.kind, checked, earlier(gym, workout, items, exercise.slug, set.id).filter((s) => !('logged_at' in s) || (s as LoggedSet).logged_at < set.logged_at)));
    onClose();
  };
  return (
    <Dialog title={`${exercise.name}, set ${set.set}`} onClose={onClose}>
      <SetFields
        kind={exercise.kind}
        means={exercise.weight}
        units={gym.units}
        target={item.target}
        values={values}
        onChange={(v) => {
          setValues(v);
          setError(null);
        }}
        askRir={set.rir !== null}
      />
      {error && (
        <p className="alert" role="alert">
          {error}
        </p>
      )}
      <button type="button" className="button" onClick={save}>
        Save
      </button>
      <button
        type="button"
        className="button button--danger"
        onClick={() => {
          removeSet(workout.id, set.id);
          onClose();
        }}
      >
        Remove set {set.set}
      </button>
    </Dialog>
  );
}

// The log of a finished workout

function WorkoutLog({ workout, items, gym, fresh }: { workout: Workout; items: PlanItem[]; gym: Gym; fresh: boolean }) {
  const [note, setNote] = useState(workout.note ?? '');
  const [editing, setEditing] = useState<LoggedSet | null>(null);
  const heading = useRef<HTMLHeadingElement>(null);
  useEffect(() => {
    heading.current?.focus();
  }, []);
  const done = counts(workout.sets);
  const planned = items.reduce((n, i) => n + i.sets, 0);
  const skipped = items.filter((i) => (done.get(i.slot.id) ?? 0) === 0);
  const bests = workout.sets.filter((s) => s.best).slice(0, 3);
  const changed = note.trim() !== (workout.note ?? '');
  const date = parseDate(workout.done_on).toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long' });
  const nameOf = (slotId: number) => items.find((i) => i.slot.id === slotId)?.slot.exercise.name ?? '';
  const kindOf = (slotId: number) => gym.exercises[items.find((i) => i.slot.id === slotId)?.slot.exercise.slug ?? '']?.kind ?? 'weight_reps';

  const done_ = () => {
    if (changed) {
      finish(workout.id, note);
    }
    window.location.hash = '#/';
  };

  return (
    <main className="page">
      <nav className="top-nav">
        <a href={fresh ? '#/' : `#/week/${workout.week}`}>‹ {fresh ? 'Today' : `Week ${workout.week}`}</a>
      </nav>
      <header className="stack">
        <p className="eyebrow">
          Week {workout.week} · {date}
        </p>
        <h1 ref={heading} tabIndex={-1}>
          {fresh ? 'Workout done' : workout.session_name}
        </h1>
        {fresh && <p className="muted">{workout.session_name}</p>}
      </header>

      <section className="card summary">
        <dl className="summary-stats">
          {workout.started_at && workout.finished_at && (
            <div>
              <dt>Time</dt>
              <dd>{minutes(workout.started_at, workout.finished_at)}</dd>
            </div>
          )}
          <div>
            <dt>Sets</dt>
            <dd>
              {workout.sets.length} of {planned}
            </dd>
          </div>
        </dl>
        {workout.auto_finished && <p className="muted small">Finished by itself, 4 hours after the last set.</p>}
        {skipped.length > 0 && <p className="small">Skipped: {skipped.map((i) => i.slot.exercise.name).join(', ')}.</p>}
        {bests.length > 0 && (
          <ul className="bests">
            {bests.map((s) => (
              <li key={s.id}>
                <BestBadge />
                <span>
                  {nameOf(s.slot_id)}: {setText(kindOf(s.slot_id), s, gym.units)}
                </span>
              </li>
            ))}
          </ul>
        )}
      </section>

      <section className="stack">
        <label className="field">
          How did it go?
          <span className="hint">Optional. Your coach reads this at the end of the week.</span>
          <textarea rows={3} maxLength={500} value={note} onChange={(e) => setNote(e.target.value)} />
        </label>
        <p className="counter">{note.length} / 500</p>
        {!fresh && changed && (
          <button type="button" className="button button--soft" onClick={() => finish(workout.id, note)}>
            Save note
          </button>
        )}
      </section>

      <section className="stack">
        <h2 className="section-title">Sets</h2>
        {items
          .filter((i) => (done.get(i.slot.id) ?? 0) > 0)
          .map((i) => {
            const kind = kindOf(i.slot.id);
            return (
              <div key={i.slot.id} className="card log-exercise">
                <p className="log-exercise-name">{i.slot.exercise.name}</p>
                {workout.sets
                  .filter((s) => s.slot_id === i.slot.id)
                  .sort((a, b) => a.set - b.set)
                  .map((s) => (
                    <button key={s.id} type="button" className="set-row" onClick={() => setEditing(s)}>
                      <span className="set-number">Set {s.set}</span>
                      <span className="set-values">{setText(kind, s, gym.units)}</span>
                      {s.rir !== null && <span className="muted small">{s.rir === 4 ? '4+' : s.rir} left</span>}
                      {s.best && <BestBadge />}
                      <span className="visually-hidden">. Change or remove</span>
                    </button>
                  ))}
              </div>
            );
          })}
        <p className="muted small">Tap a set to fix a typo.</p>
      </section>

      {fresh && (
        <div className="actions">
          <button type="button" className="button" onClick={done_}>
            Done
          </button>
        </div>
      )}
      {editing && <EditSet set={editing} workout={workout} items={items} gym={gym} onClose={() => setEditing(null)} />}
    </main>
  );
}

// Words

function shortDate(iso: string): string {
  return parseDate(iso).toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short' });
}

function restText(seconds: number): string {
  return seconds < 60 ? `0:${String(seconds).padStart(2, '0')}` : clock(seconds);
}
