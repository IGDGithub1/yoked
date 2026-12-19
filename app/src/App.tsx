import { useEffect, useState, type FormEvent } from 'react';
import {
  ApiError,
  getProfile,
  getQuiz,
  getSession,
  saveProfile,
  saveQuiz,
  signIn,
  signOut,
  updateAccount,
  type Profile,
  type Quiz,
  type User,
} from './api';
import iconUrl from './icons/icon.svg';
import { SIGN_IN_AGAIN } from './gym/SaveStatus';
import { close as closeGym, open as openGym } from './gym/store';
import { useRoute } from './lib';
import { ProgramArea } from './Program';
import { QuizFlow, startingQuestion } from './Quiz';
import { FinishProfile, TabBar, YouTab, profileSection, type Tab } from './You';
import { FoodTab } from './food/FoodTab';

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
 * Everything after sign-in. A new account answers the profile, then the training quiz, then
 * gets its program. After that the bar moves between Training, Food and You.
 */
function SignedIn({ user: signedIn, onSignedOut }: { user: User; onSignedOut: () => void }) {
  const [user, setUser] = useState(signedIn);
  const [quiz, setQuiz] = useState<Quiz | null>(null);
  // The profile never holds up training: with no signal and no copy on the phone, it waits.
  const [profile, setProfile] = useState<Profile | 'unavailable' | null>(null);
  const [editing, setEditing] = useState(false);
  /** The profile's questions, open at this one. */
  const [profileAt, setProfileAt] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const route = useRoute();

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
    getProfile()
      .then(setProfile)
      .catch(() => setProfile('unavailable'));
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
  if (!quiz || (profile === null && !quiz.complete)) {
    return <main className="page" aria-busy="true" />;
  }

  const loaded = profile !== null && profile !== 'unavailable' ? profile : null;
  // A new account starts with the profile; one made before it existed gets a nudge instead.
  const newcomer = !quiz.complete && loaded !== null && !loaded.complete;
  if (loaded !== null && (newcomer || profileAt !== null)) {
    const done = (saved: Profile) => {
      setProfile(saved);
      setProfileAt(null);
      setUser({ ...user, units: saved.answers.units === 'kg' ? 'metric' : 'imperial' });
    };
    // Keyed, so the profile and the quiz never share a screen's state, and each Change starts
    // where it was opened.
    return (
      <QuizFlow
        key={`profile-${profileAt ?? 'start'}`}
        questions={loaded.questions}
        initial={loaded}
        save={saveProfile}
        start={profileAt ?? startingQuestion(loaded.questions, loaded)}
        lead={newcomer ? 'A few questions about you. They set your food targets, and help your coach.' : undefined}
        section={profileSection}
        onFinished={(saved) => {
          done(saved);
          if (!newcomer) {
            window.location.hash = '#/you';
          }
        }}
        onClose={newcomer ? undefined : done}
      />
    );
  }
  if (!quiz.complete || editing) {
    const done = (state: Pick<Quiz, 'answers' | 'missing' | 'complete'>) => {
      setQuiz({ ...quiz, ...state });
      setEditing(false);
    };
    const fresh = Object.keys(quiz.answers).length === 0;
    return (
      <QuizFlow
        key="quiz"
        questions={quiz.questions}
        initial={quiz}
        save={saveQuiz}
        exercises={quiz.exercises}
        start={quiz.complete ? 0 : startingQuestion(quiz.questions, quiz)}
        lead={fresh ? 'Now your training: what you want from it, and what you have to train with.' : undefined}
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
  const openProfile = (at?: number) => {
    if (loaded !== null) {
      setProfileAt(at ?? startingQuestion(loaded.questions, loaded));
    }
  };

  const tab: Tab = route[0] === 'you' ? 'you' : route[0] === 'food' ? 'food' : 'training';
  let screen;
  if (tab === 'you') {
    screen = (
      <YouTab
        user={user}
        quiz={quiz}
        profile={profile}
        onEditProfile={openProfile}
        onChangeAnswers={() => setEditing(true)}
        onSignOut={leave}
      />
    );
  } else if (tab === 'food') {
    screen = (
      <FoodTab
        profile={profile}
        units={user.units === 'metric' ? 'kg' : 'lb'}
        onOpenProfile={() => openProfile()}
        onWeightSent={() => {
          // The profile's weight, and the targets worked out from it, follow the newest weight.
          getProfile()
            .then(setProfile)
            .catch(() => undefined);
        }}
      />
    );
  } else {
    screen = (
      <ProgramArea
        user={user}
        quiz={quiz}
        onChangeAnswers={() => setEditing(true)}
        nudge={loaded !== null && !loaded.complete ? <FinishProfile onOpen={() => openProfile()} /> : null}
      />
    );
  }
  // The gym screen has the whole screen to itself.
  if (route[0] === 'workout') {
    return screen;
  }
  return (
    <div className="with-tabbar">
      {screen}
      <TabBar current={tab} />
    </div>
  );
}
