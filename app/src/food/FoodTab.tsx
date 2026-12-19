import { useEffect, useMemo, useRef, useState, type CSSProperties, type ReactNode } from 'react';
import type { FoodDay, FoodEntry, Meal, Profile, Targets, Totals } from '../api';
import { addDays, isoDate, parseDate } from '../lib';
import { SaveStatus } from '../gym/SaveStatus';
import { useGym } from '../gym/store';
import { toKg, weightNumber, weightText, type Units } from '../units';
import { AmountPicker, checkAmount, type Amount } from './Amount';
import { AddFood, type Way } from './AddFood';
import { amountText, grams, kcal, likelyMeal, macrosText, MEAL_LABEL, MEALS, usualsFor } from './numbers';
import { changeEntry, dayOf, loadDay, loadUsuals, refusedFor, removeEntry, setWeight, star, useFood, usualsOf } from './store';

/**
 * The Food tab (docs/specs/food-tracking.md): a day at a time. The date with arrows, four rings
 * for calories, protein, carbs and fat against the targets, the weight, then the four meals.
 *
 * Adding a food is one panel. It is open at the top of the day, and moves under a meal when that
 * meal's Add food is tapped, with that meal chosen. Where it is drawn and which meal it adds to
 * are two things: choosing another meal in the panel does not move it.
 */

type ProfileLoad = Profile | 'unavailable' | null;

type Props = {
  profile: ProfileLoad;
  units: Units;
  onOpenProfile: () => void;
  /** A weight reached the server: the profile, and its targets, have changed. */
  onWeightSent: () => void;
};

export function FoodTab({ profile, units, onOpenProfile, onWeightSent }: Props) {
  const food = useFood();
  useGym(); // So a change the server refused shows on its day.
  const [chosen, setChosen] = useState<string | null>(null);
  const date = chosen ?? food.today;
  const isToday = date === food.today;
  /** Where the panel is drawn: the top of the day, or under a meal. */
  const [at, setAt] = useState<'top' | Meal>('top');
  const [meal, setMeal] = useState<Meal | null>(null);
  const [way, setWay] = useState<Way | null>(null);
  const [filter, setFilter] = useState('');
  const [editing, setEditing] = useState<string | null>(null);

  useEffect(() => {
    void loadDay(date);
  }, [date]);
  useEffect(() => {
    void loadUsuals();
  }, []);
  const { weightSent } = food;
  const weighed = useRef(onWeightSent);
  weighed.current = onWeightSent;
  useEffect(() => {
    if (weightSent > 0) {
      weighed.current();
    }
  }, [weightSent]);

  const day = useMemo(() => dayOf(food, date), [food, date]);
  const usuals = useMemo(() => usualsOf(food), [food]);

  if (profile !== null && profile !== 'unavailable' && profile.targets === null) {
    return (
      <main className="page">
        <header className="home-header">
          <div>
            <p className="eyebrow">Food</p>
            <h1>Today</h1>
          </div>
        </header>
        <section className="card stack">
          <h2>Food starts with your profile</h2>
          <p className="muted">Your calorie and macro targets are worked out from it. It takes about two minutes.</p>
          <button type="button" className="button" onClick={onOpenProfile}>
            Finish your profile
          </button>
        </section>
      </main>
    );
  }

  const go = (next: string) => {
    setChosen(next === food.today ? null : next);
    setAt('top');
    setMeal(null);
    setEditing(null);
  };
  const forMeal = meal ?? (day === null ? 'breakfast' : likelyMeal(day, isToday ? new Date().getHours() : null));
  const panel = (
    <AddFood
      key={`${date}-${at}`}
      date={date}
      meal={forMeal}
      onMeal={setMeal}
      way={way}
      onWay={setWay}
      filter={filter}
      onFilter={setFilter}
      usuals={usualsFor(usuals, forMeal)}
      onClose={
        at === 'top'
          ? null
          : () => {
              setAt('top');
              setMeal(null);
            }
      }
    />
  );
  const refused = refusedFor(date, day);
  const missing = day !== null && food.days[date] === undefined;

  return (
    <main className="page food">
      <DayHeader date={date} today={food.today} onGo={go} />
      <SaveStatus />
      {refused !== null && <p className="alert">A change was not saved: {refused}</p>}

      {day === null ? (
        <div aria-busy="true" />
      ) : (
        <>
          {missing && (
            <p className="note">
              This day has not been opened with a signal yet, so foods from other phones are not shown. What you add is
              kept here and sent.
            </p>
          )}
          <section className="card stack" aria-label="The day so far">
            <Rings totals={day.totals} targets={day.targets} />
            <p className="muted small fibre">Fibre {grams(day.totals.fibre)} g</p>
          </section>
          <Weight date={date} isToday={isToday} kg={day.weight} units={units} />
          {at === 'top' && <section className="card">{panel}</section>}
          {MEALS.map((m) => (
            <MealCard
              key={m}
              meal={m}
              day={day}
              editing={editing}
              onEdit={setEditing}
              onAdd={() => {
                setAt(m);
                setMeal(m);
                setEditing(null);
              }}
              panel={at === m ? panel : null}
            />
          ))}
        </>
      )}
    </main>
  );
}

function dayTitle(date: string, today: string): string {
  if (date === today) {
    return 'Today';
  }
  if (date === isoDate(addDays(parseDate(today), -1))) {
    return 'Yesterday';
  }
  return parseDate(date).toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric' });
}

function DayHeader({ date, today, onGo }: { date: string; today: string; onGo: (date: string) => void }) {
  const step = (days: number) => onGo(isoDate(addDays(parseDate(date), days)));
  return (
    <header className="food-head">
      <div className="food-head-top">
        <p className="eyebrow">Food</p>
        {date !== today && (
          <button type="button" className="button--text" onClick={() => onGo(today)}>
            Back to today
          </button>
        )}
      </div>
      <div className="day-switch">
        <h1 aria-live="polite">{dayTitle(date, today)}</h1>
        <button type="button" className="icon-button" aria-label="The day before" onClick={() => step(-1)}>
          <Chevron left />
        </button>
        <button type="button" className="icon-button" aria-label="The day after" disabled={date >= today} onClick={() => step(1)}>
          <Chevron />
        </button>
      </div>
    </header>
  );
}

function Chevron({ left = false }: { left?: boolean }) {
  return (
    <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
      <path d={left ? 'M15 5l-7 7 7 7' : 'M9 5l7 7-7 7'} />
    </svg>
  );
}

// The rings: each number against its target. Past the target a ring is full and says so; it
// never turns red.

const RINGS: { key: keyof Totals & keyof Targets; label: string; unit: string }[] = [
  { key: 'calories', label: 'Calories', unit: '' },
  { key: 'protein', label: 'Protein', unit: ' g' },
  { key: 'carbs', label: 'Carbs', unit: ' g' },
  { key: 'fat', label: 'Fat', unit: ' g' },
];

function Rings({ totals, targets }: { totals: Totals; targets: Targets | null }) {
  return (
    <ul className="rings">
      {RINGS.map(({ key, label, unit }) => {
        const value = totals[key];
        const target = targets?.[key] ?? null;
        // Whole numbers: the rings are a glance, and the entries have the detail.
        const shown = kcal(value);
        const fill = target === null || target <= 0 ? 0 : Math.min(100, (value / target) * 100);
        const past = target !== null && value > target;
        const targetText = target === null ? null : `${kcal(target)}${unit}`;
        return (
          <li key={key} className={`ring ring--${key}`}>
            <span className="ring-dial" aria-hidden="true">
              <span className="ring-fill" style={{ '--fill': `${fill}%` } as CSSProperties} />
              <span className="ring-number">{shown}</span>
            </span>
            <span className="ring-label">{label}</span>
            <span className="ring-target muted" aria-hidden="true">
              {targetText === null ? 'no target' : `of ${targetText}`}
            </span>
            <span className="visually-hidden">
              : {shown}
              {unit} {targetText === null ? '' : `of ${targetText}`}
              {past ? ', past the target' : ''}
            </span>
          </li>
        );
      })}
    </ul>
  );
}

// Weight: one a day; a new one replaces the day's.

function Weight({ date, isToday, kg, units }: { date: string; isToday: boolean; kg: number | null; units: Units }) {
  const [open, setOpen] = useState(false);
  const [typed, setTyped] = useState('');
  const [error, setError] = useState<string | null>(null);
  useEffect(() => setOpen(false), [date]);

  if (!open) {
    return (
      <div className="weight-line">
        <span>
          Weight
          {kg !== null && <strong> · {weightText(kg, units)}</strong>}
        </span>
        <button
          type="button"
          className="button--text"
          onClick={() => {
            setTyped(kg === null ? '' : String(weightNumber(kg, units)));
            setError(null);
            setOpen(true);
          }}
        >
          {kg !== null ? 'Change' : isToday ? "Add today's" : "Add this day's"}
        </button>
      </div>
    );
  }
  return (
    <form
      className="card stack-s weight-form"
      onSubmit={(e) => {
        e.preventDefault();
        const value = toKg(typed, units);
        if (value === null || value < 30 || value > 300) {
          setError(units === 'lb' ? 'A weight is from 67 to 661 lb.' : 'A weight is from 30 to 300 kg.');
          return;
        }
        setWeight(date, value);
        setOpen(false);
      }}
    >
      <label className="field field--short" htmlFor={`weight-${date}`}>
        Weight in {units === 'lb' ? 'pounds' : 'kilograms'}
      </label>
      <div className="inline-form">
        <input id={`weight-${date}`} inputMode="decimal" autoComplete="off" value={typed} onChange={(e) => setTyped(e.target.value)} autoFocus />
        <button type="submit" className="button button--small">
          Save
        </button>
        <button type="button" className="button--text" onClick={() => setOpen(false)}>
          Cancel
        </button>
      </div>
      {error !== null && (
        <p className="alert" role="alert">
          {error}
        </p>
      )}
    </form>
  );
}

// A meal and its foods

function MealCard({
  meal,
  day,
  editing,
  onEdit,
  onAdd,
  panel,
}: {
  meal: Meal;
  day: FoodDay;
  editing: string | null;
  onEdit: (id: string | null) => void;
  onAdd: () => void;
  panel: ReactNode;
}) {
  const entries = day.meals[meal];
  const calories = entries.reduce((sum, e) => sum + e.eaten.calories, 0);
  const macros = macrosText({
    calories,
    protein: entries.reduce((sum, e) => sum + (e.eaten.protein ?? 0), 0),
    carbs: entries.reduce((sum, e) => sum + (e.eaten.carbs ?? 0), 0),
    fibre: null,
    fat: entries.reduce((sum, e) => sum + (e.eaten.fat ?? 0), 0),
  });
  return (
    <section className="card meal" aria-labelledby={`meal-${meal}`}>
      <div className="meal-head">
        <h2 id={`meal-${meal}`}>{MEAL_LABEL[meal]}</h2>
        <span className="muted small">{entries.length === 0 ? 'Nothing yet' : `${kcal(calories)} kcal`}</span>
      </div>
      {entries.length > 0 && (
        <ul className="entries">
          {entries.map((entry) => (
            <Entry key={entry.id} entry={entry} date={day.date} open={editing === entry.id} onOpen={(o) => onEdit(o ? entry.id : null)} />
          ))}
        </ul>
      )}
      {entries.length > 1 && <p className="muted small meal-macros">{macros}</p>}
      {panel === null ? (
        <button type="button" className="button--text meal-add" onClick={onAdd}>
          Add food<span className="visually-hidden"> to {MEAL_LABEL[meal].toLowerCase()}</span>
        </button>
      ) : (
        <div className="meal-panel">{panel}</div>
      )}
    </section>
  );
}

/**
 * A food eaten. Its amount is a button that opens the amount; the star, on the food just eaten,
 * is how the usuals fill up without anyone curating them.
 */
function Entry({ entry, date, open, onOpen }: { entry: FoodEntry; date: string; open: boolean; onOpen: (open: boolean) => void }) {
  const { food } = entry;
  return (
    <li className="entry">
      <div className="entry-row">
        <button type="button" className="entry-main" aria-expanded={open} onClick={() => onOpen(!open)}>
          <span className="food-name">{food.name}</span>
          <span className="entry-amount">
            {amountText(entry.amount, entry.unit, food)}
            <span className="visually-hidden">: change the amount, or remove it</span>
          </span>
        </button>
        <span className="entry-kcal">
          {kcal(entry.eaten.calories)}
          <span className="visually-hidden"> kcal</span>
        </span>
        <button
          type="button"
          className="star"
          aria-pressed={entry.favourite}
          aria-label={entry.favourite ? `Unstar ${food.name}` : `Star ${food.name}, to keep it at the top of your usuals`}
          onClick={() => star(food, entry.reference, !entry.favourite)}
        >
          <StarIcon filled={entry.favourite} />
        </button>
      </div>
      {open && <EntryAmount entry={entry} date={date} onClose={() => onOpen(false)} />}
    </li>
  );
}

function EntryAmount({ entry, date, onClose }: { entry: FoodEntry; date: string; onClose: () => void }) {
  const [value, setValue] = useState<Amount>({ amount: entry.amount, unit: entry.unit });
  const checked = checkAmount(value, entry.food);
  const save = (a: Amount) => {
    const ok = checkAmount(a, entry.food);
    if (ok && (ok.amount !== entry.amount || ok.unit !== entry.unit)) {
      changeEntry(date, entry, ok);
    }
    onClose();
  };
  return (
    <div className="entry-edit stack-s">
      <p className="label">How much did you have?</p>
      <AmountPicker food={entry.food} value={value} onChange={(a, final) => (final ? save(a) : setValue(a))} />
      <div className="entry-edit-actions">
        <button type="button" className="button button--small" disabled={checked === null} onClick={() => save(value)}>
          Save
        </button>
        <button type="button" className="button button--soft button--small" onClick={() => removeEntry(entry.id)}>
          Remove
        </button>
        <button type="button" className="button--text" onClick={onClose}>
          Cancel
        </button>
      </div>
    </div>
  );
}

function StarIcon({ filled }: { filled: boolean }) {
  return (
    <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill={filled ? 'currentColor' : 'none'} stroke="currentColor" strokeWidth="1.75" strokeLinejoin="round">
      <path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z" />
    </svg>
  );
}
