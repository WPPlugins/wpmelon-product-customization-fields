import type { ComponentType } from 'react';
import type { Field, Group } from './schema';

/** Props Free passes to the condition builder slot. */
export interface ConditionBuilderProps {
  field: Field;
  earlierFields: Field[];
  onChange: (conditions: Field['conditions']) => void;
}

/** A price type Pro adds to the price editor. */
export interface PriceTypeRegistration {
  type: string;
  label: string;
}

/** A field type Pro adds to the "Add field" menu. */
export interface FieldTypeRegistration {
  type: string;
  label: string;
  isChoice: boolean;
  create: () => Partial<Field>;
}

/**
 * Extension points Pro fills from pro/assets/src/pro-init.ts. Names are
 * tier-neutral. Slots default to null or an empty container; Free shows an
 * upsell or its default behaviour when they are empty.
 */
export interface ProRegistry {
  fieldTypes: FieldTypeRegistration[];
  priceTypes: PriceTypeRegistration[];
  conditionBuilder: ComponentType<ConditionBuilderProps> | null;
  overviewScreen: ComponentType<{ groups: Group[] }> | null;
  /** Called by Pro as its last statement; Free re-renders slot consumers. Never null. */
  markReady: () => void;
}
