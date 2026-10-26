import { __ } from '@wordpress/i18n';
import { Copy, GitBranch, Trash2 } from 'lucide-react';
import { SortableItem } from '@/components/shared/SortableItem';
import { SortableList } from '@/components/shared/SortableList';
import { useEditorStore } from '@/store/editor';
import type { Field } from '@/types/schema';
import { dependentsOf, fieldTypeLabel, priceSummary } from '@/utils/schema';
import { AddFieldMenu } from './AddFieldMenu';

interface FieldListProps {
  fields: Field[];
}

export function FieldList({ fields }: FieldListProps) {
  const { selectedFieldId, selectField, moveField, duplicateField, removeField } = useEditorStore();

  const confirmRemove = (field: Field) => {
    const dependents = dependentsOf(fields, field.id);
    if (dependents.length === 0) {
      removeField(field.id);
      return;
    }
    const names = dependents.map((d) => `“${d.label}”`).join(', ');
    const message =
      /* translators: %s: list of field names */
      __('%s will lose their conditions on this field. Delete it anyway?', 'wpmelon-product-customization-fields').replace('%s', names);
    if (window.confirm(message)) removeField(field.id);
  };

  return (
    <div>
      {fields.length === 0 ? (
        <p className="wpm-pcf-mb-3 wpm-pcf-rounded-lg wpm-pcf-border wpm-pcf-border-dashed wpm-pcf-border-border-strong wpm-pcf-p-4 wpm-pcf-text-center wpm-pcf-text-[13px] wpm-pcf-text-text-secondary">
          {__('No fields yet. Add the first one.', 'wpmelon-product-customization-fields')}
        </p>
      ) : (
        <div className="wpm-pcf-mb-3 wpm-pcf-flex wpm-pcf-flex-col wpm-pcf-gap-1.5" data-testid="wpm-pcf-field-list">
          <SortableList ids={fields.map((f) => f.id)} onMove={moveField}>
            {fields.map((field) => {
              const selected = field.id === selectedFieldId;
              const price = field.options.length
                ? field.options.some((o) => o.price.type !== 'none' && Number(o.price.amount) !== 0)
                  ? __('Priced options', 'wpmelon-product-customization-fields')
                  : ''
                : priceSummary(field.price);
              return (
                <SortableItem key={field.id} id={field.id}>
                  {(handle) => (
                    <div
                      className={`wpm-pcf-group wpm-pcf-flex wpm-pcf-items-center wpm-pcf-gap-1 wpm-pcf-rounded-md wpm-pcf-border wpm-pcf-px-1.5 wpm-pcf-py-1.5 ${
                        selected
                          ? 'wpm-pcf-border-brand-500 wpm-pcf-bg-brand-50'
                          : 'wpm-pcf-border-border wpm-pcf-bg-surface hover:wpm-pcf-border-border-strong'
                      }`}
                      data-testid="wpm-pcf-field-row"
                      data-field-id={field.id}
                    >
                      {handle}
                      <button
                        type="button"
                        onClick={() => selectField(field.id)}
                        aria-current={selected ? 'true' : undefined}
                        className="wpm-pcf-min-w-0 wpm-pcf-flex-1 wpm-pcf-cursor-pointer wpm-pcf-border-0 wpm-pcf-bg-transparent wpm-pcf-p-0 wpm-pcf-text-left"
                      >
                        <span className="wpm-pcf-block wpm-pcf-truncate wpm-pcf-text-[13px] wpm-pcf-font-semibold wpm-pcf-text-text">
                          {field.label || fieldTypeLabel(field.type)}
                          {field.required && <span className="wpm-pcf-ml-0.5 wpm-pcf-text-error">*</span>}
                        </span>
                        <span className="wpm-pcf-flex wpm-pcf-items-center wpm-pcf-gap-1.5 wpm-pcf-text-[11px] wpm-pcf-text-text-tertiary">
                          {fieldTypeLabel(field.type)}
                          {price && <span>· {price}</span>}
                          {field.conditions && (
                            <span title={__('Has conditions', 'wpmelon-product-customization-fields')} className="wpm-pcf-inline-flex wpm-pcf-items-center">
                              <GitBranch className="wpm-pcf-h-3 wpm-pcf-w-3" aria-hidden="true" />
                              <span className="wpm-pcf-sr-only">{__('Has conditions', 'wpmelon-product-customization-fields')}</span>
                            </span>
                          )}
                        </span>
                      </button>
                      <button
                        type="button"
                        onClick={() => duplicateField(field.id)}
                        aria-label={__('Duplicate field', 'wpmelon-product-customization-fields')}
                        className="wpm-pcf-flex wpm-pcf-h-7 wpm-pcf-w-7 wpm-pcf-cursor-pointer wpm-pcf-items-center wpm-pcf-justify-center wpm-pcf-rounded wpm-pcf-border-0 wpm-pcf-bg-transparent wpm-pcf-text-text-tertiary hover:wpm-pcf-bg-surface-muted hover:wpm-pcf-text-text"
                      >
                        <Copy className="wpm-pcf-h-3.5 wpm-pcf-w-3.5" />
                      </button>
                      <button
                        type="button"
                        onClick={() => confirmRemove(field)}
                        aria-label={__('Delete field', 'wpmelon-product-customization-fields')}
                        className="wpm-pcf-flex wpm-pcf-h-7 wpm-pcf-w-7 wpm-pcf-cursor-pointer wpm-pcf-items-center wpm-pcf-justify-center wpm-pcf-rounded wpm-pcf-border-0 wpm-pcf-bg-transparent wpm-pcf-text-text-tertiary hover:wpm-pcf-bg-error-light hover:wpm-pcf-text-error-dark"
                      >
                        <Trash2 className="wpm-pcf-h-3.5 wpm-pcf-w-3.5" />
                      </button>
                    </div>
                  )}
                </SortableItem>
              );
            })}
          </SortableList>
        </div>
      )}
      <AddFieldMenu />
    </div>
  );
}
