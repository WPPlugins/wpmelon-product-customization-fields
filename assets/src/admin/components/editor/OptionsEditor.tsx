import { __ } from '@wordpress/i18n';
import { Plus, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { SortableItem } from '@/components/shared/SortableItem';
import { SortableList } from '@/components/shared/SortableList';
import { UpsellButton } from '@/components/shared/UpsellButton';
import { useEditorStore } from '@/store/editor';
import type { Field } from '@/types/schema';
import { PriceEditor } from './PriceEditor';

interface OptionsEditorProps {
  field: Field;
}

/** Options of a choice field: label, color, price, default marker, order. */
export function OptionsEditor({ field }: OptionsEditorProps) {
  const { addOption, updateOption, removeOption, moveOption, updateField } = useEditorStore();
  const multiple = field.type === 'checkbox';
  const isDefault = (id: string) =>
    Array.isArray(field.default) ? field.default.includes(id) : field.default === id;

  const toggleDefault = (id: string) => {
    if (multiple) {
      const current = Array.isArray(field.default) ? field.default : [];
      const next = current.includes(id) ? current.filter((v) => v !== id) : [...current, id];
      updateField(field.id, { default: next.length ? field.options.map((o) => o.id).filter((o) => next.includes(o)) : null });
    } else {
      updateField(field.id, { default: field.default === id ? null : id });
    }
  };

  return (
    <div data-testid="wpm-pcf-options-editor">
      <div className="wpm-pcf-mb-1.5 wpm-pcf-grid wpm-pcf-grid-cols-[24px_24px_minmax(0,1fr)_auto_32px] wpm-pcf-gap-2 wpm-pcf-px-1 wpm-pcf-text-[11px] wpm-pcf-font-semibold wpm-pcf-uppercase wpm-pcf-tracking-wide wpm-pcf-text-text-tertiary">
        <span />
        <span title={__('Selected by default', 'wpmelon-product-customization-fields')}>{__('Def.', 'wpmelon-product-customization-fields')}</span>
        <span>{__('Label', 'wpmelon-product-customization-fields')}</span>
        <span>{__('Price', 'wpmelon-product-customization-fields')}</span>
        <span />
      </div>
      <SortableList ids={field.options.map((o) => o.id)} onMove={(from, to) => moveOption(field.id, from, to)}>
        {field.options.map((option, index) => (
          <SortableItem key={option.id} id={option.id} className="wpm-pcf-mb-1.5 wpm-pcf-rounded wpm-pcf-bg-surface">
            {(handle) => (
              <div className="wpm-pcf-grid wpm-pcf-grid-cols-[24px_24px_minmax(0,1fr)_auto_32px] wpm-pcf-items-center wpm-pcf-gap-2 wpm-pcf-px-1" data-testid="wpm-pcf-option-row">
                {handle}
                <input
                  type={multiple ? 'checkbox' : 'radio'}
                  name={`default-${field.id}`}
                  checked={isDefault(option.id)}
                  onChange={() => toggleDefault(option.id)}
                  onClick={(e) => {
                    // Clicking a checked radio clears the default.
                    if (!multiple && isDefault(option.id)) {
                      e.preventDefault();
                      toggleDefault(option.id);
                    }
                  }}
                  aria-label={__('Selected by default', 'wpmelon-product-customization-fields')}
                  className="wpm-pcf-m-0"
                />
                <div className="wpm-pcf-flex wpm-pcf-items-center wpm-pcf-gap-2">
                  {field.type === 'color_swatch' && (
                    <input
                      type="color"
                      value={option.color ?? '#cccccc'}
                      onChange={(e) => updateOption(field.id, option.id, { color: e.target.value })}
                      aria-label={__('Color', 'wpmelon-product-customization-fields')}
                    />
                  )}
                  <input
                    type="text"
                    value={option.label}
                    onChange={(e) => updateOption(field.id, option.id, { label: e.target.value })}
                    aria-label={
                      /* translators: %d: option number */
                      __('Option %d label', 'wpmelon-product-customization-fields').replace('%d', String(index + 1))
                    }
                    className="wpm-pcf-w-full"
                  />
                </div>
                <PriceEditor
                  compact
                  idPrefix={`opt-${option.id}`}
                  value={option.price}
                  onChange={(price) => updateOption(field.id, option.id, { price })}
                />
                <Button
                  variant="ghost"
                  size="icon"
                  onClick={() => removeOption(field.id, option.id)}
                  aria-label={__('Remove option', 'wpmelon-product-customization-fields')}
                  disabled={field.options.length <= 1}
                >
                  <X />
                </Button>
              </div>
            )}
          </SortableItem>
        ))}
      </SortableList>
      <div className="wpm-pcf-mt-2 wpm-pcf-flex wpm-pcf-flex-wrap wpm-pcf-items-center wpm-pcf-gap-2">
        <Button variant="outline" size="sm" onClick={() => addOption(field.id)} data-testid="wpm-pcf-add-option">
          <Plus />
          {__('Add option', 'wpmelon-product-customization-fields')}
        </Button>
        <UpsellButton feature="formulas" title={__('Price options with formulas', 'wpmelon-product-customization-fields')}>
          {__('Formula pricing', 'wpmelon-product-customization-fields')}
        </UpsellButton>
      </div>
    </div>
  );
}
