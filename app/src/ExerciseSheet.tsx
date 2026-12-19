import { useEffect, useState } from 'react';
import { getExercise } from './api';
import { useGym } from './gym/store';
import { effortText, message } from './lib';
import { Sheet } from './Sheet';

type HowTo = { cues: string[]; instructions: string[] };

/**
 * How an exercise is done, a tap from where it is used: the coach's note for this session, what
 * the effort means, the form cues and the steps. From the phone's gym data when it has the
 * exercise, so it opens with no signal.
 */
export function ExerciseSheet({
  slug,
  name,
  note,
  rir = null,
  allOut = false,
  onClose,
}: {
  slug: string;
  name: string;
  note: string | null;
  rir?: number | null;
  allOut?: boolean;
  onClose: () => void;
}) {
  const kept = useGym().gym?.exercises[slug];
  const [fetched, setFetched] = useState<HowTo | null>(null);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    if (kept) {
      return;
    }
    let live = true;
    getExercise(slug)
      .then(({ exercise }) => live && setFetched(exercise))
      .catch((e: unknown) => live && setError(message(e)));
    return () => {
      live = false;
    };
  }, [slug, kept]);
  const how = kept ?? fetched;

  return (
    <Sheet title={name} onClose={onClose}>
      {note && <p>{note}</p>}
      <EffortNote rir={rir} allOut={allOut} />
      {how === null && error === null && <div aria-busy="true" />}
      {error !== null && <p className="muted small">{error}</p>}
      {how && how.cues.length > 0 && (
        <section className="stack-s">
          <h3 className="label">Form cues</h3>
          <ul className="cues">
            {how.cues.map((c) => (
              <li key={c}>{c}</li>
            ))}
          </ul>
        </section>
      )}
      {how && how.instructions.length > 0 && (
        <section className="stack-s">
          <h3 className="label">Step by step</h3>
          <ol className="steps">
            {how.instructions.map((s) => (
              <li key={s}>{s}</li>
            ))}
          </ol>
        </section>
      )}
      <a className="button--text button--inline" href={`#/exercise/${slug}`}>
        Muscles worked and your past sets ›
      </a>
    </Sheet>
  );
}

/**
 * What the effort words mean. Nothing for exercises without an effort target. `some` when it
 * speaks for a week, where only some exercises go all out.
 */
export function EffortNote({ rir, allOut, some = false }: { rir: number | null; allOut: boolean; some?: boolean }) {
  if (rir === null && !allOut) {
    return null;
  }
  return (
    <section className="stack-s">
      <h3 className="label">Effort</h3>
      {rir !== null && rir > 0 && (
        <p>
          <strong>{effortText(rir)}:</strong> end the set while you could still do {rir} more good rep{rir === 1 ? '' : 's'}. Your form
          stays sound, and you keep enough for the next set.
        </p>
      )}
      {rir === 0 && !allOut && (
        <p>
          <strong>All out:</strong> keep going until you can't do another good rep.
        </p>
      )}
      {allOut && (
        <p>
          <strong>Last set all out:</strong> keep going until you can't do another good rep.{' '}
          {some ? 'Only on some machine and cable exercises, where it is safe; the gym screen says which.' : 'On a machine or a cable that is safe, and it is where the hardest effort pays off.'}
        </p>
      )}
    </section>
  );
}
