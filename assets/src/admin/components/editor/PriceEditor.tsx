import { __ } from '@wordpress/i18n';
import type { PriceSpec } from '@/types/schema';
import { useProReady } from '@/hooks/useProReady';
import { proRegistry } from '@/utils/pro-registry';
import { priceCharge, withCharge } from '@/utils/schema';

interface PriceEditorProps {
  value: PriceSpec;
  onChange: (value: PriceSpec) => void;
  /** Compact layout for option rows. */
  compact?: boolean;
  idPrefix: string;
}

const BUILTIN = ['none', 'flat', 'percent'];

function typeLabel(type: string, compact: boolean): string {
  switch (type) {
    case 'none':
      return compact
        ? __('No charge', 'wpmelon-product-customization-fields')
        : __('No extra charge', 'wpmelon-product-customization-fields');
    case 'flat':
      return __('Flat amount', 'wpmelon-product-customization-fields');
    case 'percent':
      return compact
        ? __('% of price', 'wpmelon-product-customization-fields')
        : __('Percentage of product price', 'wpmelon-product-customization-fields');
    default:
      return proRegistry.priceTypes.find((t) => t.type === type)?.label ?? type;
  }
}

/**
 * Price type + amount + charge (per item, or once per cart line). Pro price
 * types (formula) appear when Pro registers them; Free shows the formula
 * upsell next to the editor instead (OptionsEditor / FieldSettings), never as
 * a disabled choice here.
 */
export function PriceEditor({ value, onChange, compact = false, idPrefix }: PriceEditorProps) {
  useProReady();
  const types = [...BUILTIN, ...proRegistry.priceTypes.map((t) => t.type)];
  const known = types.includes(value.type);
  const symbol = window.wpmPcf?.currency.symbol ?? '$';

  if (!known) {
    // Saved with Pro, Pro inactive: keep the data, explain, allow a reset.
    return (
      <div className="wpm-pcf-flex wpm-pcf-items-center wpm-pcf-gap-2 wpm-pcf-text-[12px] wpm-pcf-text-warning-dark">
        <span>
          {/* translators: %s: price type name */}
          {__('Pro price type “%s”', 'wpmelon-product-customization-fields').replace('%s', value.type)}
        </span>
        <button
          type="button"
          className="wpm-pcf-cursor-pointer wpm-pcf-border-0 wpm-pcf-bg-transparent wpm-pcf-p-0 wpm-pcf-text-[12px] wpm-pcf-text-brand-700 wpm-pcf-underline"
          onClick={() => onChange({ type: 'none', amount: '0' })}
        >
          {__('Reset', 'wpmelon-product-customization-fields')}
        </button>
      </div>
    );
  }

  return (
    <div className="wpm-pcf-flex wpm-pcf-items-center wpm-pcf-gap-2">
      <select
        id={`${idPrefix}-type`}
        aria-label={__('Price type', 'wpmelon-product-customization-fields')}
        value={value.type}
        onChange={(e) => {
          const type = e.target.value;
          // "No charge" drops the charge setting; switching between priced types keeps it.
          onChange(withCharge({ ...value, type, amount: type === 'none' ? '0' : value.amount }, priceCharge(value)));
        }}
        className={compact ? 'wpm-pcf-w-[120px]' : 'wpm-pcf-min-w-[220px]'}
      >
        {types.map((type) => (
          <option key={type} value={type}>
            {typeLabel(type, compact)}
          </option>
        ))}
      </select>
      {value.type !== 'none' && (
        <div className="wpm-pcf-relative wpm-pcf-flex wpm-pcf-items-center">
          <input
            id={`${idPrefix}-amount`}
            type="number"
            step="any"
            inputMode="decimal"
            aria-label={__('Price amount', 'wpmelon-product-customization-fields')}
            value={value.amount === '0' ? '' : value.amount}
            placeholder="0"
            onChange={(e) => onChange({ ...value, amount: e.target.value === '' ? '0' : e.target.value })}
            className="wpm-pcf-w-[96px] wpm-pcf-pr-7"
          />
          <span className="wpm-pcf-pointer-events-none wpm-pcf-absolute wpm-pcf-right-2 wpm-pcf-text-[12px] wpm-pcf-text-text-tertiary">
            {value.type === 'percent' ? '%' : symbol}
          </span>
        </div>
      )}
      {value.type !== 'none' && (
        <select
          id={`${idPrefix}-charge`}
          aria-label={__('Charge', 'wpmelon-product-customization-fields')}
          title={__('Once per line: charged once for the cart line, whatever the quantity (set-up fees, engraving plates).', 'wpmelon-product-customization-fields')}
          value={priceCharge(value)}
          onChange={(e) => onChange(withCharge(value, e.target.value === 'line' ? 'line' : 'item'))}
          className={compact ? 'wpm-pcf-w-[124px]' : 'wpm-pcf-min-w-[140px]'}
        >
          <option value="item">{__('Per item', 'wpmelon-product-customization-fields')}</option>
          <option value="line">{__('Once per line', 'wpmelon-product-customization-fields')}</option>
        </select>
      )}
    </div>
  );
}
