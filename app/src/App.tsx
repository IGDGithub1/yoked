import { useEffect, useState, type FormEvent } from 'react';
import {
  ApiError,
  getQuiz,
  getSession,
  signIn,
  signOut,
  updateAccount,
  type Answer,
  type Quiz,
  type User,
} from './api';
import iconUrl from './icons/icon.svg';
import { QuizFlow, startingQuestion } from './Quiz';

type State =
  | { kind: 'loading' }
  | { kind: 'offline'; message: string }
  | { kind: 'signed-out' }
  | { kind: 'signed-in'; user: User };

export function App() {
  const [state, setState] = useState<State>({ kind: 'loading' });

  const load = () => {
    setState({ kind: 'loading' });
    getSession()
      .then((s) => setState(s.user ? { kind: 'signed-in', user: s.user } : { kind: 'signed-out' }))
      .catch((e: unknown) =>
        setState({ kind: 'offline', message: e instanceof Error ? e.message : 'Something went wrong.' }),
      );
  };

  useEffect(load, []);

  switch (state.kind) {
    case 'loading':
      return <main className="page" aria-busy="true" />;
    case 'offline':
      return (
        <main className="page page--centered">
          <p className="alert" role="alert">
            {state.message}
          </p>
          <button type="button" className="button button--soft" onClick={load}>
            Try again
          </button>
        </main>
      );
    case 'signed-out':
      return <SignIn onSignedIn={(user) => setState({ kind: 'signed-in', user })} />;
    case 'signed-in':
      return <SignedIn user={state.user} onSignedOut={() => setState({ kind: 'signed-out' })} />;
  }
}

function SignIn({ onSignedIn }: { onSignedIn: (user: User) => void }) {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [remember, setRemember] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setBusy(true);
    setError(null);
    try {
      const session = await signIn(email, password, remember);
      if (session.user) {
        onSignedIn(session.user);
      }
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Something went wrong. Try again.');
    } finally {
      setBusy(false);
    }
  };

  return (
    <main className="page page--centered">
      <div>
        <div className="lockup">
          <img src={iconUrl} alt="" width={48} height={48} />
          <h1 className="wordmark">Yoked</h1>
        </div>
        <p className="muted">Sign in to your training.</p>
      </div>
      <form onSubmit={submit} noValidate>
        <label className="field">
          Email
          <input
            type="email"
            autoComplete="username"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            required
          />
        </label>
        <label className="field">
          Password
          <input
            type="password"
            autoComplete="current-password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            required
          />
        </label>
        <label className="check">
          <input type="checkbox" checked={remember} onChange={(e) => setRemember(e.target.checked)} />
          Keep me signed in on this device
        </label>
        {error && (
          <p className="alert" role="alert">
            {error}
          </p>
        )}
        <button type="submit" className="button" disabled={busy}>
          {busy ? 'Signing in…' : 'Sign in'}
        </button>
      </form>
    </main>
  );
}

/**
 * Everything after sign-in. The quiz comes first; once it is complete, home.
 */
function SignedIn({ user: signedIn, onSignedOut }: { user: User; onSignedOut: () => void }) {
  const [user, setUser] = useState(signedIn);
  const [quiz, setQuiz] = useState<Quiz | null>(null);
  const [editing, setEditing] = useState(false);
  const [error, setError] = useState<string | null>(null);

  // The browser's time zone is saved without asking, so "today" follows where the person is.
  useEffect(() => {
    const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    if (timezone && timezone !== signedIn.timezone) {
      updateAccount({ timezone })
        .then((r) => setUser(r.user))
        .catch(() => {
          // Not worth interrupting anyone for: it is tried again next time.
        });
    }
  }, [signedIn.timezone]);

  const load = () => {
    setError(null);
    getQuiz()
      .then(setQuiz)
      .catch((e: unknown) => setError(e instanceof Error ? e.message : 'Something went wrong.'));
  };
  useEffect(load, []);

  if (error) {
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
  if (!quiz) {
    return <main className="page" aria-busy="true" />;
  }
  if (!quiz.complete || editing) {
    const done = (state: Pick<Quiz, 'answers' | 'missing' | 'complete'>) => {
      setQuiz({ ...quiz, ...state });
      setEditing(false);
    };
    return (
      <QuizFlow
        quiz={quiz}
        start={quiz.complete ? 0 : startingQuestion(quiz)}
        onFinished={done}
        onClose={quiz.complete ? done : undefined}
      />
    );
  }
  return <Home user={user} quiz={quiz} onChangeAnswers={() => setEditing(true)} onSignedOut={onSignedOut} />;
}

function Home({
  user,
  quiz,
  onChangeAnswers,
  onSignedOut,
}: {
  user: User;
  quiz: Quiz;
  onChangeAnswers: () => void;
  onSignedOut: () => void;
}) {
  const [busy, setBusy] = useState(false);

  const leave = async () => {
    setBusy(true);
    try {
      await signOut();
    } finally {
      onSignedOut();
    }
  };

  const label = (id: string, value: Answer | undefined) =>
    quiz.questions.find((q) => q.id === id)?.options.find((o) => o.value === value)?.label;
  const summary = [
    label('goal', quiz.answers.goal),
    `${String(quiz.answers.days_per_week)} days a week`,
    label('session_minutes', quiz.answers.session_minutes),
  ].filter((part) => part !== undefined);

  return (
    <main className="page">
      <header className="home-header">
        <div>
          <p className="eyebrow">Your program</p>
          <h1>Hi, {user.display_name}</h1>
        </div>
        <button type="button" className="button--text" onClick={leave} disabled={busy}>
          Sign out
        </button>
      </header>
      <section className="card stack">
        <p>
          <span className="badge">Answers in</span>
        </p>
        <h2>Your coach has what it needs</h2>
        <p className="muted">{summary.join(' · ')}</p>
        <p>Making your program from these answers is the next part being built. Until then, you can change any answer.</p>
        <button type="button" className="button button--soft" onClick={onChangeAnswers}>
          Change answers
        </button>
      </section>
    </main>
  );
}
