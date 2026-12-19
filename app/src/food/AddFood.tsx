import { useState } from 'react';
import { ApiError, lookupBarcode, searchFoods, type Food, type FoodSource, type Meal, type Usual } from '../api';
import { message } from '../lib';
import { AmountPicker, checkAmount, type Amount } from './Amount';
import { amountText, eaten, example, kcal, macrosText, MEAL_LABEL, MEALS, tidy } from './numbers';
import { Scanner } from './Scanner';
import { addFood, removeEntry } from './store';

/**
 * Adding a food: one panel, drawn under the meal whose Add food was tapped, or at the top of the
 * day. Usuals first, then scan, then search, then by hand: eating is repetitive, and search is
 * the slowest way and the only one that costs money. Which way was used last, and the usuals'
 * filter, belong to the screen around the panel, so they outlast it.
 */

export type Way = 'usual' | 'scan' | 'search' | 'hand';

const WAYS: { way: Way; label: string }[] = [
  { way: 'usual', label: 'Usual' },
  { way: 'scan', label: 'Scan' },
  { way: 'search', label: 'Search' },
  { way: 'hand', label: 'By hand' },
];

/** Usuals shown before "Show all". */
const FIRST_USUALS = 8;

type Props = {
  date: string;
  meal: Meal;
  onMeal: (meal: Meal) => void;
  way: Way | null;
  onWay: (way: Way) => void;
  filter: string;
  onFilter: (filter: string) => void;
  usuals: Usual[];
  /** Null at the top of the day, where the panel stays open. */
  onClose: (() => void) | null;
};

type Added = { ids: string[]; text: string };

export function AddFood({ date, meal, onMeal, way, onWay, filter, onFilter, usuals, onClose }: Props) {
  const [added, setAdded] = useState<Added | null>(null);
  const current: Way = way ?? (usuals.length > 0 ? 'usual' : 'search');

  const add = (items: { food: Food; amount: Amount; source: FoodSource; reference: string | null }[]) => {
    const ids = items.map((item) => addFood({ date, meal, food: item.food, ...item.amount, source: item.source, reference: item.reference }));
    const names = items.length === 1 ? (items[0]?.food.name ?? 'It') : `${items.length} foods`;
    setAdded({ ids, text: `Added ${names} to ${MEAL_LABEL[meal]}.` });
  };

  return (
    <div className="add-food stack">
      <div className="stack-s">
        <p className="label" id={`add-to-${date}`}>
          Add to
        </p>
        <div className="segmented segmented--four meal-pick" role="radiogroup" aria-labelledby={`add-to-${date}`}>
          {MEALS.map((m) => (
            <button key={m} type="button" role="radio" aria-checked={m === meal} onClick={() => onMeal(m)}>
              {MEAL_LABEL[m]}
            </button>
          ))}
        </div>
      </div>
      <div className="ways" role="tablist" aria-label="How to add food">
        {WAYS.map(({ way: w, label }) => (
          <button
            key={w}
            type="button"
            role="tab"
            aria-selected={w === current}
            onClick={() => {
              setAdded(null);
              onWay(w);
            }}
          >
            {label}
            {w === 'usual' && usuals.length > 0 && <span className="ways-count"> {usuals.length}</span>}
          </button>
        ))}
      </div>

      {added !== null && (
        <p className="added" role="status">
          <span>{added.text}</span>
          <button
            type="button"
            className="button--text"
            onClick={() => {
              added.ids.forEach(removeEntry);
              setAdded(null);
            }}
          >
            Undo
          </button>
        </p>
      )}

      {current === 'usual' && (
        <Usuals
          usuals={usuals}
          filter={filter}
          onFilter={onFilter}
          onAdd={(u) => add([{ food: u.food, amount: { amount: u.amount, unit: u.unit }, source: 'usual', reference: u.reference }])}
        />
      )}
      {current === 'scan' && <Scan key={date} onAdd={(food, amount, reference) => add([{ food, amount, source: 'barcode', reference }])} />}
      {current === 'search' && (
        <Search
          placeholder={example(meal, date)}
          onAdd={(items) => add(items.map(({ food, amount }) => ({ food, amount, source: 'search', reference: null })))}
        />
      )}
      {current === 'hand' && <ByHand onAdd={(food, source) => add([{ food, amount: { amount: 1, unit: 'serving' }, source, reference: null }])} />}

      {onClose !== null && (
        <button type="button" className="button--text add-close" onClick={onClose}>
          {added !== null ? 'Done' : 'Never mind'}
        </button>
      )}
    </div>
  );
}

// Usuals

function Usuals({ usuals, filter, onFilter, onAdd }: { usuals: Usual[]; filter: string; onFilter: (f: string) => void; onAdd: (u: Usual) => void }) {
  const [all, setAll] = useState(false);
  if (usuals.length === 0) {
    return <p className="muted">Nothing here yet. Foods you log show up here, and starred ones stay at the top.</p>;
  }
  const words = filter.trim().toLowerCase();
  const matching = words === '' ? usuals : usuals.filter((u) => u.food.name.toLowerCase().includes(words));
  const shown = all || words !== '' ? matching : matching.slice(0, FIRST_USUALS);
  return (
    <div className="stack-s">
      {usuals.length > 6 && (
        <input
          className="filter"
          type="search"
          placeholder="Filter your usuals"
          aria-label="Filter your usuals"
          value={filter}
          onChange={(e) => onFilter(e.target.value)}
        />
      )}
      {matching.length === 0 ? (
        <p className="muted">Nothing matches that.</p>
      ) : (
        <ul className="food-list">
          {shown.map((u) => {
            const numbers = eaten(u.food, u.amount, u.unit);
            return (
              <li key={`${u.food.name}\u0000${u.food.serving}`}>
                <button type="button" className="usual" onClick={() => onAdd(u)}>
                  <span className="usual-text">
                    <span className="food-name">
                      {u.food.name}
                      {u.favourite && (
                        <span className="star-mark" aria-label=", starred">
                          {' '}★
                        </span>
                      )}
                    </span>
                    <span className="muted small">
                      {amountText(u.amount, u.unit, u.food)} · {kcal(numbers.calories)} kcal
                    </span>
                  </span>
                  <span className="result-add" aria-hidden="true">
                    Add
                  </span>
                </button>
              </li>
            );
          })}
        </ul>
      )}
      {shown.length < matching.length && (
        <button type="button" className="button--text" onClick={() => setAll(true)}>
          Show all {matching.length}
        </button>
      )}
    </div>
  );
}

// A food found by scanning or searching, with how much of it

function Found({
  food,
  value,
  onValue,
  added,
  onAdd,
}: {
  food: Food;
  value: Amount;
  onValue: (a: Amount) => void;
  added: boolean;
  onAdd: () => void;
}) {
  const [open, setOpen] = useState(false);
  const ok = checkAmount(value, food) !== null;
  const numbers = eaten(food, value.amount, value.unit);
  return (
    <li className="found">
      <div className="found-row">
        <div className="found-text">
          <p className="food-name">{food.name}</p>
          <p className="muted small">
            {kcal(numbers.calories)} kcal{macrosText(numbers) !== '' ? ` · ${macrosText(numbers)}` : ''}
          </p>
          <button type="button" className="amount-button" aria-expanded={open} onClick={() => setOpen(!open)}>
            {amountText(value.amount, value.unit, food)}
            <span className="visually-hidden">: change the amount of {food.name}</span>
          </button>
        </div>
        <button type="button" className="button button--small" disabled={added || !ok} onClick={onAdd}>
          {added ? 'Added' : 'Add'}
        </button>
      </div>
      {open && (
        <AmountPicker
          food={food}
          value={value}
          onChange={(a, final) => {
            onValue(a);
            if (final) {
              setOpen(false);
            }
          }}
        />
      )}
    </li>
  );
}

const ONE: Amount = { amount: 1, unit: 'serving' };

function needsSignal(e: unknown, fallback: string): string {
  return e instanceof ApiError && e.status === 0 ? fallback : message(e);
}

// Scan

function Scan({ onAdd }: { onAdd: (food: Food, amount: Amount, reference: string) => void }) {
  const [scanning, setScanning] = useState(true);
  const [looking, setLooking] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [found, setFound] = useState<{ food: Food; guess: boolean; reference: string } | null>(null);
  const [value, setValue] = useState<Amount>(ONE);
  const [added, setAdded] = useState(false);

  const look = (code: string) => {
    setScanning(false);
    setLooking(true);
    setError(null);
    setFound(null);
    lookupBarcode(code)
      .then((r) => {
        setFound(r);
        setValue(ONE);
        setAdded(false);
      })
      .catch((e: unknown) => setError(needsSignal(e, 'Scanning needs a signal. Add it by hand, or from your usuals.')))
      .finally(() => setLooking(false));
  };

  if (scanning) {
    return <Scanner onCode={look} />;
  }
  return (
    <div className="stack-s">
      {looking && (
        <p className="muted" role="status">
          Looking it up…
        </p>
      )}
      {error !== null && <p className="alert">{error}</p>}
      {found?.guess && (
        <p className="note">Not in the barcode database, so these numbers are a best guess. Check them before adding.</p>
      )}
      {found !== null && (
        <ul className="food-list">
          <Found
            food={found.food}
            value={value}
            onValue={setValue}
            added={added}
            onAdd={() => {
              const ok = checkAmount(value, found.food);
              if (ok) {
                onAdd(found.food, ok, found.reference);
                setAdded(true);
              }
            }}
          />
        </ul>
      )}
      {!looking && (
        <button type="button" className="button button--soft" onClick={() => setScanning(true)}>
          Scan another
        </button>
      )}
    </div>
  );
}

// Search

function Search({ placeholder, onAdd }: { placeholder: string; onAdd: (items: { food: Food; amount: Amount }[]) => void }) {
  const [query, setQuery] = useState('');
  const [looking, setLooking] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [foods, setFoods] = useState<Food[] | null>(null);
  const [values, setValues] = useState<Amount[]>([]);
  const [added, setAdded] = useState<boolean[]>([]);

  const search = () => {
    const words = query.trim();
    if (words === '' || looking) {
      return;
    }
    setLooking(true);
    setError(null);
    setFoods(null);
    searchFoods(words)
      .then((r) => {
        setFoods(r.foods);
        setValues(r.foods.map(() => ONE));
        setAdded(r.foods.map(() => false));
      })
      .catch((e: unknown) => setError(needsSignal(e, 'Searching needs a signal. Add it by hand, or from your usuals.')))
      .finally(() => setLooking(false));
  };

  const addSome = (indexes: number[]) => {
    const items = indexes.flatMap((i) => {
      const food = foods?.[i];
      const amount = food ? checkAmount(values[i] ?? ONE, food) : null;
      return food && amount && !added[i] ? [{ i, food, amount }] : [];
    });
    if (items.length > 0) {
      onAdd(items);
      setAdded((a) => a.map((was, i) => was || items.some((item) => item.i === i)));
    }
  };

  const left = foods?.filter((_, i) => !added[i]).length ?? 0;
  return (
    <div className="stack-s">
      <form
        className="inline-form"
        onSubmit={(e) => {
          e.preventDefault();
          search();
        }}
      >
        <input
          type="search"
          enterKeyHint="search"
          placeholder={placeholder}
          aria-label="What did you eat?"
          maxLength={200}
          value={query}
          onChange={(e) => setQuery(e.target.value)}
        />
        <button type="submit" className="button button--soft button--small" disabled={looking || query.trim() === ''}>
          Search
        </button>
      </form>
      {looking && (
        <p className="muted" role="status">
          Looking it up…
        </p>
      )}
      {error !== null && <p className="alert">{error}</p>}
      {foods !== null && foods.length === 0 && <p className="muted">Nothing found. Try different wording, or add it by hand.</p>}
      {foods !== null && foods.length > 0 && (
        <>
          <ul className="food-list">
            {foods.map((food, i) => (
              <Found
                key={`${i}-${food.name}`}
                food={food}
                value={values[i] ?? ONE}
                onValue={(a) => setValues((v) => v.map((old, j) => (j === i ? a : old)))}
                added={added[i] ?? false}
                onAdd={() => addSome([i])}
              />
            ))}
          </ul>
          {foods.length > 1 && left > 0 && (
            <button type="button" className="button" onClick={() => addSome(foods.map((_, i) => i))}>
              {left === foods.length ? 'Add all' : `Add the other ${left === 1 ? 'one' : left}`}
            </button>
          )}
        </>
      )}
    </div>
  );
}

// By hand

type Typed = { name: string; serving: string; grams: string; calories: string; protein: string; carbs: string; fibre: string; fat: string };

const BLANK: Typed = { name: '', serving: '', grams: '', calories: '', protein: '', carbs: '', fibre: '', fat: '' };

/** A number typed, or null when the box is empty; NaN when it is not a number. */
function typedNumber(text: string): number | null {
  return text.trim() === '' ? null : Number(text.replace(',', '.'));
}

/** What is wrong with a food typed by hand, in the server's words, or the food. */
function handFood(t: Typed): Food | string {
  const calories = typedNumber(t.calories);
  if (calories === null || !Number.isFinite(calories) || calories < 0 || calories > 10000) {
    return 'Calories are from 0 to 10,000.';
  }
  const grams = typedNumber(t.grams);
  if (grams !== null && (!Number.isFinite(grams) || grams <= 0 || grams > 5000)) {
    return 'The weight of a serving is more than 0 and at most 5,000 g, or left empty.';
  }
  const macro = (text: string, label: string): number | null | string => {
    const n = typedNumber(text);
    return n !== null && (!Number.isFinite(n) || n < 0 || n > 1000) ? `${label} is from 0 to 1,000 g, or left empty.` : n;
  };
  const protein = macro(t.protein, 'Protein');
  const carbs = macro(t.carbs, 'Carbs');
  const fibre = macro(t.fibre, 'Fibre');
  const fat = macro(t.fat, 'Fat');
  for (const v of [protein, carbs, fibre, fat]) {
    if (typeof v === 'string') {
      return v;
    }
  }
  const number = (v: number | null | string) => (typeof v === 'number' ? Math.round(v * 10) / 10 : null);
  return {
    name: tidy(t.name) || 'Quick add',
    serving: tidy(t.serving) || '1 serving',
    serving_g: grams === null ? null : Math.round(grams * 10) / 10,
    calories: Math.round(calories * 10) / 10,
    protein: number(protein),
    carbs: number(carbs),
    fibre: number(fibre),
    fat: number(fat),
  };
}

function ByHand({ onAdd }: { onAdd: (food: Food, source: FoodSource) => void }) {
  const [typed, setTyped] = useState<Typed>(BLANK);
  const [error, setError] = useState<string | null>(null);
  const field = (key: keyof Typed, label: string, props: { decimal?: boolean; placeholder?: string; max?: number } = {}) => (
    <label className="field">
      <span>{label}</span>
      <input
        inputMode={props.decimal ? 'decimal' : undefined}
        autoComplete="off"
        placeholder={props.placeholder}
        maxLength={props.max}
        value={typed[key]}
        onChange={(e) => setTyped({ ...typed, [key]: e.target.value })}
      />
    </label>
  );
  return (
    <form
      className="stack"
      onSubmit={(e) => {
        e.preventDefault();
        const food = handFood(typed);
        if (typeof food === 'string') {
          setError(food);
          return;
        }
        onAdd(food, tidy(typed.name) === '' ? 'quick' : 'hand');
        setTyped(BLANK);
        setError(null);
      }}
    >
      <p className="muted small">Only know the calories? Fill in those, and leave the rest empty.</p>
      {field('name', 'What was it?', { placeholder: 'Quick add', max: 200 })}
      <div className="hand-serving">
        {field('serving', 'Serving', { placeholder: '1 serving', max: 60 })}
        {field('grams', 'Weighs (g)', { decimal: true })}
      </div>
      <div className="hand-numbers">
        {field('calories', 'Calories', { decimal: true })}
        {field('protein', 'Protein (g)', { decimal: true })}
        {field('carbs', 'Carbs (g)', { decimal: true })}
        {field('fibre', 'Fibre (g)', { decimal: true })}
        {field('fat', 'Fat (g)', { decimal: true })}
      </div>
      <p className="muted small">Carbs are the total on the label, fibre included.</p>
      {error !== null && (
        <p className="alert" role="alert">
          {error}
        </p>
      )}
      <button type="submit" className="button" disabled={typed.calories.trim() === ''}>
        Add it
      </button>
    </form>
  );
}
