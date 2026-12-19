import { useEffect, useState, type FormEvent } from 'react';
import {
  ApiError,
  getQuiz,
  getSession,
  signIn,
  signOut,
  updateAccount,
  type Quiz,
  type User,
} from './api';
import iconUrl from './icons/icon.svg';
import { SIGN_IN_AGAIN } from './gym/SaveStatus';
import { close as closeGym, open as openGym } from './gym/store';
import { ProgramArea } from './Program';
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

  // Changes on the phone wait for a sign-in to their account: go to the sign-in screen.
  useEffect(() => {
    const again = () => {
      void signOut()
        .catch(() => undefined)
        .finally(() => {
          closeGym();
          setState({ kind: 'signed-out' });
        });
    };
    window.addEventListener(SIGN_IN_AGAIN, again);
    return () => window.removeEventListener(SIGN_IN_AGAIN, again);
  }, []);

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
        // Start at Today: the address may be a workout of whoever was signed in before.
        if (window.location.hash !== '' && window.location.hash !== '#/') {
          window.location.hash = '#/';
        }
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
 * Everything after sign-in. The quiz comes first; once it is complete, the program.
 */
function SignedIn({ user: signedIn, onSignedOut }: { user: User; onSignedOut: () => void }) {
  const [user, setUser] = useState(signedIn);
  const [quiz, setQuiz] = useState<Quiz | null>(null);
  const [editing, setEditing] = useState(false);
  const [error, setError] = useState<string | null>(null);

  // What the phone kept for this account: open workouts and changes still to send.
  useEffect(() => {
    void openGym(signedIn.id);
  }, [signedIn.id]);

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
  const leave = () => {
    void signOut()
      .catch(() => undefined)
      .finally(() => {
        closeGym();
        onSignedOut();
      });
  };
  return <ProgramArea user={user} quiz={quiz} onChangeAnswers={() => setEditing(true)} onSignOut={leave} />;
}
