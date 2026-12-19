import { useId, useState } from 'react';
import type { Food, FoodUnit } from '../api';
import { MAX_GRAMS, MAX_SERVINGS, servingsText } from './numbers';

/**
 * How much of a food: ½, 1, 1½ or 2 servings in a tap, or a number of servings or grams. Grams
 * only when the serving's weight is known, since they are worked out from it.
 */

export type Amount = { amount: number; unit: FoodUnit };

const PRESETS = [0.5, 1, 1.5, 2];

/** An amount the server takes: more than 0, at most 100 servings or 10,000 g, to the hundredth. */
export function checkAmount(a: Amount, food: Food): Amount | null {
  const amount = Math.round(a.amount * 100) / 100;
  if (!Number.isFinite(amount) || amount <= 0 || (a.unit === 'g' && food.serving_g === null)) {
    return null;
  }
  return amount <= (a.unit === 'g' ? MAX_GRAMS : MAX_SERVINGS) ? { amount, unit: a.unit } : null;
}

/**
 * The amount control. A preset is a final choice (`final`); typing is not, until it is saved or
 * added by the screen around it.
 */
export function AmountPicker({
  food,
  value,
  onChange,
}: {
  food: Food;
  value: Amount;
  onChange: (amount: Amount, final: boolean) => void;
}) {
  const id = useId();
  const preset = value.unit === 'serving' && PRESETS.includes(value.amount);
  const [typed, setTyped] = useState(preset ? '' : String(value.amount));
  const [unit, setUnit] = useState<FoodUnit>(value.unit);
  const grams = food.serving_g !== null;

  const type = (text: string, as: FoodUnit) => {
    setTyped(text);
    setUnit(as);
    const n = Number(text.replace(',', '.'));
    if (text.trim() !== '' && Number.isFinite(n) && n > 0) {
      onChange({ amount: n, unit: as }, false);
    }
  };

  return (
    <div className="amount-picker stack-s">
      <div className="segmented segmented--four" role="group" aria-label="Servings">
        {PRESETS.map((p) => (
          <button
            key={p}
            type="button"
            aria-pressed={value.unit === 'serving' && value.amount === p}
            onClick={() => {
              setTyped('');
              setUnit('serving');
              onChange({ amount: p, unit: 'serving' }, true);
            }}
          >
            {servingsText(p)}
          </button>
        ))}
      </div>
      <div className="amount-own">
        <label className="visually-hidden" htmlFor={`${id}-n`}>
          Or how many {unit === 'g' ? 'grams' : 'servings'}
        </label>
        <input
          id={`${id}-n`}
          className="amount-input"
          inputMode="decimal"
          autoComplete="off"
          placeholder="Amount"
          value={typed}
          onChange={(e) => type(e.target.value, unit)}
        />
        {grams ? (
          <div className="segmented amount-unit" role="group" aria-label="In">
            {(['serving', 'g'] as const).map((u) => (
              <button key={u} type="button" aria-pressed={unit === u} onClick={() => type(typed, u)}>
                {u === 'g' ? 'grams' : 'servings'}
              </button>
            ))}
          </div>
        ) : (
          <span className="muted small">servings</span>
        )}
      </div>
      <p className="muted small">
        A serving is {food.serving}
        {food.serving_g !== null && !/\bg\b/.test(food.serving) ? ` (${Math.round(food.serving_g)} g)` : ''}.
      </p>
    </div>
  );
}
