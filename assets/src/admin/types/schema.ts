/**
 * Option group schema shared with the PHP side (includes/Model/Schema_Sanitizer.php).
 * Keys this app does not know are kept as-is when saving: Pro owns them.
 */

export type BuiltinFieldType =
  | 'text'
  | 'textarea'
  | 'email'
  | 'url'
  | 'phone'
  | 'number'
  | 'select'
  | 'radio'
  | 'checkbox'
  | 'color_swatch'
  | 'label_swatch'
  | 'date'
  | 'time'
  | 'file'
  | 'heading'
  | 'paragraph';

export type PriceType = 'none' | 'flat' | 'percent';

/** How often a price is charged: per item (default, stored as no key) or once per cart line. */
export type PriceCharge = 'item' | 'line';

export interface PriceSpec {
  type: PriceType | string;
  amount: string;
  /** Only `line` is stored; a spec without it is charged per item. */
  charge?: 'line';
  [key: string]: unknown;
}

export interface FieldOption {
  id: string;
  label: string;
  price: PriceSpec;
  color?: string;
  [key: string]: unknown;
}

export type ConditionOperator =
  | 'equals'
  | 'not_equals'
  | 'greater_than'
  | 'less_than'
  | 'at_least'
  | 'at_most'
  | 'empty'
  | 'not_empty';

export interface ConditionRule {
  field: string;
  operator: ConditionOperator | string;
  value: string;
}

export interface Conditions {
  action: 'show' | 'hide';
  match: 'all' | 'any';
  rules: ConditionRule[];
}

export type FieldDefault = string | string[] | null;

export interface Field {
  id: string;
  type: BuiltinFieldType | string;
  label: string;
  description: string;
  required: boolean;
  placeholder: string;
  default: FieldDefault;
  price: PriceSpec;
  options: FieldOption[];
  settings: Record<string, unknown>;
  conditions: Conditions | null;
  [key: string]: unknown;
}

export type AssignmentScope = 'all' | 'rules' | 'none';

export interface AssignmentLists {
  products: number[];
  categories: number[];
  tags: number[];
}

export interface Assignment {
  scope: AssignmentScope;
  include: AssignmentLists;
  exclude: AssignmentLists;
}

export interface Group {
  id: number;
  title: string;
  enabled: boolean;
  menu_order: number;
  schema_version: number;
  fields: Field[];
  assignment: Assignment;
  /** Constructs this install cannot evaluate, e.g. `price_type:formula`. Non-empty = paused. */
  unsupported: string[];
}

/** Body sent when saving a group. */
export interface GroupInput {
  title: string;
  enabled: boolean;
  fields: Field[];
  assignment: Assignment;
}

export interface LookupItem {
  id: number;
  name: string;
  sku?: string;
}
