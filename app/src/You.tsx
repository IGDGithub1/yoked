import { useEffect, useState, type ReactNode } from 'react';
import {
  getCurrentProgram,
  makeProgram,
  type Answer,
  type CurrentProgram,
  type Profile,
  type Question,
  type Quiz,
  type Targets,
  type User,
} from './api';
import { message } from './lib';
import { QaPreview } from './QaPreview';
import { InfoIcon, Sheet } from './Sheet';
import { useGym } from './gym/store';
import { waitingWords } from './gym/SaveStatus';
import { asMacros } from './ProfileInputs';
import { summary } from './Program';
import { heightText, rateText, unitsOf, weightText, type Units } from './units';

/**
 * The You and Food tabs, and the bar that moves between the tabs.
 *
 *   #/you    the profile, the targets, the training answers, and signing out
 *   #/food   the targets, until food tracking is built (docs/specs/food-tracking.md)
 */

/** The profile's three parts, each changed on its own from the You tab. */
const SECTIONS: { name: string; ids: string[] }[] = [
  { name: 'Your body', ids: ['units', 'sex', 'birth_year', 'height', 'weight'] },
  { name: 'Your goal', ids: ['target_weight', 'pace', 'movement'] },
  { name: 'Your food', ids: ['macros', 'diet', 'diet_needs', 'allergies', 'avoid'] },
];

export function profileSection(question: Question): string | null {
  return SECTIONS.find((s) => s.ids.includes(question.id))?.name ?? null;
}

/** Where a part of the profile starts, to open the questions there. */
export function sectionStart(profile: Profile, id: string): number {
  return Math.max(0, profile.questions.findIndex((q) => q.id === id));
}

type ProfileLoad = Profile | 'unavailable' | null;

export type Tab = 'training' | 'food' | 'you';

export function TabBar({ current }: { current: Tab }) {
  const tabs: { tab: Tab; href: string; label: string; icon: ReactNode }[] = [
    { tab: 'training', href: '#/', label: 'Training', icon: <DumbbellIcon /> },
    { tab: 'food', href: '#/food', label: 'Food', icon: <ForkKnifeIcon /> },
    { tab: 'you', href: '#/you', label: 'You', icon: <PersonIcon /> },
  ];
  return (
    <nav className="tabbar" aria-label="Main">
      {tabs.map(({ tab, href, label, icon }) => (
        <a key={tab} href={href} aria-current={tab === current ? 'page' : undefined}>
          {icon}
          <span>{label}</span>
        </a>
      ))}
    </nav>
  );
}

/** A quiet nudge for accounts made before the profile existed. Training is never held up by it. */
export function FinishProfile({ onOpen }: { onOpen: () => void }) {
  return (
    <button type="button" className="nudge" onClick={onOpen}>
      <span>
        <strong>Finish your profile</strong>
        <span className="muted"> · 2 minutes</span>
      </span>
      <span aria-hidden="true">›</span>
    </button>
  );
}

export function FoodTab({ profile, onOpenProfile }: { profile: ProfileLoad; onOpenProfile: () => void }) {
  return (
    <main className="page">
      <header className="home-header">
        <div>
          <p className="eyebrow">Food</p>
          <h1>Today</h1>
        </div>
      </header>
      {profile === null && <div aria-busy="true" />}
      {profile === 'unavailable' && (
        <p className="note">Food needs a connection the first time it opens. Try again when you have signal.</p>
      )}
      {profile !== null && profile !== 'unavailable' && profile.targets === null && (
        <section className="card stack">
          <h2>Food starts with your profile</h2>
          <p className="muted">Your calorie and macro targets are worked out from it. It takes about two minutes.</p>
          <button type="button" className="button" onClick={onOpenProfile}>
            Finish your profile
          </button>
        </section>
      )}
      {profile !== null && profile !== 'unavailable' && profile.targets !== null && (
        <>
          <TargetsCard profile={profile} targets={profile.targets} />
          <p className="muted">
            Logging what you eat comes next, with search, barcodes and your usual meals. It will count against these
            targets.
          </p>
        </>
      )}
    </main>
  );
}

type YouProps = {
  user: User;
  quiz: Quiz;
  profile: ProfileLoad;
  /** Open the profile's questions at this one. */
  onEditProfile: (at: number) => void;
  onChangeAnswers: () => void;
  onSignOut: () => void;
};

export function YouTab({ user, quiz, profile, onEditProfile, onChangeAnswers, onSignOut }: YouProps) {
  const [current, setCurrent] = useState<CurrentProgram | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const { queue } = useGym();
  const [leaving, setLeaving] = useState(false);
  // Changes not sent yet are kept, but signing out should not be how anyone finds that out.
  const signOut = () => (queue.length > 0 ? setLeaving(true) : onSignOut());

  useEffect(() => {
    getCurrentProgram()
      .then(setCurrent)
      .catch(() => setCurrent(null));
  }, []);

  const make = async () => {
    setBusy(true);
    setError(null);
    try {
      await makeProgram();
      window.location.hash = '#/';
    } catch (e) {
      setError(message(e));
      setBusy(false);
    }
  };

  const program = current?.program ?? null;
  const failure = current?.failure ?? null;
  const loaded = profile !== null && profile !== 'unavailable' ? profile : null;

  return (
    <main className="page">
      <header className="home-header">
        <div>
          <p className="eyebrow">You</p>
          <h1>{user.display_name}</h1>
        </div>
      </header>

      {loaded !== null && !loaded.complete && <FinishProfile onOpen={() => onEditProfile(startOf(loaded))} />}
      {loaded?.targets && <TargetsCard profile={loaded} targets={loaded.targets} onChange={() => onEditProfile(sectionStart(loaded, 'macros'))} />}
      {loaded !== null && (
        <section className="card profile-parts">
          {SECTIONS.map((section) => (
            <div key={section.name} className="profile-part">
              <div className="part-head">
                <h2>{section.name}</h2>
                <button
                  type="button"
                  className="button--text"
                  onClick={() => onEditProfile(sectionStart(loaded, section.ids[0] ?? ''))}
                >
                  Change<span className="visually-hidden"> {section.name.toLowerCase()}</span>
                </button>
              </div>
              {describe(section.name, loaded).map((line) => (
                <p key={line} className="muted">
                  {line}
                </p>
              ))}
            </div>
          ))}
        </section>
      )}
      {profile === 'unavailable' && <p className="note">Your profile needs a connection. Try again when you have signal.</p>}

      <section className="card stack">
        <h2>Your training</h2>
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
          {program !== null && program.status !== 'generating' && (
            <button type="button" className="button button--soft" onClick={() => void make()} disabled={busy}>
              {busy ? 'Starting…' : failure !== null && !failure.revision ? 'Try again' : 'New program'}
            </button>
          )}
        </div>
        {program !== null && program.status !== 'generating' && (
          <p className="muted small">
            A new program is made from your answers as they are now. Your current one stays until you start the new
            one.
          </p>
        )}
      </section>

      <section className="card stack">
        <h2>Account</h2>
        <p className="muted">{user.email}</p>
        {leaving && queue.length > 0 ? (
          <div className="stack-s signing-out" role="alert">
            <p>
              {waitingWords(queue)} on this phone have not been sent yet. If you sign out, they wait here and are sent
              the next time you sign in as {user.email}.
            </p>
            <button type="button" className="button" onClick={() => setLeaving(false)}>
              Stay signed in
            </button>
            <button type="button" className="button button--soft" onClick={onSignOut}>
              Sign out anyway
            </button>
          </div>
        ) : (
          <button type="button" className="button button--soft" onClick={signOut}>
            Sign out
          </button>
        )}
      </section>

      <QaPreview email={user.email} />
    </main>
  );
}

/** The first required question still to answer, or the start. */
function startOf(profile: Profile): number {
  const at = profile.questions.findIndex((q) => profile.missing.includes(q.id));
  return at === -1 ? 0 : at;
}

function TargetsCard({ profile, targets, onChange }: { profile: Profile; targets: Targets; onChange?: () => void }) {
  const [why, setWhy] = useState(false);
  const style = optionLabel(profile.questions, 'macros', asMacros(profile.answers.macros)?.style);
  return (
    <section className="card stack targets">
      <div className="targets-head">
        <h2>Your daily targets</h2>
        <button type="button" className="button--text" onClick={() => setWhy(true)} aria-label="How these are set">
          <InfoIcon />
        </button>
      </div>
      <p className="targets-calories">
        {targets.calories.toLocaleString()} <span>kcal</span>
      </p>
      <dl className="targets-macros">
        <div>
          <dt>Protein</dt>
          <dd>{targets.protein} g</dd>
        </div>
        <div>
          <dt>Carbs</dt>
          <dd>{targets.carbs} g</dd>
        </div>
        <div>
          <dt>Fat</dt>
          <dd>{targets.fat} g</dd>
        </div>
      </dl>
      {style !== undefined && <p className="muted small">{style}</p>}
      {onChange && (
        <button type="button" className="button button--soft" onClick={onChange}>
          Change targets
        </button>
      )}
      {why && (
        <Sheet title="How these are set" onClose={() => setWhy(false)}>
          {explain(profile, targets).map((line) => (
            <p key={line}>{line}</p>
          ))}
        </Sheet>
      )}
    </section>
  );
}

/** How the targets came about, in plain sentences. */
function explain(profile: Profile, targets: Targets): string[] {
  const units = unitsOf(profile.answers.units);
  const style = asMacros(profile.answers.macros)?.style;
  const lines = [
    `At rest you burn about ${targets.resting.toLocaleString()} kcal a day, worked out from your height, weight, age and sex. With how much you move and your training days, an average day comes to about ${targets.daily.toLocaleString()}.`,
  ];
  const week = Math.abs(targets.kg_per_week);
  const change = week < 0.05 ? null : `${targets.kg_per_week < 0 ? 'lose' : 'gain'} ${rateText(week, units)}`;
  if (style === 'own') {
    lines.push(
      change === null
        ? 'You set these numbers yourself. They are about what you burn, so your weight should stay about the same.'
        : `You set these numbers yourself. At ${targets.calories.toLocaleString()} kcal you would ${change}.`,
    );
    return lines;
  }
  if (change === null) {
    lines.push('Your calories are about what you burn, to keep your weight where it is.');
  } else if (targets.calories <= targets.resting && targets.kg_per_week < 0) {
    lines.push(`Your calories never go below what you burn at rest, so you would ${change}: slower than the pace you picked.`);
  } else {
    lines.push(`Your calories are set so you ${change}.`);
  }
  lines.push(
    style === 'low_carb'
      ? 'Protein comes first, from your weight. Carbs are a quarter of your calories, and fat is the rest.'
      : style === 'protein'
        ? 'Protein comes first, and more of it, from your weight. Fat is a quarter of your calories, and carbs are the rest.'
        : 'Protein comes first, from your weight. Fat is about 30% of your calories, and carbs are the rest.',
  );
  lines.push('A new weight changes these at once.');
  return lines;
}

/** The lines under each part of the profile on the You tab. */
function describe(section: string, profile: Profile): string[] {
  const a = profile.answers;
  const units = unitsOf(a.units);
  const label = (id: string) => optionLabel(profile.questions, id, a[id]);
  const labels = (id: string) => {
    const value = a[id];
    return Array.isArray(value) ? value.map((v) => optionLabel(profile.questions, id, v) ?? String(v)).join(', ') : null;
  };
  const lines: (string | null | undefined)[] = [];
  if (section === 'Your body') {
    lines.push(
      [label('sex'), typeof a.birth_year === 'number' ? `born ${a.birth_year}` : null, height(a.height, units), weight(a.weight, units)]
        .filter(Boolean)
        .join(' · ') || null,
      label('units'),
    );
  } else if (section === 'Your goal') {
    lines.push(goal(profile, units), label('movement'));
  } else {
    const macros = asMacros(a.macros);
    lines.push(
      optionLabel(profile.questions, 'macros', macros?.style),
      label('diet'),
      labels('diet_needs'),
      labels('allergies') ? `Allergies: ${labels('allergies')}` : null,
      typeof a.avoid === 'string' ? `Avoids: ${a.avoid}` : null,
    );
  }
  const shown = lines.filter((l): l is string => typeof l === 'string' && l !== '');
  return shown.length > 0 ? shown : ['Not answered yet'];
}

function goal(profile: Profile, units: Units): string | null {
  const { target_weight: target, weight: now } = profile.answers;
  if (target === undefined) {
    return null;
  }
  if (target === 'none' || profile.skipped.includes('pace') || typeof target !== 'number') {
    return 'Keeping your weight about where it is';
  }
  const pace = optionLabel(profile.questions, 'pace', profile.answers.pace);
  const direction = typeof now === 'number' && target < now ? 'Down' : 'Up';
  return `${direction} to ${weightText(target, units)}${pace ? `, ${pace.toLowerCase()}` : ''}`;
}

function height(cm: Answer | undefined, units: Units): string | null {
  return typeof cm === 'number' ? heightText(cm, units) : null;
}

function weight(kg: Answer | undefined, units: Units): string | null {
  return typeof kg === 'number' ? weightText(kg, units) : null;
}

function optionLabel(questions: Question[], id: string, value: unknown): string | undefined {
  return questions.find((q) => q.id === id)?.options.find((o) => o.value === value)?.label;
}

// The bar's icons, drawn in the app's line style: 24 px, rounded, in the text's colour.

function Icon({ children }: { children: ReactNode }) {
  return (
    <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round">
      {children}
    </svg>
  );
}

function DumbbellIcon() {
  return (
    <Icon>
      <rect x="4.5" y="6.5" width="3.5" height="11" rx="1.2" />
      <rect x="16" y="6.5" width="3.5" height="11" rx="1.2" />
      <path d="M2.25 9.5v5M21.75 9.5v5M8 12h8" />
    </Icon>
  );
}

function ForkKnifeIcon() {
  return (
    <Icon>
      <path d="M5 3v5a2.5 2.5 0 0 0 5 0V3M7.5 3v18" />
      <path d="M18.5 21V3c-2.2 1.4-3.5 4.4-3.5 8.5 0 1 .6 1.5 1.5 1.5h2" />
    </Icon>
  );
}

function PersonIcon() {
  return (
    <Icon>
      <circle cx="12" cy="8" r="3.75" />
      <path d="M4.75 20.25c.9-3.7 3.8-5.75 7.25-5.75s6.35 2.05 7.25 5.75" />
    </Icon>
  );
}
