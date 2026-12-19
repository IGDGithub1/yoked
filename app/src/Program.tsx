import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import {
  ApiError,
  getCurrentProgram,
  getExercise,
  getProgram,
  makeProgram,
  reviseProgram,
  startProgram,
  type Answer,
  type CurrentProgram,
  type Exercise,
  type Program,
  type ProgramSession,
  type ProgramSlot,
  type ProgramWeek,
  type Quiz,
  type Target,
  type User,
} from './api';
import {
  addDays,
  currentWeek,
  DAY_NAMES,
  isoDate,
  longDate,
  message,
  mondayOf,
  parseDate,
  perSide,
  useFocusOnMount,
  useRoute,
  weekNumber,
  weekRange,
} from './lib';
import { YourSets } from './gym/History';
import { load as loadGym, start as startWorkout, dayWorkout, useGym } from './gym/store';
import { programDay, Today } from './gym/Today';
import { WorkoutRoute } from './gym/Workout';
import { QaPreview } from './QaPreview';
import { SaveStatus, waitingWords } from './gym/SaveStatus';
import { targetText } from './gym/rules';
import { EffortNote, ExerciseSheet } from './ExerciseSheet';
import { InfoIcon, Sheet } from './Sheet';

/**
 * Everything about the program once the quiz is done: making it, the draft, and the week,
 * session and exercise views.
 *
 * Views are addressed by the URL hash, so the phone's back button works:
 *   #/                       home: this week, or the draft, or making one
 *   #/week/2                 home on another week
 *   #/session/14/week/2      one session, with week 2's sets and effort
 *   #/exercise/back-squat    one exercise
 *   #/workout/{id}           a workout: the gym screen while it is open, its log once finished
 *   #/workout/{id}/done      the log just after finishing
 */

const POLL_MS = 4000;
const NOTE_LENGTH = 500;

type Props = {
  user: User;
  quiz: Quiz;
  onChangeAnswers: () => void;
  onSignOut: () => void;
};

export function ProgramArea({ user, quiz, onChangeAnswers, onSignOut }: Props) {
  const route = useRoute();
  const [current, setCurrent] = useState<CurrentProgram | null>(null);
  const [error, setError] = useState<string | null>(null);

  const load = () => {
    setError(null);
    getCurrentProgram()
      .then(setCurrent)
      .catch((e: unknown) => setError(message(e)));
  };
  useEffect(load, []);

  // A started program: fetch the gym data, and fetch both again whenever you come back to the
  // week, so it shows what was just done.
  const active = current?.program?.status === 'active';
  const routeKey = route.join('/');
  const seen = useRef(routeKey);
  useEffect(() => {
    if (active) {
      void loadGym();
    }
  }, [active]);
  useEffect(() => {
    if (seen.current === routeKey) {
      return;
    }
    seen.current = routeKey;
    if (active && (route[0] === undefined || route[0] === 'week')) {
      void loadGym();
      getCurrentProgram()
        .then(setCurrent)
        .catch(() => {
          // The copy on screen stays; the next visit tries again.
        });
    }
  }, [routeKey]);

  // While a program is being made, ask how it is going every few seconds.
  const generatingId = current?.program?.status === 'generating' ? current.program.id : null;
  useEffect(() => {
    if (generatingId === null) {
      return;
    }
    let stopped = false;
    let timer = 0;
    const poll = () => {
      getProgram(generatingId)
        .then(({ program }) => {
          if (stopped) {
            return;
          }
          if (program.status === 'generating') {
            timer = window.setTimeout(poll, POLL_MS);
          } else {
            load();
          }
        })
        .catch(() => {
          // A dropped connection on a phone is normal: keep asking.
          if (!stopped) {
            timer = window.setTimeout(poll, POLL_MS * 2);
          }
        });
    };
    timer = window.setTimeout(poll, POLL_MS);
    return () => {
      stopped = true;
      window.clearTimeout(timer);
    };
  }, [generatingId]);

  if (error !== null && current === null) {
    return (
      <main className="page page--centered">
        <p className="alert" role="alert">
          {error}
        </p>
        <button type="button" className="button button--soft" onClick={load}>
          Try again
        </button>
      </main>
    );
  }
  if (current === null) {
    return <main className="page" aria-busy="true" />;
  }

  const program = current.program;
  const [view, id, part, weekPart] = route;
  if (view === 'exercise' && id) {
    return <ExerciseView slug={id} />;
  }
  if (view === 'workout' && id && program) {
    return <WorkoutRoute id={id} fresh={part === 'done'} program={program} />;
  }
  if (view === 'session' && program && id) {
    const session = program.sessions.find((s) => s.id === Number(id));
    if (session) {
      return <SessionView program={program} session={session} week={weekNumber(weekPart, program)} />;
    }
  }

  return (
    <Home
      user={user}
      quiz={quiz}
      current={current}
      week={view === 'week' ? weekNumber(id, program) : null}
      onChange={setCurrent}
      onChangeAnswers={onChangeAnswers}
      onSignOut={onSignOut}
    />
  );
}

function Home({
  user,
  quiz,
  current,
  week,
  onChange,
  onChangeAnswers,
  onSignOut,
}: {
  user: User;
  quiz: Quiz;
  current: CurrentProgram;
  week: number | null;
  onChange: (current: CurrentProgram) => void;
  onChangeAnswers: () => void;
  onSignOut: () => void;
}) {
  const { program, failure } = current;
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const { queue } = useGym();
  const [leaving, setLeaving] = useState(false);
  // Changes not sent yet are kept, but signing out should not be how anyone finds that out.
  const signOut = () => (queue.length > 0 ? setLeaving(true) : onSignOut());

  const make = async () => {
    setBusy(true);
    setError(null);
    try {
      const made = await makeProgram();
      onChange({ program: made.program, failure: null });
    } catch (e) {
      setError(message(e));
    } finally {
      setBusy(false);
    }
  };

  let body: ReactNode;
  if (program === null) {
    body = (
      <Ready
        quiz={quiz}
        failure={failure}
        error={error}
        busy={busy}
        onMake={make}
        onChangeAnswers={onChangeAnswers}
      />
    );
  } else if (program.status === 'generating') {
    body = <Making revision={program.revises_id !== null} />;
  } else if (program.status === 'draft') {
    body = <Draft program={program} failure={failure} onChange={onChange} />;
  } else {
    body = <Active program={program} week={week} onChange={onChange} onNewProgram={onChangeAnswers} />;
  }

  return (
    <main className="page">
      <header className="home-header">
        <div>
          <p className="eyebrow">Your program</p>
          <h1>Hi, {user.display_name}</h1>
        </div>
        <button type="button" className="button--text" onClick={signOut}>
          Sign out
        </button>
      </header>
      {leaving && queue.length > 0 && (
        <div className="note signing-out" role="alert">
          <p>
            {waitingWords(queue)} on this phone have not been sent yet. If you sign out, they wait here
            and are sent the next time you sign in as {user.email}.
          </p>
          <button type="button" className="button" onClick={() => setLeaving(false)}>
            Stay signed in
          </button>
          <button type="button" className="button button--soft" onClick={onSignOut}>
            Sign out anyway
          </button>
        </div>
      )}
      <SaveStatus />
      {body}
      {program !== null && program.status !== 'generating' && (
        <section className="card stack">
          <h2>Your answers</h2>
          <p className="muted">{summary(quiz)}</p>
          {failure !== null && !failure.revision && (
            <p className="alert" role="alert">
              {failure.message}
            </p>
          )}
          {error !== null && (
            <p className="alert" role="alert">
              {error}
            </p>
          )}
          <div className="row-actions">
            <button type="button" className="button button--soft" onClick={onChangeAnswers}>
              Change answers
            </button>
            <button type="button" className="button button--soft" onClick={make} disabled={busy}>
              {busy ? 'Starting…' : failure !== null && !failure.revision ? 'Try again' : 'New program'}
            </button>
          </div>
          <p className="muted small">
            A new program is made from your answers as they are now. Your current one stays until you start the new
            one.
          </p>
        </section>
      )}
      {program !== null && program.status !== 'generating' && <QaPreview email={user.email} />}
    </main>
  );
}

/** Answers in, no program yet: make one, or go back to the answers. */
function Ready({
  quiz,
  failure,
  error,
  busy,
  onMake,
  onChangeAnswers,
}: {
  quiz: Quiz;
  failure: CurrentProgram['failure'];
  error: string | null;
  busy: boolean;
  onMake: () => void;
  onChangeAnswers: () => void;
}) {
  return (
    <section className="card stack">
      <p>
        <span className="badge">Answers in</span>
      </p>
      <h2>Your coach has what it needs</h2>
      <p className="muted">{summary(quiz)}</p>
      {failure !== null && (
        <p className="alert" role="alert">
          {failure.message}
        </p>
      )}
      {error !== null && (
        <p className="alert" role="alert">
          {error}
        </p>
      )}
      <p>Your coach writes a four-week program from your answers. It takes a minute or two.</p>
      <button type="button" className="button" onClick={onMake} disabled={busy}>
        {busy ? 'Starting…' : failure === null ? 'Make my program' : 'Try again'}
      </button>
      <button type="button" className="button--text" onClick={onChangeAnswers}>
        Change answers
      </button>
    </section>
  );
}

function Making({ revision }: { revision: boolean }) {
  return (
    <section className="card stack" aria-live="polite" aria-busy="true">
      <h2>{revision ? 'Revising your program' : 'Making your program'}</h2>
      <div className="progress progress--working" aria-hidden="true">
        <span />
      </div>
      <p>Your coach is choosing exercises and checking that everything fits your time and equipment.</p>
      <p className="muted">This usually takes a minute or two. You can leave and come back: it carries on without you.</p>
    </section>
  );
}

function Draft({
  program,
  failure,
  onChange,
}: {
  program: Program;
  failure: CurrentProgram['failure'];
  onChange: (current: CurrentProgram) => void;
}) {
  const [sheet, setSheet] = useState<'none' | 'start' | 'revise'>('none');

  return (
    <>
      {failure?.revision === true && (
        <p className="alert" role="alert">
          {failure.message}
        </p>
      )}
      <section className="card stack">
        <p className="label">Draft</p>
        <h2>Your program</h2>
        {program.rationale && <p>{program.rationale}</p>}
        {program.revision_note && (
          <p className="muted small">You asked: “{program.revision_note}”</p>
        )}
      </section>

      <section className="stack">
        <h2 className="section-title">Each week</h2>
        <SessionList program={program} week={program.weeks[0] ?? null} everyWeek />
      </section>

      <section className="card">
        <h2 className="section-title">Four weeks</h2>
        <ol className="weeks">
          {program.weeks.map((w) => (
            <li key={w.number}>
              <span className="weeks-number">Week {w.number}</span>
              <span>
                <strong>{w.label}</strong>
                <span className="muted small"> {w.note}</span>
                {hasCardioDays(program) && <span className="muted small"> Cardio days: {w.cardio_note}</span>}
              </span>
            </li>
          ))}
        </ol>
      </section>

      {sheet === 'start' && <StartSheet program={program} onCancel={() => setSheet('none')} onChange={onChange} />}
      {sheet === 'revise' && <ReviseSheet program={program} onCancel={() => setSheet('none')} onChange={onChange} />}
      {sheet === 'none' && (
        <div className="actions">
          <button type="button" className="button" onClick={() => setSheet('start')}>
            Start this program
          </button>
          <button type="button" className="button button--soft" onClick={() => setSheet('revise')}>
            Not quite
          </button>
        </div>
      )}
    </>
  );
}

function StartSheet({
  program,
  onCancel,
  onChange,
}: {
  program: Program;
  onCancel: () => void;
  onChange: (current: CurrentProgram) => void;
}) {
  const [week, setWeek] = useState<'this' | 'next'>('next');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const thisMonday = mondayOf(new Date());
  const nextMonday = addDays(thisMonday, 7);
  const form = useRef<HTMLFormElement>(null);
  useEffect(() => {
    form.current?.scrollIntoView({ block: 'center', behavior: 'smooth' });
  }, []);

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setBusy(true);
    setError(null);
    try {
      const started = await startProgram(program.id, week);
      onChange({ program: started.program, failure: null });
      window.location.hash = '#/';
      window.scrollTo(0, 0);
    } catch (e) {
      setError(message(e));
      setBusy(false);
    }
  };

  return (
    <form ref={form} className="card stack sheet" onSubmit={submit}>
      <h2>When do you want to start?</h2>
      <fieldset className="choices">
        <legend className="visually-hidden">Start</legend>
        <label className="choice">
          <input type="radio" name="week" checked={week === 'next'} onChange={() => setWeek('next')} />
          <span>
            Next week
            <span className="choice-note">From {longDate(nextMonday)}</span>
          </span>
        </label>
        <label className="choice">
          <input type="radio" name="week" checked={week === 'this'} onChange={() => setWeek('this')} />
          <span>
            This week
            <span className="choice-note">From {longDate(thisMonday)}, so this week is week 1</span>
          </span>
        </label>
      </fieldset>
      {error !== null && (
        <p className="alert" role="alert">
          {error}
        </p>
      )}
      <button type="submit" className="button" disabled={busy}>
        {busy ? 'Starting…' : 'Start'}
      </button>
      <button type="button" className="button--text" onClick={onCancel}>
        Cancel
      </button>
    </form>
  );
}

function ReviseSheet({
  program,
  onCancel,
  onChange,
}: {
  program: Program;
  onCancel: () => void;
  onChange: (current: CurrentProgram) => void;
}) {
  const [note, setNote] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const field = useRef<HTMLTextAreaElement>(null);
  useEffect(() => {
    field.current?.focus({ preventScroll: true });
    field.current?.scrollIntoView({ block: 'center', behavior: 'smooth' });
  }, []);

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (note.trim() === '') {
      setError('Say what should change.');
      return;
    }
    setBusy(true);
    setError(null);
    try {
      const revised = await reviseProgram(program.id, note.trim());
      onChange({ program: revised.program, failure: null });
      window.scrollTo(0, 0);
    } catch (e) {
      setError(message(e));
      setBusy(false);
    }
  };

  return (
    <form className="card stack sheet" onSubmit={submit} noValidate>
      <label className="field">
        <span className="sheet-title">What should change?</span>
        <span className="hint">
          For example: “No barbell squats, my knees don’t like them” or “More upper body”.
        </span>
        <textarea
          ref={field}
          rows={4}
          maxLength={NOTE_LENGTH}
          value={note}
          onChange={(e) => setNote(e.target.value)}
        />
      </label>
      <p className="counter">
        {note.length} / {NOTE_LENGTH}
      </p>
      {error !== null && (
        <p className="alert" role="alert">
          {error}
        </p>
      )}
      <button type="submit" className="button" disabled={busy}>
        {busy ? 'Sending…' : 'Revise my program'}
      </button>
      <button type="button" className="button--text" onClick={onCancel}>
        Cancel
      </button>
    </form>
  );
}

/** A started program: what to do today, then a week at a time. */
function Active({
  program,
  week: chosen,
  onChange,
  onNewProgram,
}: {
  program: Program;
  week: number | null;
  onChange: (current: CurrentProgram) => void;
  onNewProgram: () => void;
}) {
  const today = isoDate(new Date());
  const current = currentWeek(program, today);
  const number = chosen ?? current;
  const week = program.weeks[number - 1] ?? program.weeks[0];
  if (!week) {
    return null;
  }
  const start = program.start_date;
  const notStarted = start !== null && today < start;
  const [about, setAbout] = useState(false);

  return (
    <>
      <Today program={program} today={today} onChange={onChange} onNewProgram={onNewProgram} />
      <nav className="week-tabs" aria-label="Weeks">
        {program.weeks.map((w) => (
          <a
            key={w.number}
            href={`#/week/${w.number}`}
            className="week-tab"
            aria-current={w.number === week.number ? 'page' : undefined}
          >
            Week {w.number}
            {w.number === current && !notStarted && <span className="visually-hidden"> (this week)</span>}
          </a>
        ))}
      </nav>
      <section className="stack">
        <WeekLine week={week} onOpen={() => setAbout(true)} />
        <SessionList program={program} week={week} today={today} />
      </section>
      {about && <WeekSheet program={program} week={week} kind="program" onClose={() => setAbout(false)} />}
      {program.rationale && (
        <details className="card">
          <summary>About this program</summary>
          <p>{program.rationale}</p>
        </details>
      )}
    </>
  );
}

/**
 * The week's sessions in day order, each a link to its exercises. A session for one week only
 * (the bonus) shows in that week, or always with `everyWeek`, for the overview of a draft.
 */
function SessionList({
  program,
  week,
  today,
  everyWeek = false,
}: {
  program: Program;
  week: ProgramWeek | null;
  today?: string;
  everyWeek?: boolean;
}) {
  useGym(); // workouts done on this phone show at once
  const dates = new Map(week?.days.map((d) => [d.session_id, d.date]) ?? []);
  const shown = program.sessions.filter((s) => s.only_week === null || everyWeek || s.only_week === week?.number);
  const started = program.status === 'active' && week !== null && !everyWeek;
  // A session never done says so, in grey: "Not done yet" while its week lasts, "Not done" after.
  const over = week?.starts_on != null && today !== undefined && isoDate(addDays(parseDate(week.starts_on), 7)) <= today;
  return (
    <>
      {everyWeek && <p className="muted small">{weekSummary(program)}</p>}
      <ul className="sessions">
        {shown.map((session) => {
          const date = dates.get(session.id) ?? null;
          const isToday = date !== null && date === today;
          const workout = started && week ? dayWorkout(program, session.id, week.number) : null;
          const href = workout ? `#/workout/${workout.id}` : `#/session/${session.id}/week/${session.only_week ?? week?.number ?? 1}`;
          return (
            <li key={session.id} className={isToday ? 'is-today' : undefined}>
              <a className="session-link" href={href}>
                <span className="session-day">
                  {date ? (
                    <>
                      {parseDate(date).toLocaleDateString(undefined, { weekday: 'short' })}
                      <span className="session-date">
                        {parseDate(date).toLocaleDateString(undefined, { day: 'numeric', month: 'short' })}
                      </span>
                    </>
                  ) : (
                    (DAY_NAMES[session.weekday - 1] ?? '')
                  )}
                </span>
                <span className="session-main">
                  <span className="session-name">
                    {!session.optional && <span className="code">{session.code}</span>} {session.name}
                    {session.optional && (
                      <span className="pill pill--inline">
                        {session.only_week === null ? 'Optional' : everyWeek ? `Bonus · week ${session.only_week}` : 'Bonus'}
                      </span>
                    )}
                    {isToday && <span className="pill pill--inline">Today</span>}
                  </span>
                  <span className="muted small">
                    {/* A started week keeps to the time: the focus is on the session's page. */}
                    {started ? `About ${session.minutes} min` : `${session.focus} · about ${session.minutes} min`}
                  </span>
                  {workout?.status === 'finished' && (
                    <span className="session-status session-status--done">
                      <span className="tick-mark" aria-hidden="true">
                        ✓
                      </span>
                      Done {parseDate(workout.done_on).toLocaleDateString(undefined, { weekday: 'long' })}
                    </span>
                  )}
                  {workout?.status === 'open' && <span className="session-status">In progress</span>}
                  {started && !workout && !session.optional && (over || (date !== null && today !== undefined && date < today)) && (
                    <span className="session-status session-status--missed">{over ? 'Not done' : 'Not done yet'}</span>
                  )}
                </span>
                <span className="chevron" aria-hidden="true">
                  ›
                </span>
              </a>
            </li>
          );
        })}
      </ul>
    </>
  );
}

/**
 * "4 training days: 2 lifting, 2 cardio. Plus 1 optional easy cardio day, and an optional bonus
 * session in week 3."
 */
function weekSummary(program: Program): string {
  const days = program.sessions.filter((s) => !s.optional);
  const cardio = days.filter((s) => s.kind === 'cardio').length;
  const easy = program.sessions.filter((s) => s.optional && s.only_week === null).length;
  const bonus = program.sessions.find((s) => s.only_week !== null);
  const count = (n: number, what: string) => `${n} ${what}${n === 1 ? '' : 's'}`;
  const extras = [
    easy > 0 ? count(easy, 'optional easy cardio day') : null,
    bonus ? `an optional bonus session in week ${bonus.only_week}` : null,
  ].filter((part) => part !== null);
  return (
    (cardio === 0
      ? `${count(days.length, 'training day')}.`
      : `${count(days.length, 'training day')}: ${days.length - cardio} lifting, ${cardio} cardio.`) +
    (extras.length > 0 ? ` Plus ${extras.join(', and ')}.` : '')
  );
}

function hasCardioDays(program: Program): boolean {
  return program.sessions.some((s) => s.kind === 'cardio' && !s.optional);
}

function SessionView({ program, session, week: number }: { program: Program; session: ProgramSession; week: number }) {
  const week = program.weeks[number - 1] ?? program.weeks[0];
  const heading = useFocusOnMount();
  const [sheet, setSheet] = useState<{ kind: 'week' } | { kind: 'exercise'; slot: ProgramSlot } | null>(null);
  if (!week) {
    return null;
  }
  const targets = new Map(week.targets.map((t) => [t.slot_id, t]));
  const date = week.days.find((d) => d.session_id === session.id)?.date ?? null;
  // The bonus is optional too, and can be a cardio session: check for it first.
  const bonus = session.only_week !== null;
  const easy = !bonus && session.kind === 'cardio' && session.optional;
  const cardioDay = !bonus && session.kind === 'cardio' && !session.optional;
  const eyebrow = easy ? 'Easy cardio' : bonus ? 'Bonus session' : `Session ${session.code}`;
  // It can be started in its own week, while the program is running.
  const today = isoDate(new Date());
  const day = program.status === 'active' ? programDay(program, today) : null;
  const startable = day?.phase === 'week' && day.week === week.number;
  const workout = startable ? dayWorkout(program, session.id, week.number) : null;
  const begin = () => {
    const id = startWorkout(program, session.id, week.number, today);
    window.location.hash = `#/workout/${id}`;
  };

  return (
    <main className="page">
      <nav className="top-nav">
        <a href={program.status === 'active' ? `#/week/${week.number}` : '#/'}>‹ {program.status === 'active' ? `Week ${week.number}` : 'Your program'}</a>
      </nav>
      <header className="stack">
        <p className="eyebrow">
          {eyebrow} ·{' '}
          {date ? longDate(parseDate(date)) : DAY_NAMES[session.weekday - 1]}
        </p>
        <h1 ref={heading} tabIndex={-1}>
          {session.name}
        </h1>
        <p className="muted">
          {session.focus} · about {session.minutes} min
        </p>
      </header>

      {easy ? (
        // The same every week, and none of the lifting advice applies.
        <p className="muted">Optional: an easy session on a day off from lifting. Skip it if you need the rest.</p>
      ) : bonus ? (
        // In one week only, so no week tabs.
        <>
          <p className="muted">Optional: an extra session in your hardest week, if you feel up to it.</p>
          <WeekLine week={week} onOpen={() => setSheet({ kind: 'week' })} />
        </>
      ) : (
        <>
          <nav className="week-tabs" aria-label="Weeks">
            {program.weeks.map((w) => (
              <a
                key={w.number}
                href={`#/session/${session.id}/week/${w.number}`}
                className="week-tab"
                aria-current={w.number === week.number ? 'page' : undefined}
              >
                Week {w.number}
              </a>
            ))}
          </nav>
          <WeekLine week={week} onOpen={() => setSheet({ kind: 'week' })} />
        </>
      )}

      <ol className="slots">
        {!easy && (
          <li className="slot slot--warm-up">
            <span className="slot-title">Warm-up · about 5 min</span>
            <p className="muted small">Easy cardio, then a light set of your first exercise.</p>
          </li>
        )}
        {session.slots.map((slot) => {
          const planned = targets.get(slot.id);
          return (
            <SlotRow
              key={slot.id}
              slot={slot}
              sets={planned?.sets ?? slot.sets}
              target={planned ? { ...slot.target, min: planned.min, max: planned.max } : slot.target}
              onOpen={() => setSheet({ kind: 'exercise', slot })}
            />
          );
        })}
      </ol>

      {startable && (
        <div className="actions">
          {workout === null && (
            <button type="button" className="button" onClick={begin}>
              Start workout
            </button>
          )}
          {workout?.status === 'open' && (
            <a className="button button--link" href={`#/workout/${workout.id}`}>
              Carry on
            </a>
          )}
          {workout?.status === 'finished' && (
            <a className="button button--soft button--link" href={`#/workout/${workout.id}`}>
              See the log
            </a>
          )}
        </div>
      )}

      {sheet?.kind === 'week' && (
        <WeekSheet program={program} week={week} kind={cardioDay ? 'cardio' : 'lifting'} session={session} onClose={() => setSheet(null)} />
      )}
      {sheet?.kind === 'exercise' && (
        <ExerciseSheet slug={sheet.slot.exercise.slug} name={sheet.slot.exercise.name} note={sheet.slot.note} onClose={() => setSheet(null)} />
      )}
    </main>
  );
}

/** "Week 2: Build", with an i: what the week asks for is in a sheet. */
function WeekLine({ week, onOpen }: { week: ProgramWeek; onOpen: () => void }) {
  return (
    <button type="button" className="week-line" onClick={onOpen}>
      <span className="week-line-text">
        <span className="section-title">
          Week {week.number}: {week.label}
        </span>
        {week.starts_on && <span className="muted small">{weekRange(week.starts_on)}</span>}
      </span>
      <InfoIcon />
      <span className="visually-hidden">: what this week asks for</span>
    </button>
  );
}

/**
 * What a week asks for, read once and then out of the way: the week's note, what the effort
 * words mean, and, on the home screen, how the week is laid out.
 */
function WeekSheet({
  program,
  week,
  kind,
  session,
  onClose,
}: {
  program: Program;
  week: ProgramWeek;
  /** A lifting session's page, a cardio day's page, or the program's week on the home screen. */
  kind: 'lifting' | 'cardio' | 'program';
  session?: ProgramSession;
  onClose: () => void;
}) {
  const slots = new Set((session ? session.slots : program.sessions.flatMap((s) => s.slots)).map((s) => s.id));
  const targets = week.targets.filter((t) => slots.has(t.slot_id));
  const rir = targets.find((t) => t.rir !== null)?.rir ?? null;
  const allOut = targets.some((t) => t.all_out === true);
  return (
    <Sheet title={`Week ${week.number}: ${week.label}`} onClose={onClose}>
      <p>{kind === 'cardio' ? week.cardio_note : week.note}</p>
      {kind === 'program' && hasCardioDays(program) && <p>Cardio days: {week.cardio_note}</p>}
      {week.number === 1 && kind !== 'cardio' && (
        <p>Week 1 finds your weights. Start light. If a set leaves more than 3 reps to spare, add weight for the next one.</p>
      )}
      {kind !== 'cardio' && <EffortNote rir={rir} allOut={allOut} some />}
      {kind === 'program' && (
        <section className="stack-s">
          <h3 className="label">This week</h3>
          <p>{weekSummary(program)}</p>
          <p>Missed a day? Any session can be done on any day of its week.</p>
        </section>
      )}
    </Sheet>
  );
}

/** An exercise: what to do, and why it is here. How it is done is in a sheet. */
function SlotRow({ slot, sets, target: goal, onOpen }: { slot: ProgramSlot; sets: number; target: Target; onOpen: () => void }) {
  return (
    <li className={slot.superset ? 'slot slot--superset' : 'slot'}>
      <div className="slot-head">
        <button type="button" className="slot-name" onClick={onOpen}>
          {slot.exercise.name}
          <span className="visually-hidden">: how to do it</span>
        </button>
        {slot.superset && <span className="pill">Superset {slot.superset}</span>}
      </div>
      <p className="slot-prescription">{targetText(sets, goal, perSide(slot.note))}</p>
      <p className="muted small">{slot.reason}</p>
    </li>
  );
}

function ExerciseView({ slug }: { slug: string }) {
  const [exercise, setExercise] = useState<Exercise | null>(null);
  const [error, setError] = useState<string | null>(null);
  const heading = useRef<HTMLHeadingElement>(null);

  useEffect(() => {
    let live = true;
    setExercise(null);
    setError(null);
    getExercise(slug)
      .then(({ exercise }) => {
        if (live) {
          setExercise(exercise);
        }
      })
      .catch((e: unknown) => live && setError(message(e)));
    return () => {
      live = false;
    };
  }, [slug]);
  useEffect(() => {
    heading.current?.focus();
  }, [exercise]);

  const back = () => {
    if (window.history.length > 1) {
      window.history.back();
    } else {
      window.location.hash = '#/';
    }
  };

  return (
    <main className="page">
      <nav className="top-nav">
        <button type="button" className="button--text" onClick={back}>
          ‹ Back
        </button>
      </nav>
      {error !== null && (
        <p className="alert" role="alert">
          {error}
        </p>
      )}
      {exercise === null && error === null && <div aria-busy="true" />}
      {exercise !== null && (
        <>
          <header className="stack">
            <h1 ref={heading} tabIndex={-1}>
              {exercise.name}
            </h1>
            <dl className="facts">
              {exercise.primary_muscle && (
                <div>
                  <dt>Works</dt>
                  <dd>{exercise.primary_muscle.label}</dd>
                </div>
              )}
              {exercise.secondary_muscles.length > 0 && (
                <div>
                  <dt>Also</dt>
                  <dd>{exercise.secondary_muscles.map((m) => m.label.toLowerCase()).join(', ')}</dd>
                </div>
              )}
              <div>
                <dt>Equipment</dt>
                <dd>{exercise.equipment.length === 0 ? 'None' : exercise.equipment.map((e) => e.label).join(', ')}</dd>
              </div>
            </dl>
          </header>
          <YourSets slug={exercise.slug} />
          {exercise.cues.length > 0 && (
            <section className="card stack">
              <h2>Form cues</h2>
              <ul className="cues">
                {exercise.cues.map((cue) => (
                  <li key={cue}>{cue}</li>
                ))}
              </ul>
            </section>
          )}
          <section className="card stack">
            <h2>Step by step</h2>
            {exercise.instructions.length === 0 ? (
              <p className="muted">Instructions for this exercise are still to come.</p>
            ) : (
              <ol className="steps">
                {exercise.instructions.map((step) => (
                  <li key={step}>{step}</li>
                ))}
              </ol>
            )}
          </section>
        </>
      )}
    </main>
  );
}

function summary(quiz: Quiz): string {
  const label = (id: string, value: Answer | undefined) =>
    quiz.questions.find((q) => q.id === id)?.options.find((o) => o.value === value)?.label;
  return [
    label('goal', quiz.answers.goal),
    `${String(quiz.answers.days_per_week)} days a week`,
    label('session_minutes', quiz.answers.session_minutes),
  ]
    .filter((part) => part !== undefined)
    .join(' · ');
}
