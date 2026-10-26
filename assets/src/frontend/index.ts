/**
 * Storefront runtime entry: boots every options block on the page and exposes
 * window.wpmPcfFrontend for extensions (Pro field renderers, price types and
 * condition operators that mirror the server-side filters).
 */
import './frontend.css';
import { registerOperator, type Operator } from './conditions';
import { fieldTypeHandlers, registerFieldType } from './field-types';
import { OptionsForm, readControls, type FieldTypeHandler } from './form';
import { registerPriceType, type PriceType } from './pricing';
import type { FormConfig } from './types';
const forms: OptionsForm[] = [];

function boot(): void {
  document.querySelectorAll<HTMLElement>('.wpm-pcf[data-wpm-pcf]').forEach((root) => {
    if (root.dataset.wpmPcfReady === '1') return;
    const script = root.querySelector('script.wpm-pcf-config');
    if (!script?.textContent) return;

    let config: FormConfig;
    try {
      config = JSON.parse(script.textContent) as FormConfig;
    } catch {
      return;
    }

    root.dataset.wpmPcfReady = '1';
    const form = new OptionsForm(root, config, fieldTypeHandlers);
    forms.push(form);
    form.init();
  });
}

/** Re-evaluates every block and boots blocks added since (quick views). */
function refresh(): void {
  boot();
  forms.forEach((form) => form.update());
}

const api = {
  /** Built-in types cannot be replaced; the first registration of a new type wins. */
  registerFieldType(type: string, handler: FieldTypeHandler): void {
    if (registerFieldType(type, handler)) forms.forEach((form) => form.initType(type));
  },
  registerPriceType(name: string, type: PriceType): void {
    registerPriceType(name, type);
    refresh();
  },
  registerOperator(name: string, operator: Operator): void {
    registerOperator(name, operator);
    refresh();
  },
  readControls,
  refresh,
};

declare global {
  interface Window {
    wpmPcfFrontend?: typeof api;
  }
}

window.wpmPcfFrontend = api;

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', boot);
} else {
  boot();
}
