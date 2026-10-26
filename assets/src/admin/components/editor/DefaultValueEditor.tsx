import { __ } from '@wordpress/i18n';
import { useEditorStore } from '@/store/editor';
import type { Field } from '@/types/schema';
import { isChoiceType, timeStepSeconds, valueInputType } from '@/utils/schema';

interface DefaultValueEditorProps {
  field: Field;
}

/**
 * Default for non-choice fields (choice defaults are set in the options list).
 * The server keeps a default only when it is a valid value for the field.
 */
export function DefaultValueEditor({ field }: DefaultValueEditorProps) {
  const updateField = useEditorStore((s) => s.updateField);
  if (isChoiceType(field.type) || field.type === 'file') return null;

  const value = typeof field.default === 'string' ? field.default : '';
  const set = (next: string) => updateField(field.id, { default: next === '' ? null : next });
  const id = `default-${field.id}`;
  const label = (
    <label htmlFor={id} className="wpm-pcf-mb-1.5 wpm-pcf-block wpm-pcf-text-[12px] wpm-pcf-font-semibold wpm-pcf-text-text-secondary">
      {__('Default value', 'wpmelon-product-customization-fields')}
    </label>
  );

  if (field.type === 'textarea') {
    return (
      <div className="wpm-pcf-mb-4">
        {label}
        <textarea id={id} rows={2} value={value} onChange={(e) => set(e.target.value)} className="wpm-pcf-w-full" />
      </div>
    );
  }

  const inputType = valueInputType(field.type);
  const step = inputType === 'number' ? 'any' : inputType === 'time' ? timeStepSeconds(field.settings ?? {}) : undefined;
  return (
    <div className="wpm-pcf-mb-4">
      {label}
      <input id={id} type={inputType} step={step} value={value} onChange={(e) => set(e.target.value)} className="wpm-pcf-w-full" />
    </div>
  );
}
