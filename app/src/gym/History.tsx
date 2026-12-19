import { useEffect, useState } from 'react';
import { getHistory, type History } from '../api';
import { parseDate } from '../lib';
import { BestBadge } from './marks';
import { setsText, setText } from './rules';
import { useGym } from './store';

/** "Your sets" on the exercise screen: the last five times you did it, newest first, and your best. */
export function YourSets({ slug }: { slug: string }) {
  const units = useGym().gym?.units ?? 'lb';
  const [history, setHistory] = useState<History | null>(null);
  useEffect(() => {
    let live = true;
    setHistory(null);
    getHistory(slug)
      .then((h) => live && setHistory(h))
      .catch(() => {
        // The rest of the screen still works; the card simply does not show.
      });
    return () => {
      live = false;
    };
  }, [slug]);

  if (!history || history.workouts.length === 0) {
    return null;
  }
  const kind = history.exercise.kind;
  return (
    <section className="card stack">
      <h2>Your sets</h2>
      {history.best && (
        <p className="your-best">
          <BestBadge label="Your best" /> {setText(kind, history.best, units)}
        </p>
      )}
      <ul className="rows">
        {history.workouts.map((w) => (
          <li key={w.id}>
            <a className="row-link" href={`#/workout/${w.id}`}>
              <span className="row-name">
                {parseDate(w.date).toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short' })}
                <span className="muted small"> · {w.session_name}</span>
              </span>
              <span className="small">{setsText(kind, w.sets, units)}</span>
            </a>
          </li>
        ))}
      </ul>
    </section>
  );
}
