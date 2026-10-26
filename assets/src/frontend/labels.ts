/**
 * Flat option prices on the product page follow the tax class of the product
 * being bought. The server renders them for the product (the parent of a
 * variable product) and marks each with data-flat (the amount on the
 * price-entry basis); when a variation with another tax ratio is chosen, the
 * labels are rewritten with its ratio. Percentages carry no data-flat: they
 * do not depend on the tax class. A label charged once per cart line also
 * carries data-once and keeps its "one-time fee" wording (`onceSuffix`).
 */
import { formatSigned } from './format';
import { round } from './pricing';
import type { CurrencyFormat } from './types';

export function relabelPrices(
  root: ParentNode,
  ratio: number,
  decimals: number,
  currency: CurrencyFormat,
  onceSuffix = '%s'
): void {
  root.querySelectorAll<HTMLElement>('[data-flat]').forEach((element) => {
    const amount = parseFloat(element.dataset.flat ?? '');
    if (!Number.isFinite(amount)) return;
    const money = formatSigned(round(amount * ratio, decimals), decimals, currency);
    const suffix = ` (${element.dataset.once ? onceSuffix.replace('%s', money) : money})`;
    // <option> text is "label (price)"; a .wpm-pcf-price span holds only the suffix.
    element.textContent =
      element instanceof HTMLOptionElement ? (element.dataset.label ?? '') + suffix : suffix;
  });
}
