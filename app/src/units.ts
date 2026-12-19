/**
 * Heights and weights: the server keeps centimetres and kilograms, and people see their own
 * units. 'lb' means pounds, feet and inches; 'kg' means kilograms and centimetres.
 */

export type Units = 'lb' | 'kg';

const KG_PER_LB = 0.45359237;
const CM_PER_INCH = 2.54;

export function unitsOf(answer: unknown): Units {
  return answer === 'kg' ? 'kg' : 'lb';
}

/** A weight as a number to show in an input: pounds or kilograms, to a tenth, no trailing ".0". */
export function weightNumber(kg: number, units: Units): number {
  return Math.round((units === 'lb' ? kg / KG_PER_LB : kg) * 10) / 10;
}

/** What someone typed, in kilograms to the hundredth, or null if it is not a number. */
export function toKg(typed: string, units: Units): number | null {
  const n = Number(typed.replace(',', '.'));
  if (typed.trim() === '' || !Number.isFinite(n)) {
    return null;
  }
  return Math.round((units === 'lb' ? n * KG_PER_LB : n) * 100) / 100;
}

export function weightText(kg: number, units: Units): string {
  return `${weightNumber(kg, units).toLocaleString()} ${units}`;
}

/** A change in weight a week, in words: "about ½ lb a week". */
export function rateText(kg: number, units: Units): string {
  const amount = units === 'lb' ? kg / KG_PER_LB : kg;
  // Halves are as fine as anyone can feel a week's change, and below a quarter it is "a little".
  const halves = Math.round(amount * 2) / 2;
  if (halves < 0.5) {
    const quarter = Math.round(amount * 4) / 4;
    return quarter <= 0 ? 'a little each week' : `about ¼ ${units} a week`;
  }
  const whole = Math.floor(halves);
  const text = halves === whole ? String(whole) : whole === 0 ? '½' : `${whole}½`;
  return `about ${text} ${units} a week`;
}

/** Feet and whole inches for a height in cm. */
export function feetAndInches(cm: number): { feet: number; inches: number } {
  const total = Math.round(cm / CM_PER_INCH);
  return { feet: Math.floor(total / 12), inches: total % 12 };
}

/** Centimetres to the tenth for feet and inches typed, or null if neither is a number. */
export function fromFeetAndInches(feet: string, inches: string): number | null {
  const f = feet.trim() === '' ? 0 : Number(feet);
  const i = inches.trim() === '' ? 0 : Number(inches.replace(',', '.'));
  if ((feet.trim() === '' && inches.trim() === '') || !Number.isFinite(f) || !Number.isFinite(i)) {
    return null;
  }
  return Math.round((f * 12 + i) * CM_PER_INCH * 10) / 10;
}

export function heightText(cm: number, units: Units): string {
  if (units === 'kg') {
    return `${Math.round(cm)} cm`;
  }
  const { feet, inches } = feetAndInches(cm);
  return `${feet} ft ${inches} in`;
}
