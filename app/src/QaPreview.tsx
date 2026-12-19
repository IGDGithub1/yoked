import { useEffect, useState, type FormEvent } from 'react';
import { getSession, leaveDemo, openDemo, type DemoStage, type Qa } from './api';
import { message } from './lib';

const STAGES: { stage: DemoStage; label: string; note: string }[] = [
  { stage: 'week2', label: 'Week 2', note: 'Week 1 logged with made-up weights, so “last time” and “best yet” show' },
  { stage: 'week1', label: 'Week 1', note: 'The first time through: no weights yet' },
  { stage: 'finished', label: 'Four weeks done', note: 'The end of the program, with Run it again' },
];

/**
 * The preview card, on dev only: the server says whether there is one. It opens a demo account
 * with a copy of the person's program, already started, so the gym screens can be tried before
 * the program's own start date.
 */
export function QaPreview({ email }: { email: string }) {
  const [qa, setQa] = useState<Qa | null>(null);
  const [stage, setStage] = useState<DemoStage>('week2');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    getSession()
      .then((s) => setQa(s.qa ?? null))
      .catch(() => setQa(null));
  }, []);

  if (qa === null) {
    return null;
  }

  // A fresh page, so nothing of the other account stays in memory.
  const reload = () => {
    window.location.hash = '#/';
    window.location.reload();
  };

  const open = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await openDemo(stage);
      reload();
    } catch (err) {
      setError(message(err));
      setBusy(false);
    }
  };

  const leave = async () => {
    setBusy(true);
    setError(null);
    try {
      await leaveDemo();
      reload();
    } catch (err) {
      setError(message(err));
      setBusy(false);
    }
  };

  const [local, domain] = email.split('@');
  const demoEmail = qa.demo ? email : `${local}+demo@${domain}`;

  return (
    <section className="card stack qa">
      <p className="label">Dev only</p>
      <h2>{qa.demo ? 'This is the demo account' : 'Preview gym mode'}</h2>
      <p className="small">
        {qa.demo
          ? 'The sets from past weeks are made up, and on a rest day the training days move so one falls today. Start the preview over at any stage: everything logged in it is replaced.'
          : 'Opens a demo account with a copy of your program, already started, so you can try the gym screens now. On a rest day its training days move so one falls today. Your own account and program are not touched.'}
      </p>
      <form className="stack" onSubmit={open}>
        <fieldset className="choices">
          <legend className="visually-hidden">Where the preview starts</legend>
          {STAGES.map((s) => (
            <label key={s.stage} className="choice">
              <input type="radio" name="qa-stage" checked={stage === s.stage} onChange={() => setStage(s.stage)} />
              <span>
                {s.label}
                <span className="choice-note">{s.note}</span>
              </span>
            </label>
          ))}
        </fieldset>
        {error !== null && (
          <p className="alert" role="alert">
            {error}
          </p>
        )}
        <button type="submit" className="button" disabled={busy}>
          {busy ? 'Opening…' : qa.demo ? 'Start the preview over' : 'Open the preview'}
        </button>
      </form>
      {qa.demo && qa.can_leave && (
        <button type="button" className="button button--soft" onClick={leave} disabled={busy}>
          Back to my account
        </button>
      )}
      <p className="muted small">
        {qa.demo && !qa.can_leave
          ? 'To go back, sign out, then sign in with your own email.'
          : `On another phone, sign in as ${demoEmail} with your own password.`}
      </p>
    </section>
  );
}
