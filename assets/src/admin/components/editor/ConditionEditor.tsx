import { __ } from '@wordpress/i18n';
import { Plus, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { UpsellButton } from '@/components/shared/UpsellButton';
import { useEditorStore } from '@/store/editor';
import { useProReady } from '@/hooks/useProReady';
import type { ConditionRule, Conditions, Field } from '@/types/schema';
import { proRegistry } from '@/utils/pro-registry';
import {
  MAX_CONDITION_RULES,
  addConditionRule,
  comparisonStep,
  conditionValueInputType,
  fieldTypeLabel,
  hasProOnlyRules,
  isChoiceType,
  isNumberOperator,
  newConditionRule,
  operatorLabel,
  operatorNeedsValue,
  operatorsFor,
  removeConditionRule,
  updateConditionRule,
} from '@/utils/schema';

interface ConditionEditorProps {
  field: Field;
  /** Fields before this one: the only ones a rule may reference. */
  earlierFields: Field[];
}

/**
 * Free conditional logic: "Show/Hide this field when <all/any> of these rules
 * match", each rule "<earlier field> <is / is not / is empty / is not empty>
 * <value>"; number fields also offer "is greater than / is less than / is at
 * least / is at most <number>". Pro replaces the editor through the
 * `conditionBuilder` slot; Free shows an upsell for the extra operators.
 */
export function ConditionEditor({ field, earlierFields }: ConditionEditorProps) {
  useProReady();
  const updateField = useEditorStore((s) => s.updateField);
  const setConditions = (conditions: Conditions | null) => updateField(field.id, { conditions });
  const Builder = proRegistry.conditionBuilder;

  if (Builder) {
    return <Builder field={field} earlierFields={earlierFields} onChange={setConditions} />;
  }

  const conditions = field.conditions;

  if (hasProOnlyRules(conditions)) {
    return (
      <div className="wpm-pcf-rounded wpm-pcf-border wpm-pcf-border-warning wpm-pcf-bg-warning-light wpm-pcf-p-3 wpm-pcf-text-[12px]">
        <p className="wpm-pcf-mb-2">
          {__(
            'This field uses advanced conditions created with Pro. Activate Pro to edit them.',
            'wpmelon-product-customization-fields'
          )}
        </p>
        <button
          type="button"
          onClick={() => setConditions(null)}
          className="wpm-pcf-cursor-pointer wpm-pcf-border-0 wpm-pcf-bg-transparent wpm-pcf-p-0 wpm-pcf-text-[12px] wpm-pcf-text-brand-700 wpm-pcf-underline"
        >
          {__('Remove the conditions', 'wpmelon-product-customization-fields')}
        </button>
      </div>
    );
  }

  if (earlierFields.length === 0) {
    return (
      <p className="wpm-pcf-text-[12px] wpm-pcf-text-text-tertiary">
        {__(
          'Conditions can depend on fields above this one. Add or move a field above it to use them.',
          'wpmelon-product-customization-fields'
        )}
      </p>
    );
  }

  const enable = (on: boolean) => {
    setConditions(on ? { action: 'show', match: 'all', rules: [newConditionRule(earlierFields)] } : null);
  };

  return (
    <div data-testid="wpm-pcf-condition-editor">
      <label className="wpm-pcf-mb-3 wpm-pcf-flex wpm-pcf-cursor-pointer wpm-pcf-items-center wpm-pcf-gap-2 wpm-pcf-text-[13px]">
        <Switch checked={conditions !== null} onCheckedChange={enable} aria-label={__('Use conditional logic', 'wpmelon-product-customization-fields')} />
        {__('Show or hide this field depending on other fields', 'wpmelon-product-customization-fields')}
      </label>

      {conditions && (
        <div className="wpm-pcf-flex wpm-pcf-flex-col wpm-pcf-gap-2 wpm-pcf-rounded wpm-pcf-bg-surface-subtle wpm-pcf-p-3 wpm-pcf-text-[13px]">
          <div className="wpm-pcf-flex wpm-pcf-flex-wrap wpm-pcf-items-center wpm-pcf-gap-2">
            <select
              aria-label={__('Show or hide', 'wpmelon-product-customization-fields')}
              value={conditions.action}
              onChange={(e) => setConditions({ ...conditions, action: e.target.value === 'hide' ? 'hide' : 'show' })}
              className="wpm-pcf-min-w-[96px]"
            >
              <option value="show">{__('Show', 'wpmelon-product-customization-fields')}</option>
              <option value="hide">{__('Hide', 'wpmelon-product-customization-fields')}</option>
            </select>
            <span>{__('this field when', 'wpmelon-product-customization-fields')}</span>
            {conditions.rules.length > 1 && (
              <>
                <select
                  aria-label={__('Rules to match', 'wpmelon-product-customization-fields')}
                  value={conditions.match}
                  onChange={(e) => setConditions({ ...conditions, match: e.target.value === 'any' ? 'any' : 'all' })}
                  className="wpm-pcf-min-w-[80px]"
                  data-testid="wpm-pcf-condition-match"
                >
                  <option value="all">{__('all', 'wpmelon-product-customization-fields')}</option>
                  <option value="any">{__('any', 'wpmelon-product-customization-fields')}</option>
                </select>
                <span>{__('of these rules match:', 'wpmelon-product-customization-fields')}</span>
              </>
            )}
          </div>

          {conditions.rules.map((rule, index) => (
            <RuleRow
              key={index}
              rule={rule}
              earlierFields={earlierFields}
              removable={conditions.rules.length > 1}
              onChange={(patch) => setConditions(updateConditionRule(conditions, index, patch, earlierFields))}
              onRemove={() => setConditions(removeConditionRule(conditions, index))}
            />
          ))}

          {conditions.rules.length < MAX_CONDITION_RULES && (
            <div>
              <Button
                variant="outline"
                size="sm"
                onClick={() => setConditions(addConditionRule(conditions, earlierFields))}
                data-testid="wpm-pcf-add-rule"
              >
                <Plus />
                {__('Add rule', 'wpmelon-product-customization-fields')}
              </Button>
            </div>
          )}
        </div>
      )}

      <div className="wpm-pcf-mt-2">
        <UpsellButton
          feature="advanced-conditions"
          title={__('Match text that contains a word, and react to variations', 'wpmelon-product-customization-fields')}
        >
          {__('More condition types', 'wpmelon-product-customization-fields')}
        </UpsellButton>
      </div>
    </div>
  );
}

interface RuleRowProps {
  rule: ConditionRule;
  earlierFields: Field[];
  removable: boolean;
  onChange: (patch: Partial<ConditionRule>) => void;
  onRemove: () => void;
}

function RuleRow({ rule, earlierFields, removable, onChange, onRemove }: RuleRowProps) {
  const target = earlierFields.find((f) => f.id === rule.field) ?? earlierFields[0];

  return (
    <div className="wpm-pcf-flex wpm-pcf-flex-wrap wpm-pcf-items-center wpm-pcf-gap-2" data-testid="wpm-pcf-condition-rule">
      <select
        aria-label={__('Field', 'wpmelon-product-customization-fields')}
        value={target.id}
        onChange={(e) => onChange({ field: e.target.value })}
        className="wpm-pcf-min-w-[160px] wpm-pcf-max-w-[240px]"
      >
        {earlierFields.map((f) => (
          <option key={f.id} value={f.id}>
            {f.label || fieldTypeLabel(f.type)}
          </option>
        ))}
      </select>
      <select
        aria-label={__('Comparison', 'wpmelon-product-customization-fields')}
        value={rule.operator}
        onChange={(e) => onChange({ operator: e.target.value })}
        className="wpm-pcf-min-w-[140px]"
      >
        {operatorsFor(target).map((op) => (
          <option key={op} value={op}>
            {operatorLabel(op)}
          </option>
        ))}
      </select>
      {operatorNeedsValue(rule.operator) &&
        (isNumberOperator(rule.operator) ? (
          <input
            type="number"
            inputMode="decimal"
            step={comparisonStep(target)}
            aria-label={__('Value', 'wpmelon-product-customization-fields')}
            value={rule.value}
            onChange={(e) => onChange({ value: e.target.value })}
            className="wpm-pcf-w-[120px]"
            data-testid="wpm-pcf-condition-number"
          />
        ) : isChoiceType(target.type) ? (
          <select
            aria-label={__('Value', 'wpmelon-product-customization-fields')}
            value={rule.value}
            onChange={(e) => onChange({ value: e.target.value })}
            className="wpm-pcf-min-w-[160px] wpm-pcf-max-w-[240px]"
          >
            <option value="">{__('Choose an option', 'wpmelon-product-customization-fields')}</option>
            {target.options.map((o) => (
              <option key={o.id} value={o.id}>
                {o.label}
              </option>
            ))}
          </select>
        ) : (
          <input
            type={conditionValueInputType(target.type)}
            aria-label={__('Value', 'wpmelon-product-customization-fields')}
            value={rule.value}
            onChange={(e) => onChange({ value: e.target.value })}
            className="wpm-pcf-w-[160px]"
          />
        ))}
      {removable && (
        <Button variant="ghost" size="icon" onClick={onRemove} aria-label={__('Remove rule', 'wpmelon-product-customization-fields')}>
          <X />
        </Button>
      )}
    </div>
  );
}
