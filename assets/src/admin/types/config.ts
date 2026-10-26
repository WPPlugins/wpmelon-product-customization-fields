import type { ProRegistry } from './pro-registry';

export interface FieldTypeInfo {
  type: string;
  label: string;
  isChoice: boolean;
  /** Text-only element (heading, paragraph): no value, price or required flag. */
  isContent?: boolean;
  /** Number field (or a type built on it): the only target of number comparisons. */
  isNumber?: boolean;
}

export interface CurrencyInfo {
  symbol: string;
  position: 'left' | 'right' | 'left_space' | 'right_space';
  decimals: number;
  decimalSeparator: string;
  thousandSeparator: string;
}

/** `window.wpmPcf`, printed by includes/Admin/Admin_Page.php (filter `wpm_pcf_js_config`). */
export interface WpmPcfConfig {
  restNamespace: string;
  nonce: string;
  version: string;
  isPro: boolean;
  adminUrl: string;
  pageUrl: string;
  fieldTypes: FieldTypeInfo[];
  priceTypes: string[];
  currency: CurrencyInfo;
  upgradeUrl: string;
  productEditUrl: string;
}

declare global {
  interface Window {
    wpmPcf: WpmPcfConfig;
    __wpmPcfProRegistry?: ProRegistry;
  }
}
