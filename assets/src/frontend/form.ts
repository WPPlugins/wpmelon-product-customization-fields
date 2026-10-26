/**
 * One rendered options block inside an add-to-cart form: conditional
 * visibility, the live total and required hints. The server re-validates and
 * re-prices everything; this is only a preview.
 */
import { isEmpty, visibility } from './conditions';
import { formatPrice, formatSigned } from './format';
import { relabelPrices } from './labels';
import { blockSubmitWhileUploading, syncUploadGuard } from './upload-guard';
import { displayTotals, optionsTotals } from './preview';
import type { FieldConfig, FieldValue, FormConfig, FormValues, PriceBasis } from './types';

/** Where a field sits, for handlers that talk to the server (uploads). */
export interface FieldContext {
  config: FormConfig;
  productId: number;
  groupId: number;
  fieldId: string;
}

export interface FieldTypeHandler {
  /** Reads the field's value from its wrapper (default: the inputs inside it). */
  read?: (wrapper: HTMLElement) => FieldValue;
  /** Called once per rendered field of this type. */
  init?: (wrapper: HTMLElement, refresh: () => void, context: FieldContext) => void;
}

type Control = HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement;

interface JQueryLike {
  (element: Element): { on: (events: string, handler: () => void) => unknown };
}

/** Value of the controls inside a field wrapper. */
export function readControls(wrapper: HTMLElement): FieldValue {
  const list: string[] = [];
  let multiple = false;
  let single = '';

  wrapper.querySelectorAll<Control>('input, select, textarea').forEach((control) => {
    if (control instanceof HTMLInputElement && control.type === 'checkbox') {
      multiple = true;
      if (control.checked) list.push(control.value);
    } else if (control instanceof HTMLInputElement && control.type === 'radio') {
      if (control.checked) single = control.value;
    } else if (!(control instanceof HTMLInputElement && control.type === 'file')) {
      single = control.value;
    }
  });

  if (multiple) return list.length > 0 ? list : null;
  const value = single.trim();
  return value === '' ? null : value;
}

export class OptionsForm {
  private readonly root: HTMLElement;
  private readonly config: FormConfig;
  private readonly handlers: Record<string, FieldTypeHandler>;
  private readonly form: HTMLFormElement | null;
  private readonly totals: HTMLElement | null;
  private readonly touched = new Set<HTMLElement>();
  private scheduled = false;
  private labelRatio: number;

  constructor(root: HTMLElement, config: FormConfig, handlers: Record<string, FieldTypeHandler>) {
    this.root = root;
    this.config = config;
    this.handlers = handlers;
    this.form = root.closest('form');
    this.totals = root.querySelector<HTMLElement>('.wpm-pcf-totals');
    this.labelRatio = config.ratio;
  }

  init(): void {
    for (const { field, wrapper, groupId } of this.fields())
      this.initField(field, wrapper, groupId);

    const scope: HTMLElement = this.form ?? this.root;
    scope.addEventListener('input', (event) => this.onEdit(event));
    scope.addEventListener('change', (event) => this.onEdit(event));
    this.root.addEventListener('focusout', (event) => this.onBlur(event));
    this.form?.addEventListener('submit', (event) => this.onSubmit(event));
    if (this.form) blockSubmitWhileUploading(this.form, this.root, () => this.config.i18n.uploadWait);

    // WooCommerce sets the variation with jQuery, which native listeners never
    // see. Its events are only a trigger: the price comes from our own map.
    const jq = (window as unknown as { jQuery?: JQueryLike }).jQuery;
    if (jq && this.form) {
      jq(this.form).on('found_variation reset_data woocommerce_variation_has_changed', () =>
        this.schedule()
      );
    }

    this.update();
  }

  /** Recomputes visibility and totals now. */
  update(): void {
    this.scheduled = false;
    const values = this.applyVisibility();
    syncUploadGuard(this.form, this.root, this.config.i18n.uploadWait);
    this.renderLabels();
    this.renderTotals(values);
    this.touched.forEach((wrapper) => this.check(wrapper));
  }

  private schedule(): void {
    if (this.scheduled) return;
    this.scheduled = true;
    // After the current handlers: WooCommerce sets variation_id after its own events fire.
    window.setTimeout(() => this.update(), 0);
  }

  /** Runs a handler registered after this block booted. */
  initType(type: string): void {
    for (const { field, wrapper, groupId } of this.fields()) {
      if (field.type === type) this.initField(field, wrapper, groupId);
    }
    this.schedule();
  }

  private initField(field: FieldConfig, wrapper: HTMLElement, groupId: string): void {
    this.handlers[field.type]?.init?.(wrapper, () => this.schedule(), {
      config: this.config,
      productId: this.config.productId,
      groupId: Number(groupId),
      fieldId: field.id,
    });
  }

  private fields(): Array<{ field: FieldConfig; wrapper: HTMLElement; groupId: string }> {
    const found: Array<{ field: FieldConfig; wrapper: HTMLElement; groupId: string }> = [];
    for (const group of this.config.groups) {
      const groupEl = this.root.querySelector<HTMLElement>(
        `.wpm-pcf-group[data-group="${group.id}"]`
      );
      if (!groupEl) continue;
      for (const field of group.fields) {
        const wrapper = groupEl.querySelector<HTMLElement>(
          `[data-field="${CSS.escape(field.id)}"]`
        );
        if (wrapper) found.push({ field, wrapper, groupId: String(group.id) });
      }
    }
    return found;
  }

  private read(field: FieldConfig, wrapper: HTMLElement): FieldValue {
    const reader = this.handlers[field.type]?.read;
    return reader ? reader(wrapper) : readControls(wrapper);
  }

  /** Shows/hides fields; hidden fields' inputs are disabled so they are not posted. */
  private applyVisibility(): FormValues {
    const values: FormValues = {};
    const all = this.fields();

    for (const group of this.config.groups) {
      const groupId = String(group.id);
      const groupValues: Record<string, FieldValue> = {};
      const wrappers: Record<string, HTMLElement> = {};

      for (const { field, wrapper, groupId: fieldGroupId } of all) {
        if (fieldGroupId !== groupId) continue;
        wrappers[field.id] = wrapper;
        groupValues[field.id] = this.read(field, wrapper);
      }

      const visible = visibility(group.fields, groupValues);
      for (const field of group.fields) {
        const wrapper = wrappers[field.id];
        if (!wrapper) continue;
        const shown = visible[field.id] === true;
        wrapper.hidden = !shown;
        wrapper.querySelectorAll<Control>('input, select, textarea').forEach((control) => {
          control.disabled = !shown;
        });
        if (!shown) {
          this.setError(wrapper, '');
          this.touched.delete(wrapper);
          groupValues[field.id] = null;
        }
      }

      values[groupId] = groupValues;
    }

    return values;
  }

  private basis(): PriceBasis | null {
    if (this.config.base) return this.config.base;
    const input = this.form?.querySelector<HTMLInputElement>(
      'input[name="variation_id"], input.variation_id'
    );
    const id = input?.value ?? '';
    return id !== '' && id !== '0' ? (this.config.variations[id] ?? null) : null;
  }

  /** Rewrites flat price labels when the chosen variation has another tax ratio. */
  private renderLabels(): void {
    const ratio = this.basis()?.ratio ?? this.config.ratio;
    if (Math.abs(ratio - this.labelRatio) < 1e-9) return;
    this.labelRatio = ratio;
    relabelPrices(this.root, ratio, this.config.decimals, this.config.currency, this.config.i18n.onceSuffix);
  }

  private quantity(): number {
    const input = this.form?.querySelector<HTMLInputElement>('input[name="quantity"]');
    const quantity = input ? parseFloat(input.value) : 1;
    return Number.isFinite(quantity) && quantity > 0 ? quantity : 1;
  }

  private renderTotals(values: FormValues): void {
    if (!this.totals) return;
    const basis = this.basis();
    const { decimals, currency, i18n } = this.config;
    const options = basis
      ? optionsTotals(this.config.groups, values, basis.price, decimals)
      : { item: 0, once: 0 };

    if (!basis || (options.item === 0 && options.once === 0)) {
      this.totals.hidden = true;
      this.totals.textContent = '';
      return;
    }

    const display = displayTotals(basis.price, options, basis.ratio, this.quantity(), decimals);
    const segment = (className: string, text: string): HTMLElement => {
      const element = document.createElement('span');
      element.className = className;
      element.textContent = text;
      return element;
    };

    const segments: HTMLElement[] = [];
    if (options.item !== 0) {
      segments.push(
        segment('wpm-pcf-totals__options', i18n.options.replace('%s', formatSigned(display.options, decimals, currency)))
      );
    }
    // One-time fees are charged once per cart line, whatever the quantity.
    if (options.once !== 0) {
      segments.push(
        segment('wpm-pcf-totals__once', i18n.once.replace('%s', formatSigned(display.once, decimals, currency)))
      );
    }
    segments.push(
      segment('wpm-pcf-totals__total', i18n.total.replace('%s', formatPrice(display.total, decimals, currency)))
    );

    this.totals.replaceChildren(
      ...segments.flatMap((element, index) => (index ? [document.createTextNode(' · '), element] : [element]))
    );
    this.totals.hidden = false;
  }

  private fieldOf(wrapper: HTMLElement): FieldConfig | null {
    const groupId = wrapper.closest<HTMLElement>('.wpm-pcf-group')?.dataset.group;
    const group = this.config.groups.find((candidate) => String(candidate.id) === groupId);
    return group?.fields.find((field) => field.id === wrapper.dataset.field) ?? null;
  }

  /** Shows or clears the required hint; returns whether the field is fine. */
  private check(wrapper: HTMLElement): boolean {
    const field = this.fieldOf(wrapper);
    if (!field || wrapper.hidden || !field.required) {
      this.setError(wrapper, '');
      return true;
    }
    const missing = isEmpty(this.read(field, wrapper));
    this.setError(wrapper, missing ? this.config.i18n.required : '');
    return !missing;
  }

  private setError(wrapper: HTMLElement, message: string): void {
    const slot = wrapper.querySelector<HTMLElement>('.wpm-pcf-field__error');
    if (slot) {
      slot.textContent = message;
      slot.hidden = message === '';
    }
    wrapper.classList.toggle('wpm-pcf-field--invalid', message !== '');
    wrapper.querySelectorAll<Control>('input, select, textarea').forEach((control) => {
      if (message === '') control.removeAttribute('aria-invalid');
      else control.setAttribute('aria-invalid', 'true');
    });
  }

  private wrapperOf(target: EventTarget | null): HTMLElement | null {
    return target instanceof Element ? target.closest<HTMLElement>('.wpm-pcf [data-field]') : null;
  }

  private onEdit(event: Event): void {
    const wrapper = this.wrapperOf(event.target);
    if (wrapper && this.root.contains(wrapper) && event.type === 'change')
      this.touched.add(wrapper);
    this.schedule();
  }

  private onBlur(event: FocusEvent): void {
    const wrapper = this.wrapperOf(event.target);
    // Still inside the same field (moving between radios): wait until it is left.
    if (!wrapper || (event.relatedTarget instanceof Node && wrapper.contains(event.relatedTarget)))
      return;
    this.touched.add(wrapper);
    this.check(wrapper);
  }

  private onSubmit(event: Event): void {
    this.update();
    let first: HTMLElement | null = null;
    for (const { wrapper } of this.fields()) {
      if (wrapper.hidden) continue;
      this.touched.add(wrapper);
      if (!this.check(wrapper) && !first) first = wrapper;
    }
    if (first) {
      event.preventDefault();
      event.stopImmediatePropagation();
      first.querySelector<Control>('input:not([type="hidden"]), select, textarea')?.focus();
    }
  }
}
