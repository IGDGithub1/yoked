import { useState } from 'react';
import type { Answer, Answers, MacroKey, Macros, MacrosAnswer, Question } from './api';
import {
  feetAndInches,
  fromFeetAndInches,
  rateText,
  toKg,
  unitsOf,
  weightNumber,
  weightText,
  type Units,
} from './units';

/**
 * The profile's answers that the training quiz has no input for: a year, a height, a weight and
 * the macros. Heights go to the server in cm and weights in kg, whatever the person types in.
 * Each input keeps what is typed, so a half-typed number is not rewritten under the thumb.
 */

type Change = (value: Answer) => void;

/** Whole numbers only: a number, or '' while the field is empty or not a number. */
function whole(text: string): number | '' {
  return /^\d+$/.test(text.trim()) ? Number(text.trim()) : '';
}

export function YearInput({ value, onChange }: { value: Answer | undefined; onChange: Change }) {
  const [text, setText] = useState(typeof value === 'number' ? String(value) : '');
  return (
    <label className="field field--short">
      Year
      <input
        type="text"
        inputMode="numeric"
        autoComplete="bday-year"
        maxLength={4}
        value={text}
        onChange={(e) => {
          setText(e.target.value);
          onChange(whole(e.target.value));
        }}
      />
    </label>
  );
}

export function HeightInput({ value, answers, onChange }: { value: Answer | undefined; answers: Answers; onChange: Change }) {
  const units = unitsOf(answers.units);
  const cm = typeof value === 'number' ? value : null;
  const start = cm === null ? null : feetAndInches(cm);
  const [feet, setFeet] = useState(start ? String(start.feet) : '');
  const [inches, setInches] = useState(start ? String(start.inches) : '');
  const [metric, setMetric] = useState(cm === null ? '' : String(Math.round(cm * 10) / 10));

  if (units === 'kg') {
    return (
      <label className="field field--short">
        Centimetres
        <input
          type="text"
          inputMode="decimal"
          value={metric}
          onChange={(e) => {
            setMetric(e.target.value);
            const n = Number(e.target.value.replace(',', '.'));
            onChange(e.target.value.trim() === '' || !Number.isFinite(n) ? '' : Math.round(n * 10) / 10);
          }}
        />
      </label>
    );
  }
  const send = (f: string, i: string) => onChange(fromFeetAndInches(f, i) ?? '');
  return (
    <div className="measure">
      <label className="field">
        Feet
        <input
          type="text"
          inputMode="numeric"
          maxLength={1}
          value={feet}
          onChange={(e) => {
            setFeet(e.target.value);
            send(e.target.value, inches);
          }}
        />
      </label>
      <label className="field">
        Inches
        <input
          type="text"
          inputMode="decimal"
          maxLength={4}
          value={inches}
          onChange={(e) => {
            setInches(e.target.value);
            send(feet, e.target.value);
          }}
        />
      </label>
    </div>
  );
}

export function WeightInput({
  question,
  value,
  answers,
  onChange,
}: {
  question: Question;
  value: Answer | undefined;
  answers: Answers;
  onChange: Change;
}) {
  const units = unitsOf(answers.units);
  const [text, setText] = useState(typeof value === 'number' ? String(weightNumber(value, units)) : '');
  const none = value === 'none';
  const now = typeof answers.weight === 'number' ? answers.weight : null;
  const target = typeof value === 'number' ? value : null;

  return (
    <>
      <label className="field field--short">
        {units === 'lb' ? 'Pounds' : 'Kilograms'}
        <input
          type="text"
          inputMode="decimal"
          maxLength={6}
          value={text}
          onChange={(e) => {
            setText(e.target.value);
            onChange(toKg(e.target.value, units) ?? '');
          }}
        />
      </label>
      {question.none_label !== undefined && now !== null && target !== null && (
        <p className="muted">{towards(now, target, units)}</p>
      )}
      {question.none_label !== undefined && (
        <div className="choices">
          <label className="choice">
            <input
              type="radio"
              name={question.id}
              checked={none}
              onChange={() => {
                setText('');
                onChange('none');
              }}
            />
            <span>{question.none_label}</span>
          </label>
        </div>
      )}
    </>
  );
}

/** What a target weight means from here: how much to lose or gain, or keeping it. */
function towards(now: number, target: number, units: Units): string {
  const gap = Math.abs(target - now);
  if (gap <= 1) {
    return `That is within ${units === 'lb' ? '2 lb' : '1 kg'} of your weight now, so your calories keep it there.`;
  }
  return `That is ${weightText(gap, units)} to ${target < now ? 'lose' : 'gain'}.`;
}

/** The pace question's options, each saying what it means for this person in plain numbers. */
export function paceQuestion(question: Question, answers: Answers): Question {
  const now = typeof answers.weight === 'number' ? answers.weight : null;
  const target = typeof answers.target_weight === 'number' ? answers.target_weight : null;
  if (!question.rates || now === null || target === null) {
    return question;
  }
  const losing = target < now;
  const units = unitsOf(answers.units);
  return {
    ...question,
    options: question.options.map((option) => {
      const rate = question.rates?.[String(option.value)];
      if (!rate) {
        return option;
      }
      const kg = (now * (losing ? rate.lose : rate.gain)) / 100;
      return { ...option, hint: `${losing ? 'Losing' : 'Gaining'} ${rateText(kg, units)}.` };
    }),
  };
}

const MACROS: { key: MacroKey; label: string; unit: string }[] = [
  { key: 'calories', label: 'Calories', unit: 'kcal' },
  { key: 'protein', label: 'Protein', unit: 'g' },
  { key: 'carbs', label: 'Carbs', unit: 'g' },
  { key: 'fat', label: 'Fat', unit: 'g' },
];

export function asMacros(value: Answer | undefined): MacrosAnswer | null {
  return typeof value === 'object' && !Array.isArray(value) && 'style' in value ? value : null;
}

/** Calories in the protein, carbs and fat given: 4 kcal a gram, 9 for fat. */
export function kcalOf(own: Partial<Macros>): number | null {
  const { protein, carbs, fat } = own;
  return protein === undefined || carbs === undefined || fat === undefined ? null : protein * 4 + carbs * 4 + fat * 9;
}

export function MacrosInput({
  question,
  value,
  worked,
  onChange,
}: {
  question: Question;
  value: Answer | undefined;
  /** The worked-out targets, to start own numbers from. */
  worked: Macros | null;
  onChange: Change;
}) {
  const answer = asMacros(value);
  const own: Partial<Macros> = answer?.own ?? {};
  const [texts, setTexts] = useState<Record<MacroKey, string>>(() => ({
    calories: own.calories === undefined ? '' : String(own.calories),
    protein: own.protein === undefined ? '' : String(own.protein),
    carbs: own.carbs === undefined ? '' : String(own.carbs),
    fat: own.fat === undefined ? '' : String(own.fat),
  }));

  const setOwn = (next: Record<MacroKey, string>) => {
    setTexts(next);
    const numbers: Partial<Macros> = {};
    for (const { key } of MACROS) {
      const n = whole(next[key]);
      if (n !== '') {
        numbers[key] = n;
      }
    }
    onChange({ style: 'own', own: numbers });
  };

  const pick = (style: string) => {
    if (style !== 'own') {
      onChange({ style });
      return;
    }
    // Start from the worked-out numbers, if there are any, so there is less to type.
    const empty = MACROS.every(({ key }) => texts[key] === '');
    if (empty && worked) {
      setOwn({
        calories: String(worked.calories),
        protein: String(worked.protein),
        carbs: String(worked.carbs),
        fat: String(worked.fat),
      });
    } else {
      setOwn(texts);
    }
  };

  const sum = kcalOf(own);
  return (
    <>
      <fieldset className="choices" aria-labelledby="question-title">
        {question.options.map((option) => (
          <label key={String(option.value)} className="choice">
            <input
              type="radio"
              name={question.id}
              checked={answer?.style === option.value}
              onChange={() => pick(String(option.value))}
            />
            <span>
              {option.label}
              {option.hint && <span className="choice-note">{option.hint}</span>}
            </span>
          </label>
        ))}
      </fieldset>
      {answer?.style === 'own' && (
        <div className="stack-s">
          <div className="macro-fields">
            {MACROS.map(({ key, label, unit }) => (
              <label key={key} className="field">
                <span>
                  {label} <span className="muted">({unit})</span>
                </span>
                <input
                  type="text"
                  inputMode="numeric"
                  maxLength={4}
                  value={texts[key]}
                  onChange={(e) => setOwn({ ...texts, [key]: e.target.value })}
                />
              </label>
            ))}
          </div>
          {sum !== null && (
            <p className="muted">
              Protein, carbs and fat add up to {sum.toLocaleString()} kcal.{' '}
              {own.calories !== sum && (
                <button type="button" className="button--text" onClick={() => setOwn({ ...texts, calories: String(sum) })}>
                  Use {sum.toLocaleString()} kcal
                </button>
              )}
            </p>
          )}
        </div>
      )}
    </>
  );
}
