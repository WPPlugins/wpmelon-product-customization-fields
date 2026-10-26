import { __ } from '@wordpress/i18n';
import { Switch } from '@/components/ui/switch';
import { FormRow, Section } from '@/components/shared/FormRow';
import { UpsellButton } from '@/components/shared/UpsellButton';
import { useEditorStore } from '@/store/editor';
import type { Field } from '@/types/schema';
import { fieldTypeLabel, hasPlaceholder, isChoiceType, isContentType } from '@/utils/schema';
import { ConditionEditor } from './ConditionEditor';
import { DefaultValueEditor } from './DefaultValueEditor';
import { OptionsEditor } from './OptionsEditor';
import { PriceEditor } from './PriceEditor';
import { TypeSettings } from './TypeSettings';

interface FieldSettingsProps {
  field: Field;
  earlierFields: Field[];
}

export function FieldSettings({ field, earlierFields }: FieldSettingsProps) {
  const known = window.wpmPcf?.fieldTypes.some((t) => t.type === field.type) ?? true;

  return (
    <div className="wpm-pcf-rounded-lg wpm-pcf-border wpm-pcf-border-border wpm-pcf-bg-surface wpm-pcf-p-5" data-testid="wpm-pcf-field-settings">
      <div className="wpm-pcf-mb-4 wpm-pcf-flex wpm-pcf-items-center wpm-pcf-gap-2">
        <span className="wpm-pcf-rounded wpm-pcf-bg-brand-50 wpm-pcf-px-2 wpm-pcf-py-0.5 wpm-pcf-text-[11px] wpm-pcf-font-semibold wpm-pcf-uppercase wpm-pcf-tracking-wide wpm-pcf-text-brand-700">
          {fieldTypeLabel(field.type)}
        </span>
      </div>

      {!known && (
        <p className="wpm-pcf-mb-4 wpm-pcf-rounded wpm-pcf-bg-warning-light wpm-pcf-p-3 wpm-pcf-text-[12px] wpm-pcf-text-warning-dark">
          {__(
            'This field type comes from Pro. Shoppers do not see it while Pro is inactive; its settings are kept.',
            'wpmelon-product-customization-fields'
          )}
        </p>
      )}

      {isContentType(field.type) ? (
        <ContentSettings field={field} />
      ) : (
        <InputSettings field={field} />
      )}

      <Section title={__('Conditional logic', 'wpmelon-product-customization-fields')}>
        <ConditionEditor field={field} earlierFields={earlierFields} />
      </Section>
    </div>
  );
}

/** Heading and paragraph: their text, and the heading level. */
function ContentSettings({ field }: { field: Field }) {
  const updateField = useEditorStore((s) => s.updateField);
  const heading = field.type === 'heading';

  return (
    <Section title={__('Content', 'wpmelon-product-customization-fields')}>
      <FormRow
        label={heading ? __('Heading', 'wpmelon-product-customization-fields') : __('Name', 'wpmelon-product-customization-fields')}
        htmlFor={`label-${field.id}`}
        hint={heading ? undefined : __('Only shown here, in the field list.', 'wpmelon-product-customization-fields')}
      >
        <input
          id={`label-${field.id}`}
          type="text"
          value={field.label}
          onChange={(e) => updateField(field.id, { label: e.target.value })}
          className="wpm-pcf-w-full"
          data-testid="wpm-pcf-field-label"
        />
      </FormRow>
      <FormRow
        label={heading ? __('Text under the heading', 'wpmelon-product-customization-fields') : __('Text', 'wpmelon-product-customization-fields')}
        htmlFor={`desc-${field.id}`}
        hint={heading ? __('Optional.', 'wpmelon-product-customization-fields') : __('Plain text; line breaks are kept.', 'wpmelon-product-customization-fields')}
        error={!heading && field.description.trim() === '' ? __('Add the text shoppers will read.', 'wpmelon-product-customization-fields') : undefined}
      >
        <textarea
          id={`desc-${field.id}`}
          rows={heading ? 2 : 4}
          value={field.description}
          onChange={(e) => updateField(field.id, { description: e.target.value })}
          className="wpm-pcf-w-full"
          data-testid="wpm-pcf-field-text"
        />
      </FormRow>
      <TypeSettings field={field} />
    </Section>
  );
}

/** Settings of a field that takes a value. */
function InputSettings({ field }: { field: Field }) {
  const updateField = useEditorStore((s) => s.updateField);
  const choice = isChoiceType(field.type);

  return (
    <>
      <Section title={__('Field', 'wpmelon-product-customization-fields')}>
        <FormRow label={__('Label', 'wpmelon-product-customization-fields')} htmlFor={`label-${field.id}`} error={field.label.trim() === '' ? __('Add a label: shoppers see it on the product, cart and order.', 'wpmelon-product-customization-fields') : undefined}>
          <input
            id={`label-${field.id}`}
            type="text"
            value={field.label}
            onChange={(e) => updateField(field.id, { label: e.target.value })}
            className="wpm-pcf-w-full"
            data-testid="wpm-pcf-field-label"
          />
        </FormRow>
        <FormRow label={__('Description', 'wpmelon-product-customization-fields')} htmlFor={`desc-${field.id}`} hint={__('Optional help text under the field.', 'wpmelon-product-customization-fields')}>
          <textarea
            id={`desc-${field.id}`}
            rows={2}
            value={field.description}
            onChange={(e) => updateField(field.id, { description: e.target.value })}
            className="wpm-pcf-w-full"
          />
        </FormRow>
        {hasPlaceholder(field.type) && (
          <FormRow label={__('Placeholder', 'wpmelon-product-customization-fields')} htmlFor={`ph-${field.id}`}>
            <input
              id={`ph-${field.id}`}
              type="text"
              value={field.placeholder}
              onChange={(e) => updateField(field.id, { placeholder: e.target.value })}
              className="wpm-pcf-w-full"
            />
          </FormRow>
        )}
        <label className="wpm-pcf-mb-4 wpm-pcf-flex wpm-pcf-cursor-pointer wpm-pcf-items-center wpm-pcf-gap-2 wpm-pcf-text-[13px]">
          <Switch
            checked={field.required}
            onCheckedChange={(required) => updateField(field.id, { required })}
            data-testid="wpm-pcf-field-required"
          />
          {__('Required', 'wpmelon-product-customization-fields')}
        </label>
        <TypeSettings field={field} />
        <DefaultValueEditor field={field} />
      </Section>

      {choice ? (
        <Section
          title={__('Options', 'wpmelon-product-customization-fields')}
          description={__(
            'Each option can add to the price, for each item or once per cart line. Mark the options selected by default.',
            'wpmelon-product-customization-fields'
          )}
        >
          {field.options.length === 0 && (
            <p className="wpm-pcf-mb-2 wpm-pcf-text-[12px] wpm-pcf-text-error-dark" role="alert">
              {__('Add at least one option.', 'wpmelon-product-customization-fields')}
            </p>
          )}
          <OptionsEditor field={field} />
        </Section>
      ) : (
        <Section
          title={__('Price', 'wpmelon-product-customization-fields')}
          description={__(
            'Charged when the shopper fills in this field: for each item, or once per cart line (a one-time fee, whatever the quantity).',
            'wpmelon-product-customization-fields'
          )}
        >
          <div className="wpm-pcf-flex wpm-pcf-flex-wrap wpm-pcf-items-center wpm-pcf-gap-2">
            <PriceEditor idPrefix={`price-${field.id}`} value={field.price} onChange={(price) => updateField(field.id, { price })} />
            <UpsellButton feature="formulas" title={__('Price by characters, quantity or entered numbers', 'wpmelon-product-customization-fields')}>
              {__('Formula pricing', 'wpmelon-product-customization-fields')}
            </UpsellButton>
          </div>
        </Section>
      )}
    </>
  );
}
