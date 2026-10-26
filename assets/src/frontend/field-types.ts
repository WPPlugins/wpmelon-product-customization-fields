/**
 * Field type handlers of the storefront runtime. Built-in types (the fourteen
 * the server renders, plus the heading and paragraph elements) cannot be
 * replaced, and the first registration of a new type wins, as for price types
 * and condition operators.
 */
import type { FieldTypeHandler } from './form';
import { fileHandler } from './upload';

const BUILT_IN = new Set([
  'text',
  'textarea',
  'email',
  'url',
  'phone',
  'number',
  'select',
  'radio',
  'checkbox',
  'color_swatch',
  'label_swatch',
  'date',
  'time',
  'file',
  'heading',
  'paragraph',
]);

/** Handlers by field type; types without one use the default reader. */
export const fieldTypeHandlers: Record<string, FieldTypeHandler> = { file: fileHandler };

/** Adds a handler for a new field type. Returns false when the type is taken. */
export function registerFieldType(type: string, handler: FieldTypeHandler): boolean {
  if (BUILT_IN.has(type) || type in fieldTypeHandlers) return false;
  fieldTypeHandlers[type] = handler;
  return true;
}
