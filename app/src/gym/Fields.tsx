import { useEffect, useId, useState } from 'react';
import type { SetKind, SetValues, Target, WeightMeans, WeightUnit } from '../api';
import { asks, BAND_LABEL, BANDS, number, step, targetText, weightLabel } from './rules';

/**
 * The inputs for one set: steppers with big minus and plus buttons, where tapping the number
 * opens the keypad, and buttons for the band and reps left.
 */

function Minus() {
  return (
    <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round">
      <path d="M5 12h14" />
    </svg>
  );
}

function Plus() {
  return (
    <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round">
      <path d="M12 5v14M5 12h14" />
    </svg>
  );
}

export function Stepper({
  label,
  noun,
  value,
  onChange,
  by,
  min = 0,
  max,
  decimals = false,
}: {
  label: string;
  /** For the buttons' names: "Less weight", "More reps". */
  noun: { less: string; more: string };
  value: number | null;
  onChange: (value: number | null) => void;
  by: number;
  min?: number;
  max: number;
  decimals?: boolean;
}) {
  const id = useId();
  const [text, setText] = useState(value === null ? '' : number(value));
  useEffect(() => {
    setText((t) => (parse(t) === value ? t : value === null ? '' : number(value)));
  }, [value]);

  const parse = (t: string): number | null => {
    const n = Number(t.replace(',', '.'));
    return t.trim() === '' || !Number.isFinite(n) ? null : n;
  };
  const clamp = (n: number) => Math.min(max, Math.max(min, Math.round(n * 100) / 100));

  return (
    <div className="stepper-field">
      <label className="stepper-label" htmlFor={id}>
        {label}
      </label>
      <div className="stepper">
        <button type="button" aria-label={noun.less} onClick={() => onChange(clamp((value ?? by) - by))}>
          <Minus />
        </button>
        <input
          id={id}
          className={text.length >= 5 ? 'is-long' : undefined}
          inputMode={decimals ? 'decimal' : 'numeric'}
          autoComplete="off"
          value={text}
          onChange={(e) => {
            setText(e.target.value);
            onChange(parse(e.target.value));
          }}
          onFocus={(e) => e.target.select()}
        />
        <button type="button" aria-label={noun.more} onClick={() => onChange(clamp((value ?? 0) + by))}>
          <Plus />
        </button>
      </div>
    </div>
  );
}

/** Seconds, shown in minutes for long efforts. */
export function TimeStepper({ kind, target, value, onChange }: { kind: SetKind; target: Target; value: number | null; onChange: (s: number | null) => void }) {
  const inMinutes = target.unit === 'seconds' && target.min >= 120;
  const max = kind === 'cardio' ? 10800 : 600;
  if (inMinutes) {
    return (
      <Stepper
        label="Time (min)"
        noun={{ less: 'Less time', more: 'More time' }}
        value={value === null ? null : Math.round((value / 60) * 100) / 100}
        onChange={(m) => onChange(m === null ? null : Math.round(m * 60))}
        by={1}
        min={0}
        max={max / 60}
        decimals
      />
    );
  }
  return (
    <Stepper
      label="Time (s)"
      noun={{ less: 'Less time', more: 'More time' }}
      value={value}
      onChange={onChange}
      by={step('seconds', kind, 'kg')}
      max={max}
    />
  );
}

export function BandPicker({ value, onChange, help }: { value: SetValues['band']; onChange: (b: SetValues['band']) => void; help: boolean }) {
  return (
    <fieldset className="segmented-field">
      <legend className="stepper-label">{help ? 'Band that helps' : 'Band'}</legend>
      <div className="segmented">
        {BANDS.map((band) => (
          <button key={band} type="button" aria-pressed={value === band} onClick={() => onChange(band)}>
            {BAND_LABEL[band]}
          </button>
        ))}
      </div>
    </fieldset>
  );
}

/** How many more good reps were left, asked on an exercise's last set: 0, 1, 2, 3 or 4 or more. */
export function RirPicker({ value, onChange }: { value: number | null; onChange: (n: number) => void }) {
  return (
    <fieldset className="segmented-field">
      <legend className="stepper-label">Reps you had left</legend>
      <div className="segmented segmented--numbers">
        {[0, 1, 2, 3, 4].map((n) => (
          <button key={n} type="button" aria-pressed={value === n} onClick={() => onChange(n)}>
            {n === 4 ? '4+' : n}
          </button>
        ))}
      </div>
    </fieldset>
  );
}

/** Every field a set of this kind asks for. */
export function SetFields({
  kind,
  means,
  units,
  target,
  values,
  onChange,
  askRir,
}: {
  kind: SetKind;
  means: WeightMeans | null;
  units: WeightUnit;
  target: Target;
  values: SetValues;
  onChange: (values: SetValues) => void;
  askRir: boolean;
}) {
  const a = asks(kind);
  const change = (part: Partial<SetValues>) => onChange({ ...values, ...part });
  const weightUnit = values.unit ?? units;
  return (
    <div className="set-fields">
      {a.band && <BandPicker value={values.band} onChange={(band) => change({ band })} help={kind === 'assist_band'} />}
      <div className="stepper-row">
        {a.weight && (
          <Stepper
            label={weightLabel(means, weightUnit)}
            noun={{ less: 'Less weight', more: 'More weight' }}
            value={values.weight}
            onChange={(weight) => change({ weight, unit: weightUnit })}
            by={step('weight', kind, weightUnit)}
            max={weightUnit === 'kg' ? 700 : 1500}
            decimals
          />
        )}
        {a.reps && (
          <Stepper
            label="Reps"
            noun={{ less: 'Fewer reps', more: 'More reps' }}
            value={values.reps}
            onChange={(reps) => change({ reps: reps === null ? null : Math.round(reps) })}
            by={1}
            max={100}
          />
        )}
        {a.metres && (
          <Stepper
            label="Distance (m)"
            noun={{ less: 'Shorter', more: 'Longer' }}
            value={values.metres}
            onChange={(metres) => change({ metres: metres === null ? null : Math.round(metres) })}
            by={step('metres', kind, units)}
            min={1}
            max={1000}
          />
        )}
        {a.seconds && <TimeStepper kind={kind} target={target} value={values.seconds} onChange={(seconds) => change({ seconds })} />}
      </div>
      {a.reps && askRir && <RirPicker value={values.rir} onChange={(rir) => change({ rir })} />}
    </div>
  );
}

/** A timed set: Start counts up next to the target, and Done logs the time. */
export function Timer({ target, onDone }: { target: Target; onDone: (seconds: number) => void }) {
  const [from, setFrom] = useState<number | null>(null);
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    if (from === null) {
      return;
    }
    const timer = window.setInterval(() => setNow(Date.now()), 250);
    return () => window.clearInterval(timer);
  }, [from]);

  const goal = targetText(1, target);
  if (from === null) {
    return (
      <button type="button" className="button timer-start" onClick={() => { setFrom(Date.now()); setNow(Date.now()); }}>
        Start
      </button>
    );
  }
  const elapsed = Math.max(0, Math.floor((now - from) / 1000));
  return (
    <div className="timer">
      <p className="timer-count" role="timer">
        <span className="timer-digits">{`${Math.floor(elapsed / 60)}:${String(elapsed % 60).padStart(2, '0')}`}</span>
        <span className="muted small"> of {goal}</span>
      </p>
      <div className="row-actions">
        <button type="button" className="button button--soft" onClick={() => setFrom(null)}>
          Cancel
        </button>
        <button type="button" className="button" onClick={() => { onDone(Math.max(1, elapsed)); setFrom(null); }}>
          Done
        </button>
      </div>
    </div>
  );
}
