/**
 * Money formatting with WooCommerce's settings (wc_price(), as plain text).
 */
import { round } from './pricing';
import type { CurrencyFormat } from './types';

export function formatPrice(value: number, decimals: number, currency: CurrencyFormat): string {
  const negative = value < 0;
  const [integer, fraction] = round(Math.abs(value), decimals)
    .toFixed(Math.max(0, decimals))
    .split('.');
  const grouped = integer.replace(/\B(?=(\d{3})+(?!\d))/g, currency.thousandSeparator);
  const number = fraction ? grouped + currency.decimalSeparator + fraction : grouped;
  const symbol = currency.symbol;

  let formatted: string;
  switch (currency.position) {
    case 'right':
      formatted = number + symbol;
      break;
    case 'left_space':
      formatted = symbol + ' ' + number;
      break;
    case 'right_space':
      formatted = number + ' ' + symbol;
      break;
    default:
      formatted = symbol + number;
  }

  return (negative ? '-' : '') + formatted;
}

/** "+€4.50" / "-€2.25". */
export function formatSigned(value: number, decimals: number, currency: CurrencyFormat): string {
  return (value < 0 ? '-' : '+') + formatPrice(Math.abs(value), decimals, currency);
}
