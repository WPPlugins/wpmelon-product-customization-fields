/**
 * Price preview of the selected options. Mirrors the line maths of
 * includes/Services/Selection_Resolver.php: each part is rounded, each field's
 * line is rounded (per-item and once-per-line parts separately), then the
 * totals. Hidden and empty fields cost nothing.
 */
import { isEmpty, visibility } from './conditions';
import { amount, round } from './pricing';
import type { FieldConfig, FormValues, GroupConfig, PriceSpec } from './types';

/** Option amounts on the price-entry basis: per unit, and once per cart line. */
export interface OptionTotals {
  item: number;
  once: number;
}

/** Whether a spec is charged once per cart line (a one-time fee). */
export function isOnce(spec: PriceSpec | null | undefined): boolean {
  return spec?.charge === 'line';
}

function fieldAmounts(
  field: FieldConfig,
  value: string | string[],
  base: number,
  decimals: number
): OptionTotals {
  const specs: Array<PriceSpec | null> = field.choice
    ? (Array.isArray(value) ? value : [value]).map(
        (id) => field.options.find((candidate) => candidate.id === id)?.price ?? null
      )
    : [field.price];

  let item = 0;
  let once = 0;
  for (const spec of specs) {
    const part = amount(spec, base, decimals, { value });
    if (isOnce(spec)) once += part;
    else item += part;
  }
  return { item: round(item, decimals), once: round(once, decimals) };
}

/** Amounts of every visible, filled field, on the price-entry basis. */
export function optionsTotals(
  groups: GroupConfig[],
  values: FormValues,
  base: number,
  decimals: number
): OptionTotals {
  let item = 0;
  let once = 0;

  for (const group of groups) {
    const groupValues = values[String(group.id)] ?? {};
    const visible = visibility(group.fields, groupValues);

    for (const field of group.fields) {
      const value = groupValues[field.id] ?? null;
      if (!visible[field.id] || value === null || isEmpty(value)) continue;
      const amounts = fieldAmounts(field, value, base, decimals);
      item += amounts.item;
      once += amounts.once;
    }
  }

  return { item: round(item, decimals), once: round(once, decimals) };
}

/**
 * Display amounts for the live total, converted with the tax ratio: the
 * per-item options for the quantity, the one-time fees once, and the whole
 * line. The line price never goes below zero (Cart_Pricing clamps base +
 * options at zero), and neither does the total (WooCommerce caps negative
 * fees at the order total).
 */
export function displayTotals(
  base: number,
  options: OptionTotals,
  ratio: number,
  quantity: number,
  decimals: number
): { options: number; once: number; total: number } {
  const line = round(Math.max(0, base + options.item) * ratio * quantity, decimals);
  const once = round(options.once * ratio, decimals);
  return {
    options: round(options.item * ratio * quantity, decimals),
    once,
    total: Math.max(0, round(line + once, decimals)),
  };
}
