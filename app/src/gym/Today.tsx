import { useState, type FormEvent } from 'react';
import { repeatProgram, type CurrentProgram, type DayWorkout, type Program, type ProgramSession } from '../api';
import { addDays, longDate, message, mondayOf, parseDate } from '../lib';
import { counts, isDone, plan } from './rules';
import { Tick } from './marks';
import { dayWorkout, useGym } from './store';

const WEEKS = 4;

type Entry = { session: ProgramSession; date: string | null; workout: DayWorkout | null };

/** Where the program is today: before it starts, a week of it, or after its four weeks. */
export type ProgramDay = { phase: 'before' } | { phase: 'after' } | { phase: 'week'; week: number };

export function programDay(program: Program, today: string): ProgramDay {
  const start = program.start_date;
  if (start === null || today < start) {
    return { phase: 'before' };
  }
  const days = Math.round((parseDate(today).getTime() - parseDate(start).getTime()) / 86_400_000);
  const week = Math.floor(days / 7) + 1;
  return week > WEEKS ? { phase: 'after' } : { phase: 'week', week };
}

/** A week's sessions with their dates and workouts. The bonus is in its own week only. */
export function weekEntries(program: Program, week: number): Entry[] {
  const days = program.weeks[week - 1]?.days ?? [];
  return program.sessions
    .filter((s) => s.only_week === null || s.only_week === week)
    .map((session) => ({
      session,
      date: days.find((d) => d.session_id === session.id)?.date ?? null,
      workout: dayWorkout(program, session.id, week),
    }));
}

/**
 * The Today card, above the week: what to do now. Its one yellow item is today's session not
 * yet done (docs/DESIGN.md).
 */
export function Today({
  program,
  today,
  onChange,
  onNewProgram,
}: {
  program: Program;
  today: string;
  onChange: (current: CurrentProgram) => void;
  onNewProgram: () => void;
}) {
  const gym = useGym();
  const day = programDay(program, today);

  if (day.phase === 'before') {
    return (
      <section className="card stack today">
        <p className="label">Today</p>
        <p className="today-title">Your program starts {program.start_date ? longDate(parseDate(program.start_date)) : 'soon'}.</p>
        <p className="muted small">Each session opens here on its day, ready to start.</p>
      </section>
    );
  }
  if (day.phase === 'after') {
    return <Finished program={program} onChange={onChange} onNewProgram={onNewProgram} />;
  }

  const entries = weekEntries(program, day.week);
  const open = entries.find((e) => e.workout?.status === 'open');
  const todays = entries.filter((e) => e.date === today);
  const todo = todays.find((e) => e.workout === null && !e.session.optional) ?? todays.find((e) => e.workout === null);
  const doneToday = entries.filter((e) => e.workout?.status === 'finished' && e.workout.done_on === today);
  const later = nextSession(program, day.week, today, entries);
  const others = entries.filter((e) => e.workout === null && e !== todo);
  const label = `Week ${day.week}`;

  let main;
  if (open?.workout) {
    const workout = gym.workouts[open.workout.id];
    const items = plan(open.session, program.weeks[day.week - 1]);
    const done = workout ? counts(workout.sets) : new Map<number, number>();
    const finished = items.filter((i) => isDone(i, done, new Set())).length;
    main = (
      <section className="card stack today">
        <p className="label">In progress · {label}</p>
        <p className="today-title">{open.session.name}</p>
        <p className="muted small">
          {workout
            ? `${finished} of ${items.length} exercises · ${sets(workout.sets.length)} logged`
            : `${sets(open.workout.sets)} logged`}
        </p>
        <a className="button button--link" href={`#/workout/${open.workout.id}`}>
          Carry on
        </a>
      </section>
    );
  } else if (todo) {
    main = (
      <section className="card stack today today--up">
        <p className="label">Today · {label}</p>
        <div>
          <p className="today-title">{todo.session.name}</p>
          <p className="small">{todo.session.focus}</p>
        </div>
        <p className="small">
          About {todo.session.minutes} min · {exercises(todo.session.slots.length)}
          {todo.session.optional && ' · Optional'}
        </p>
        <a className="button button--ink button--link" href={`#/session/${todo.session.id}/week/${day.week}`}>
          Start
        </a>
      </section>
    );
  } else if (doneToday.length > 0) {
    const last = doneToday[doneToday.length - 1]!;
    main = (
      <section className="card stack today">
        <p className="label">Today · {label}</p>
        <p className="today-title today-done">
          <span className="tick" aria-hidden="true">
            <Tick />
          </span>
          Done: {last.session.name}
        </p>
        <p className="muted small">{doneSummary(last.workout!)}</p>
        {later && <p className="small">Next: {later}.</p>}
        <a className="button--text button--inline" href={`#/workout/${last.workout!.id}`}>
          See the log
        </a>
      </section>
    );
  } else {
    main = (
      <section className="card stack today">
        <p className="label">Today · {label}</p>
        <p className="today-title">Rest day.</p>
        {later && <p className="small">Next: {later}.</p>}
      </section>
    );
  }

  return (
    <>
      {main}
      {others.length > 0 && (
        <section className="stack">
          <h2 className="section-title">Also this week</h2>
          <ul className="also">
            {others.map((e) => (
              <li key={e.session.id}>
                <span className="also-main">
                  <span className="session-name">
                    {e.session.name}
                    {e.session.optional && <span className="pill pill--inline">Optional</span>}
                  </span>
                  <span className="muted small">
                    {e.date ? parseDate(e.date).toLocaleDateString(undefined, { weekday: 'long' }) : ''}
                    {e.date && e.date < today ? ', not done yet' : ''} · about {e.session.minutes} min
                  </span>
                </span>
                <a className="button button--soft button--small button--link" href={`#/session/${e.session.id}/week/${day.week}`}>
                  Start
                </a>
              </li>
            ))}
          </ul>
          <p className="muted small">Missed a day? Any session can be done on any day of its week.</p>
        </section>
      )}
    </>
  );
}

/** "Lower B, Thursday": the next training session after today, this week or next. */
function nextSession(program: Program, week: number, today: string, entries: Entry[]): string | null {
  const ahead = entries.find((e) => !e.session.optional && e.workout === null && e.date !== null && e.date > today);
  if (ahead?.date) {
    return `${ahead.session.name}, ${parseDate(ahead.date).toLocaleDateString(undefined, { weekday: 'long' })}`;
  }
  if (week >= WEEKS) {
    return null;
  }
  // Next week's: with the date, so "Monday" is not read as this week's Monday in the list below.
  const next = weekEntries(program, week + 1).find((e) => !e.session.optional);
  return next?.date
    ? `${next.session.name}, ${parseDate(next.date).toLocaleDateString(undefined, { weekday: 'long', month: 'short', day: 'numeric' })}`
    : null;
}

function sets(n: number): string {
  return `${n} set${n === 1 ? '' : 's'}`;
}

function exercises(n: number): string {
  return `${n} exercise${n === 1 ? '' : 's'}`;
}

/** "52 min · 18 sets". */
export function doneSummary(workout: DayWorkout): string {
  const parts = [];
  if (workout.started_at && workout.finished_at) {
    parts.push(minutes(workout.started_at, workout.finished_at));
  }
  parts.push(sets(workout.sets));
  return parts.join(' · ');
}

export function minutes(from: string, to: string): string {
  const m = Math.round((Date.parse(to) - Date.parse(from)) / 60_000);
  return m < 1 ? 'under a minute' : `${m} min`;
}

/** After week 4: run it again, or make a new program. */
function Finished({
  program,
  onChange,
  onNewProgram,
}: {
  program: Program;
  onChange: (current: CurrentProgram) => void;
  onNewProgram: () => void;
}) {
  const [asking, setAsking] = useState(false);
  const [week, setWeek] = useState<'this' | 'next'>('next');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const thisMonday = mondayOf(new Date());

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setBusy(true);
    setError(null);
    try {
      const again = await repeatProgram(program.id, week);
      onChange({ program: again.program, failure: null });
      window.location.hash = '#/';
    } catch (e) {
      setError(message(e));
      setBusy(false);
    }
  };

  return (
    <section className="card stack today">
      <p className="label">Four weeks done</p>
      <p className="today-title">You have finished your 4 weeks.</p>
      <p className="small">
        Run it again: the same sessions for another 4 weeks, starting from the weights you reached. Or make a new
        program from your answers.
      </p>
      {asking ? (
        <form className="stack" onSubmit={submit}>
          <fieldset className="choices">
            <legend className="sheet-title">When do you want to start?</legend>
            <label className="choice">
              <input type="radio" name="again" checked={week === 'this'} onChange={() => setWeek('this')} />
              <span>
                This week
                <span className="choice-note">From {longDate(thisMonday)}</span>
              </span>
            </label>
            <label className="choice">
              <input type="radio" name="again" checked={week === 'next'} onChange={() => setWeek('next')} />
              <span>
                Next week
                <span className="choice-note">From {longDate(addDays(thisMonday, 7))}</span>
              </span>
            </label>
          </fieldset>
          {error !== null && (
            <p className="alert" role="alert">
              {error}
            </p>
          )}
          <button type="submit" className="button" disabled={busy}>
            {busy ? 'Starting…' : 'Run it again'}
          </button>
          <button type="button" className="button--text" onClick={() => setAsking(false)}>
            Cancel
          </button>
        </form>
      ) : (
        <div className="stack">
          <button type="button" className="button" onClick={() => setAsking(true)}>
            Run it again
          </button>
          <button type="button" className="button button--soft" onClick={onNewProgram}>
            Make a new program
          </button>
        </div>
      )}
    </section>
  );
}
