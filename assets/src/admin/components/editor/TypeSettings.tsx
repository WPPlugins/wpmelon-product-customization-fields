import { __ } from '@wordpress/i18n';
import { useEditorStore } from '@/store/editor';
import type { Field } from '@/types/schema';
import { FormRow } from '@/components/shared/FormRow';

interface TypeSettingsProps {
  field: Field;
}

const FILE_TYPES = ['jpg', 'png', 'pdf', 'gif', 'webp'];

/** Type-specific settings: length, number range, date range, time window and step, upload rules, heading size. */
export function TypeSettings({ field }: TypeSettingsProps) {
  const updateField = useEditorStore((s) => s.updateField);
  const settings = field.settings ?? {};
  const set = (key: string, value: unknown) =>
    updateField(field.id, { settings: { ...settings, [key]: value === '' ? null : value } });
  const str = (key: string) => (settings[key] === null || settings[key] === undefined ? '' : String(settings[key]));

  switch (field.type) {
    case 'heading':
      return (
        <FormRow label={__('Size', 'wpmelon-product-customization-fields')} htmlFor={`level-${field.id}`}>
          <select id={`level-${field.id}`} value={str('level') || 'h3'} onChange={(e) => set('level', e.target.value)} className="wpm-pcf-min-w-[140px]">
            <option value="h3">{__('Large (h3)', 'wpmelon-product-customization-fields')}</option>
            <option value="h4">{__('Small (h4)', 'wpmelon-product-customization-fields')}</option>
          </select>
        </FormRow>
      );
    case 'text':
    case 'textarea':
      return (
        <FormRow label={__('Maximum length', 'wpmelon-product-customization-fields')} htmlFor={`max-${field.id}`} hint={__('Leave empty for no limit.', 'wpmelon-product-customization-fields')}>
          <input id={`max-${field.id}`} type="number" min={1} value={str('max_length')} onChange={(e) => set('max_length', e.target.value)} className="wpm-pcf-w-[140px]" />
        </FormRow>
      );
    case 'number':
      return (
        <div className="wpm-pcf-grid wpm-pcf-grid-cols-3 wpm-pcf-gap-3">
          {(['min', 'max', 'step'] as const).map((key) => (
            <FormRow
              key={key}
              htmlFor={`${key}-${field.id}`}
              label={
                key === 'min'
                  ? __('Minimum', 'wpmelon-product-customization-fields')
                  : key === 'max'
                    ? __('Maximum', 'wpmelon-product-customization-fields')
                    : __('Step', 'wpmelon-product-customization-fields')
              }
            >
              <input id={`${key}-${field.id}`} type="number" step="any" value={str(key)} onChange={(e) => set(key, e.target.value)} className="wpm-pcf-w-full" />
            </FormRow>
          ))}
        </div>
      );
    case 'date':
      return (
        <div className="wpm-pcf-grid wpm-pcf-grid-cols-2 wpm-pcf-gap-3">
          <FormRow label={__('Earliest date', 'wpmelon-product-customization-fields')} htmlFor={`min-${field.id}`}>
            <input id={`min-${field.id}`} type="date" value={str('min')} onChange={(e) => set('min', e.target.value)} className="wpm-pcf-w-full" />
          </FormRow>
          <FormRow label={__('Latest date', 'wpmelon-product-customization-fields')} htmlFor={`max-${field.id}`}>
            <input id={`max-${field.id}`} type="date" value={str('max')} onChange={(e) => set('max', e.target.value)} className="wpm-pcf-w-full" />
          </FormRow>
        </div>
      );
    case 'time':
      return (
        <>
          <div className="wpm-pcf-grid wpm-pcf-grid-cols-3 wpm-pcf-gap-3">
            <FormRow label={__('Earliest time', 'wpmelon-product-customization-fields')} htmlFor={`min-${field.id}`}>
              <input id={`min-${field.id}`} type="time" value={str('min')} onChange={(e) => set('min', e.target.value)} className="wpm-pcf-w-full" />
            </FormRow>
            <FormRow label={__('Latest time', 'wpmelon-product-customization-fields')} htmlFor={`max-${field.id}`}>
              <input id={`max-${field.id}`} type="time" value={str('max')} onChange={(e) => set('max', e.target.value)} className="wpm-pcf-w-full" />
            </FormRow>
            <FormRow label={__('Step (minutes)', 'wpmelon-product-customization-fields')} htmlFor={`step-${field.id}`}>
              <input
                id={`step-${field.id}`}
                type="number"
                min={1}
                max={1440}
                step={1}
                value={str('step')}
                onChange={(e) => set('step', e.target.value === '' ? '' : Number(e.target.value))}
                className="wpm-pcf-w-full"
              />
            </FormRow>
          </div>
          {/* A div: `.wpm-pcf-wrap p` resets paragraph margins. */}
          <div className="-wpm-pcf-mt-2 wpm-pcf-mb-4 wpm-pcf-text-[12px] wpm-pcf-text-text-tertiary">
            {__(
              'Leave any of them empty for no limit. When the earliest time is later than the latest, the window runs past midnight (for example 22:00 to 02:00).',
              'wpmelon-product-customization-fields'
            )}
          </div>
        </>
      );
    case 'file': {
      const allowed = Array.isArray(settings.allowed_types) ? (settings.allowed_types as string[]) : ['jpg', 'png', 'pdf'];
      return (
        <>
          <FormRow label={__('Allowed file types', 'wpmelon-product-customization-fields')}>
            <div className="wpm-pcf-flex wpm-pcf-flex-wrap wpm-pcf-gap-3">
              {FILE_TYPES.map((type) => (
                <label key={type} className="wpm-pcf-flex wpm-pcf-items-center wpm-pcf-gap-1.5 wpm-pcf-text-[13px]">
                  <input
                    type="checkbox"
                    className="wpm-pcf-m-0"
                    checked={allowed.includes(type)}
                    onChange={(e) =>
                      set('allowed_types', e.target.checked ? [...allowed, type] : allowed.filter((t) => t !== type))
                    }
                  />
                  {type.toUpperCase()}
                </label>
              ))}
            </div>
          </FormRow>
          <FormRow label={__('Maximum size (MB)', 'wpmelon-product-customization-fields')} htmlFor={`size-${field.id}`}>
            <input id={`size-${field.id}`} type="number" min={1} step="any" value={str('max_size_mb')} onChange={(e) => set('max_size_mb', e.target.value)} className="wpm-pcf-w-[140px]" />
          </FormRow>
        </>
      );
    }
    default:
      return null;
  }
}
