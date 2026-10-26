/**
 * Conditional visibility. Mirrors includes/Services/Condition_Evaluator.php;
 * tests/shared/condition-cases.json pins both.
 *
 * - A field without conditions is visible.
 * - Rules are combined with `match` (all/any); `show` shows the field when they
 *   pass, `hide` hides it.
 * - A rule reads an earlier field of the same group. A hidden field reads as
 *   empty for every field after it.
 * - `equals` means "includes" for lists, compares numbers numerically and text
 *   case-insensitively. An unknown operator fails.
 * - greater_than, less_than, at_least and at_most compare numbers read like
 *   Number_Field::parse_number() ('.' or ',' decimals, no exponent). An empty,
 *   non-numeric or list value, or a non-numeric rule value, fails all four.
 */
import type { ConditionalField, Conditions, FieldValue } from './types';

export type Operator = (value: FieldValue, ruleValue: unknown) => boolean;

// PHP's is_numeric() for the strings we compare (already trimmed).
const NUMERIC = /^[+-]?(\d+(\.\d*)?|\.\d+)([eE][+-]?\d+)?$/;

export function isEmpty(value: FieldValue | undefined): boolean {
  return (
    value === null ||
    value === undefined ||
    value === '' ||
    (Array.isArray(value) && value.length === 0)
  );
}

function scalarString(value: unknown): string | null {
  if (typeof value === 'string') return value;
  if (typeof value === 'number') return String(value);
  if (typeof value === 'boolean') return value ? '1' : '';
  return null;
}

// Number_Field::parse_number(): '.' or ',' as the decimal separator, no exponent.
const DECIMAL = /^[+-]?(\d+(\.\d*)?|\.\d+)$/;

export function parseNumber(value: unknown): number | null {
  const text = scalarString(value);
  if (text === null) return null;
  const normalized = text.trim().replace(/,/g, '.');
  return DECIMAL.test(normalized) ? parseFloat(normalized) : null;
}

function compare(
  value: FieldValue,
  ruleValue: unknown,
  test: (a: number, b: number) => boolean
): boolean {
  const actual = Array.isArray(value) ? null : parseNumber(value);
  const target = parseNumber(ruleValue);
  return actual !== null && target !== null && test(actual, target);
}

export function equals(value: FieldValue, ruleValue: unknown): boolean {
  const rule = scalarString(ruleValue);
  if (isEmpty(value) || rule === null) return false;
  const target = rule.trim();
  if (Array.isArray(value)) return value.map(String).includes(target);
  const actual = String(value).trim();
  if (NUMERIC.test(actual) && NUMERIC.test(target)) {
    return Math.abs(parseFloat(actual) - parseFloat(target)) < 1e-9;
  }
  return actual.toLowerCase() === target.toLowerCase();
}

const operators: Record<string, Operator> = {
  equals,
  not_equals: (value, ruleValue) => !equals(value, ruleValue),
  empty: (value) => isEmpty(value),
  not_empty: (value) => !isEmpty(value),
  greater_than: (value, ruleValue) => compare(value, ruleValue, (a, b) => a > b),
  less_than: (value, ruleValue) => compare(value, ruleValue, (a, b) => a < b),
  at_least: (value, ruleValue) => compare(value, ruleValue, (a, b) => a >= b),
  at_most: (value, ruleValue) => compare(value, ruleValue, (a, b) => a <= b),
};

/** Adds an operator (Pro). Built-ins cannot be replaced, as on the server. */
export function registerOperator(name: string, operator: Operator): void {
  if (!(name in operators)) operators[name] = operator;
}

function passes(
  conditions: Conditions | null | undefined,
  effective: Record<string, FieldValue>
): boolean {
  if (!conditions || !Array.isArray(conditions.rules) || conditions.rules.length === 0) return true;

  const results = conditions.rules.map((rule) => {
    const operator = operators[String(rule?.operator ?? '')];
    if (!operator) return false;
    return operator(effective[String(rule.field ?? '')] ?? null, rule.value ?? null);
  });

  const passed = conditions.match === 'any' ? results.includes(true) : !results.includes(false);
  return conditions.action === 'hide' ? !passed : passed;
}

/** Field id => visible. */
export function visibility(
  fields: ConditionalField[],
  values: Record<string, FieldValue | undefined>
): Record<string, boolean> {
  const visible: Record<string, boolean> = {};
  const effective: Record<string, FieldValue> = {};

  for (const field of fields) {
    const shown = passes(field.conditions, effective);
    visible[field.id] = shown;
    effective[field.id] = shown ? (values[field.id] ?? null) : null;
  }

  return visible;
}
