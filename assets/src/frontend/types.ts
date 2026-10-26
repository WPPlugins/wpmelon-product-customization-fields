/**
 * Shape of the JSON block printed by includes/Frontend/Product_Form_Renderer.php.
 */

/** Empty (null), one value, or a list of option ids. */
export type FieldValue = string | string[] | null;

/** Values keyed by group id, then field id. */
export type FormValues = Record<string, Record<string, FieldValue>>;

export interface PriceSpec {
  type: string;
  amount?: string;
  /** 'line': charged once per cart line (a one-time fee); otherwise per item. */
  charge?: string;
  [key: string]: unknown;
}

export interface ConditionRule {
  field: string;
  operator: string;
  value?: unknown;
}

export interface Conditions {
  action?: 'show' | 'hide';
  match?: 'all' | 'any';
  rules?: ConditionRule[];
}

/** The parts of a field the condition evaluator reads. */
export interface ConditionalField {
  id: string;
  conditions?: Conditions | null;
}

export interface OptionConfig {
  id: string;
  price: PriceSpec;
}

export interface FieldConfig extends ConditionalField {
  type: string;
  required: boolean;
  choice: boolean;
  price: PriceSpec | null;
  options: OptionConfig[];
}

export interface GroupConfig {
  id: number;
  fields: FieldConfig[];
}

/** Active price on the price-entry basis, and the factor to the display basis. */
export interface PriceBasis {
  price: number;
  ratio: number;
}

export interface CurrencyFormat {
  symbol: string;
  position: 'left' | 'right' | 'left_space' | 'right_space' | string;
  decimalSeparator: string;
  thousandSeparator: string;
}

export interface FormConfig {
  productId: number;
  /** Null for variable products: the basis comes from the selected variation. */
  base: PriceBasis | null;
  /** Tax ratio the price labels were rendered with (the parent's on a variable product). */
  ratio: number;
  variations: Record<string, PriceBasis>;
  decimals: number;
  currency: CurrencyFormat;
  groups: GroupConfig[];
  uploads: {
    url: string;
    nonceUrl: string;
    /** wp_rest nonce for logged-in visitors, '' for guests. */
    restNonce: string;
  };
  i18n: {
    required: string;
    options: string;
    once: string;
    /** "%s one-time fee": the wording of a flat label charged once per line. */
    onceSuffix: string;
    total: string;
    uploading: string;
    uploadFailed: string;
    uploadWait: string;
    fileType: string;
    fileSize: string;
    chooseFile: string;
    replaceFile: string;
    fileKept: string;
  };
}
