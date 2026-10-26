import { __, _n, sprintf } from '@wordpress/i18n';
import type {
  Assignment,
  ConditionOperator,
  ConditionRule,
  Conditions,
  Field,
  FieldOption,
  PriceCharge,
  PriceSpec,
} from '@/types/schema';

/** Random schema id, e.g. `f_k2m9q7xa` (same alphabet as the PHP sanitizer). */
export function generateId(prefix: 'f' | 'o'): string {
  const alphabet = 'abcdefghijklmnopqrstuvwxyz0123456789';
  const bytes = new Uint8Array(8);
  crypto.getRandomValues(bytes);
  let id = '';
  bytes.forEach((byte) => {
    id += alphabet[byte % alphabet.length];
  });
  return `${prefix}_${id}`;
}

export const NO_PRICE: PriceSpec = { type: 'none', amount: '0' };

export function isChoiceType(type: string): boolean {
  const info = window.wpmPcf?.fieldTypes.find((t) => t.type === type);
  if (info) return info.isChoice;
  return ['select', 'radio', 'checkbox', 'color_swatch', 'label_swatch'].includes(type);
}

/** Heading and paragraph: text only, and never the target of a condition rule. */
export function isContentType(type: string): boolean {
  const info = window.wpmPcf?.fieldTypes.find((t) => t.type === type);
  if (info) return info.isContent === true;
  return ['heading', 'paragraph'].includes(type);
}

/** Number fields (and types built on them): the only targets of number comparisons. */
export function isNumberType(type: string): boolean {
  const info = window.wpmPcf?.fieldTypes.find((t) => t.type === type);
  if (info) return info.isNumber === true;
  return type === 'number';
}

/** Fields a condition rule may depend on: earlier ones that hold a value. */
export function conditionTargets(fields: Field[], index: number): Field[] {
  return fields.slice(0, index).filter((field) => !isContentType(field.type));
}

/** Field types with a placeholder setting. */
const PLACEHOLDER_TYPES = ['text', 'textarea', 'email', 'url', 'phone', 'number', 'select'];

export function hasPlaceholder(type: string): boolean {
  return PLACEHOLDER_TYPES.includes(type);
}

/** `type` of the default value input (the textarea has its own control). */
export function valueInputType(type: string): 'text' | 'number' | 'date' | 'time' | 'email' | 'url' | 'tel' {
  switch (type) {
    case 'number':
    case 'date':
    case 'time':
    case 'email':
    case 'url':
      return type;
    case 'phone':
      return 'tel';
    default:
      return 'text';
  }
}

/** `type` of the value input of an "is" / "is not" rule: a time picker gives the stored HH:MM. */
export function conditionValueInputType(type: string): 'text' | 'time' {
  return type === 'time' ? 'time' : 'text';
}

/** A time field's step in seconds (the input's `step`), or undefined for whole minutes. */
export function timeStepSeconds(settings: Record<string, unknown>): number | undefined {
  const step = Number(settings.step);
  return Number.isInteger(step) && step > 1 && step <= 1440 ? step * 60 : undefined;
}

export function fieldTypeLabel(type: string): string {
  return window.wpmPcf?.fieldTypes.find((t) => t.type === type)?.label ?? type;
}

const SWATCH_COLORS = ['#1f2937', '#e5e7eb', '#dc2626', '#2563eb', '#16a34a', '#f59e0b', '#7c3aed', '#db2777'];

export function newOption(index: number, withColor: boolean): FieldOption {
  const option: FieldOption = {
    id: generateId('o'),
    /* translators: %d: option number */
    label: __('Option %d', 'wpmelon-product-customization-fields').replace('%d', String(index + 1)),
    price: { ...NO_PRICE },
  };
  if (withColor) option.color = SWATCH_COLORS[index % SWATCH_COLORS.length];
  return option;
}

/** A new field of the given type, with sensible defaults. */
export function newField(type: string, label: string): Field {
  const choice = isChoiceType(type);
  const settings: Record<string, unknown> =
    type === 'file' ? { allowed_types: ['jpg', 'png', 'pdf'], max_size_mb: 5 } : type === 'heading' ? { level: 'h3' } : {};
  return {
    id: generateId('f'),
    type,
    label,
    description: '',
    required: false,
    placeholder: '',
    default: null,
    price: { ...NO_PRICE },
    options: choice ? [newOption(0, type === 'color_swatch'), newOption(1, type === 'color_swatch')] : [],
    settings,
    conditions: null,
  };
}

/** Copy of a field with fresh field and option ids. */
export function cloneField(field: Field): Field {
  const idMap = new Map<string, string>();
  const options = field.options.map((option) => {
    const id = generateId('o');
    idMap.set(option.id, id);
    return { ...option, id, price: { ...option.price } };
  });
  const mapDefault = (value: Field['default']): Field['default'] => {
    if (Array.isArray(value)) return value.map((v) => idMap.get(v) ?? v);
    if (typeof value === 'string' && idMap.has(value)) return idMap.get(value) ?? value;
    return value;
  };
  return {
    ...field,
    id: generateId('f'),
    /* translators: %s: field label */
    label: __('%s (copy)', 'wpmelon-product-customization-fields').replace('%s', field.label),
    options,
    default: mapDefault(field.default),
    settings: { ...field.settings },
    conditions: field.conditions ? { ...field.conditions, rules: [...field.conditions.rules] } : null,
  };
}

export function operatorLabel(operator: ConditionOperator | string): string {
  switch (operator) {
    case 'equals':
      return __('is', 'wpmelon-product-customization-fields');
    case 'not_equals':
      return __('is not', 'wpmelon-product-customization-fields');
    case 'greater_than':
      return __('is greater than', 'wpmelon-product-customization-fields');
    case 'less_than':
      return __('is less than', 'wpmelon-product-customization-fields');
    case 'at_least':
      return __('is at least', 'wpmelon-product-customization-fields');
    case 'at_most':
      return __('is at most', 'wpmelon-product-customization-fields');
    case 'empty':
      return __('is empty', 'wpmelon-product-customization-fields');
    case 'not_empty':
      return __('is not empty', 'wpmelon-product-customization-fields');
    default:
      return operator;
  }
}

/** Mirrors `Condition_Evaluator::number_operators()`: number fields only. */
export const NUMBER_OPERATORS: ConditionOperator[] = ['greater_than', 'less_than', 'at_least', 'at_most'];

export const FREE_OPERATORS: ConditionOperator[] = ['equals', 'not_equals', ...NUMBER_OPERATORS, 'empty', 'not_empty'];

export function isNumberOperator(operator: string): boolean {
  return (NUMBER_OPERATORS as string[]).includes(operator);
}

/** Operators the editor offers for a rule on this field. */
export function operatorsFor(field: Pick<Field, 'type'>): ConditionOperator[] {
  return isNumberType(field.type) ? FREE_OPERATORS : FREE_OPERATORS.filter((op) => !isNumberOperator(op));
}

export function operatorNeedsValue(operator: string): boolean {
  return operator !== 'empty' && operator !== 'not_empty';
}

/** `Number_Field::parse_number()`'s syntax: '.' or ',' as the decimal separator, no exponent. */
export function isNumberText(value: string): boolean {
  return /^[+-]?(\d+(\.\d*)?|\.\d+)$/.test(value.trim().replace(/,/g, '.'));
}

/** Step of a number comparison's input: the source field's step, else "any". */
export function comparisonStep(field: Field): string {
  const step = field.settings.step;
  const text = (typeof step === 'number' ? String(step) : typeof step === 'string' ? step : '').trim().replace(',', '.');
  return isNumberText(text) && parseFloat(text) > 0 ? text : 'any';
}

/** First field with a number comparison that has no number to compare with. */
export function fieldWithIncompleteComparison(fields: Field[]): Field | undefined {
  return fields.find((field) =>
    field.conditions?.rules.some((rule) => isNumberOperator(rule.operator) && !isNumberText(rule.value))
  );
}

/** Mirrors `Schema_Sanitizer::MAX_RULES`: rules past this are dropped on save. */
export const MAX_CONDITION_RULES = 20;

/** True when a rule uses an operator only Pro can edit (Free shows a notice instead). */
export function hasProOnlyRules(conditions: Conditions | null): boolean {
  return conditions !== null && conditions.rules.some((rule) => !FREE_OPERATORS.includes(rule.operator as ConditionOperator));
}

/** A new rule on the nearest earlier field: "is not empty". */
export function newConditionRule(earlierFields: Field[]): ConditionRule {
  return { field: earlierFields[earlierFields.length - 1].id, operator: 'not_empty', value: '' };
}

export function addConditionRule(conditions: Conditions, earlierFields: Field[]): Conditions {
  if (conditions.rules.length >= MAX_CONDITION_RULES || earlierFields.length === 0) return conditions;
  return { ...conditions, rules: [...conditions.rules, newConditionRule(earlierFields)] };
}

/** Removing the last rule turns the conditions off. */
export function removeConditionRule(conditions: Conditions, index: number): Conditions | null {
  const rules = conditions.rules.filter((_, i) => i !== index);
  return rules.length > 0 ? { ...conditions, rules } : null;
}

/**
 * A new field resets the value, and the operator when the new field doesn't
 * offer it; an operator without a value clears it, a number comparison keeps
 * only a number.
 */
export function updateConditionRule(
  conditions: Conditions,
  index: number,
  patch: Partial<ConditionRule>,
  earlierFields: Field[]
): Conditions {
  const rules = conditions.rules.map((rule, i) => {
    if (i !== index) return rule;
    const next = { ...rule, ...patch };
    if (patch.field !== undefined && patch.field !== rule.field) {
      if (patch.value === undefined) next.value = '';
      const target = earlierFields.find((f) => f.id === next.field);
      if (target && !operatorsFor(target).includes(next.operator as ConditionOperator)) next.operator = 'not_empty';
    }
    if (!operatorNeedsValue(next.operator)) next.value = '';
    if (isNumberOperator(next.operator) && !isNumberText(next.value)) next.value = '';
    return next;
  });
  return { ...conditions, rules };
}

/**
 * Removes condition rules that no longer point at an earlier field holding a
 * value (after a reorder or delete), mirroring the server sanitizer.
 */
export function pruneConditions(fields: Field[]): Field[] {
  const earlier = new Set<string>();
  return fields.map((field) => {
    let conditions = field.conditions;
    if (conditions) {
      const rules = conditions.rules.filter((rule) => earlier.has(rule.field));
      conditions = rules.length > 0 ? { ...conditions, rules } : null;
    }
    if (!isContentType(field.type)) earlier.add(field.id);
    return conditions === field.conditions ? field : { ...field, conditions };
  });
}

/** Ids of fields whose conditions reference the given field. */
export function dependentsOf(fields: Field[], fieldId: string): Field[] {
  return fields.filter((f) => f.conditions?.rules.some((r) => r.field === fieldId));
}

export function assignmentSummary(assignment: Assignment): string {
  const { include, exclude, scope } = assignment;
  const excluded = exclude.products.length + exclude.categories.length + exclude.tags.length;
  const withExclusions = (text: string) =>
    excluded > 0
      ? sprintf(
          /* translators: 1: where the group applies, 2: number of exclusions */
          __('%1$s, %2$d excluded', 'wpmelon-product-customization-fields'),
          text,
          excluded
        )
      : text;

  if (scope === 'all') return withExclusions(__('All products', 'wpmelon-product-customization-fields'));
  if (scope === 'none') return __('Attached on product pages only', 'wpmelon-product-customization-fields');

  const parts: string[] = [];
  if (include.products.length)
    parts.push(
      /* translators: %d: number of products */
      sprintf(_n('%d product', '%d products', include.products.length, 'wpmelon-product-customization-fields'), include.products.length)
    );
  if (include.categories.length)
    parts.push(
      /* translators: %d: number of categories */
      sprintf(_n('%d category', '%d categories', include.categories.length, 'wpmelon-product-customization-fields'), include.categories.length)
    );
  if (include.tags.length)
    parts.push(
      /* translators: %d: number of tags */
      sprintf(_n('%d tag', '%d tags', include.tags.length, 'wpmelon-product-customization-fields'), include.tags.length)
    );
  if (parts.length === 0) return __('No products selected yet', 'wpmelon-product-customization-fields');
  return withExclusions(parts.join(', '));
}

/** How often a price is charged (the sanitizer's rule: `line` only on a priced spec). */
export function priceCharge(price: PriceSpec): PriceCharge {
  return price.type !== 'none' && price.charge === 'line' ? 'line' : 'item';
}

/** The spec with its charge set; per item is stored as no `charge` key. */
export function withCharge(price: PriceSpec, charge: PriceCharge): PriceSpec {
  const next: PriceSpec = { ...price };
  if (charge === 'line' && price.type !== 'none') next.charge = 'line';
  else delete next.charge;
  return next;
}

/** Plain-text price for summaries: "+€4.50", "+10%", "+€5.00 once". */
export function priceSummary(price: PriceSpec): string {
  const amount = Number(price.amount) || 0;
  if (price.type === 'none' || amount === 0) return '';
  const sign = amount < 0 ? '−' : '+';
  let text = price.type;
  if (price.type === 'percent') text = `${sign}${Math.abs(amount)}%`;
  if (price.type === 'flat') text = `${sign}${formatMoney(Math.abs(amount))}`;
  /* translators: %s: option price charged once per cart line, e.g. +€5.00 */
  return priceCharge(price) === 'line' ? sprintf(__('%s once', 'wpmelon-product-customization-fields'), text) : text;
}

export function formatMoney(amount: number): string {
  const c = window.wpmPcf?.currency ?? {
    symbol: '$',
    position: 'left',
    decimals: 2,
    decimalSeparator: '.',
    thousandSeparator: ',',
  };
  const fixed = amount.toFixed(c.decimals);
  const [int, frac] = fixed.split('.');
  const grouped = int.replace(/\B(?=(\d{3})+(?!\d))/g, c.thousandSeparator);
  const number = frac ? `${grouped}${c.decimalSeparator}${frac}` : grouped;
  switch (c.position) {
    case 'right':
      return `${number}${c.symbol}`;
    case 'left_space':
      return `${c.symbol} ${number}`;
    case 'right_space':
      return `${number} ${c.symbol}`;
    default:
      return `${c.symbol}${number}`;
  }
}
