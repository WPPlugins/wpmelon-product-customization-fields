/**
 * Option amounts. Mirrors includes/Services/Price_Calculator.php;
 * tests/shared/pricing-cases.json pins both.
 */
import type { FieldValue, PriceSpec } from './types';

export interface PriceContext {
  value?: FieldValue;
  [key: string]: unknown;
}

export type PriceType = (spec: PriceSpec, base: number, context: PriceContext) => number;

/** PHP's (float) cast for the decimal strings we store. */
export function toNumber(raw: unknown): number {
  const number = parseFloat(String(raw ?? ''));
  return Number.isFinite(number) ? number : 0;
}

const types: Record<string, PriceType> = {
  none: () => 0,
  flat: (spec) => toNumber(spec.amount),
  percent: (spec, base) => (base * toNumber(spec.amount)) / 100,
};

/** Adds a price type (Pro). Built-ins cannot be replaced, as on the server. */
export function registerPriceType(name: string, type: PriceType): void {
  if (!(name in types)) types[name] = type;
}

export function supportsPriceType(name: string): boolean {
  return name in types;
}

// Moves the decimal point through the number's shortest text form, so 1.005
// stays 1.005 instead of becoming 1.00499999… (as PHP's round() does).
function shift(value: number, places: number): number {
  const [mantissa, exponent = '0'] = String(value).split('e');
  return Number(`${mantissa}e${Number(exponent) + places}`);
}

/** Rounds half away from zero to `decimals` places. */
export function round(value: number, decimals: number): number {
  const places = Math.max(0, decimals);
  const rounded = Math.sign(value) * shift(Math.round(shift(Math.abs(value), places)), -places);
  return rounded === 0 ? 0 : rounded;
}

/** Unit amount of one price spec, rounded; 0 for an unknown type. */
export function amount(
  spec: PriceSpec | null | undefined,
  base: number,
  decimals: number,
  context: PriceContext = {}
): number {
  if (!spec) return 0;
  const type = types[String(spec.type ?? 'none')];
  return type ? round(toNumber(type(spec, base, context)), decimals) : 0;
}
