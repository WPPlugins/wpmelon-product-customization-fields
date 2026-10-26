import { create } from 'zustand';
import type { Assignment, Field, FieldOption, Group, GroupInput } from '@/types/schema';
import { cloneField, newField, newOption, pruneConditions } from '@/utils/schema';

/**
 * Draft of the group being edited. React Query owns the saved group; this
 * store owns the unsaved draft and the UI selection.
 */
interface EditorState {
  groupId: number | null;
  draft: GroupInput | null;
  /** JSON of the last saved draft, for the dirty check. */
  savedSnapshot: string;
  selectedFieldId: string | null;

  load: (group: Group) => void;
  reset: () => void;
  markSaved: (group: Group) => void;

  setTitle: (title: string) => void;
  setEnabled: (enabled: boolean) => void;
  setAssignment: (assignment: Assignment) => void;

  selectField: (id: string | null) => void;
  addField: (type: string, label: string) => void;
  duplicateField: (id: string) => void;
  removeField: (id: string) => void;
  moveField: (from: number, to: number) => void;
  updateField: (id: string, patch: Partial<Field>) => void;

  addOption: (fieldId: string) => void;
  updateOption: (fieldId: string, optionId: string, patch: Partial<FieldOption>) => void;
  removeOption: (fieldId: string, optionId: string) => void;
  moveOption: (fieldId: string, from: number, to: number) => void;
}

function toInput(group: Group): GroupInput {
  return {
    title: group.title,
    enabled: group.enabled,
    fields: group.fields,
    assignment: group.assignment,
  };
}

function move<T>(list: T[], from: number, to: number): T[] {
  const next = [...list];
  const [item] = next.splice(from, 1);
  next.splice(to, 0, item);
  return next;
}

export function isDirty(state: Pick<EditorState, 'draft' | 'savedSnapshot'>): boolean {
  return state.draft !== null && JSON.stringify(state.draft) !== state.savedSnapshot;
}

export const useEditorStore = create<EditorState>((set, get) => {
  const updateFields = (updater: (fields: Field[]) => Field[]) => {
    const { draft } = get();
    if (!draft) return;
    set({ draft: { ...draft, fields: pruneConditions(updater(draft.fields)) } });
  };

  const updateOptions = (fieldId: string, updater: (options: FieldOption[], field: Field) => FieldOption[]) => {
    updateFields((fields) =>
      fields.map((field) => {
        if (field.id !== fieldId) return field;
        const options = updater(field.options, field);
        const valid = new Set(options.map((o) => o.id));
        // Keep the default and dependent rules pointing at existing options only.
        let def = field.default;
        if (Array.isArray(def)) def = def.filter((v) => valid.has(v));
        else if (typeof def === 'string' && !valid.has(def)) def = null;
        return { ...field, options, default: Array.isArray(def) && def.length === 0 ? null : def };
      })
    );
  };

  return {
    groupId: null,
    draft: null,
    savedSnapshot: '',
    selectedFieldId: null,

    load: (group) => {
      const draft = toInput(group);
      set({
        groupId: group.id,
        draft,
        savedSnapshot: JSON.stringify(draft),
        selectedFieldId: group.fields[0]?.id ?? null,
      });
    },
    reset: () => set({ groupId: null, draft: null, savedSnapshot: '', selectedFieldId: null }),
    markSaved: (group) => {
      const draft = toInput(group);
      const selected = get().selectedFieldId;
      set({
        groupId: group.id,
        draft,
        savedSnapshot: JSON.stringify(draft),
        selectedFieldId: group.fields.some((f) => f.id === selected) ? selected : (group.fields[0]?.id ?? null),
      });
    },

    setTitle: (title) => {
      const { draft } = get();
      if (draft) set({ draft: { ...draft, title } });
    },
    setEnabled: (enabled) => {
      const { draft } = get();
      if (draft) set({ draft: { ...draft, enabled } });
    },
    setAssignment: (assignment) => {
      const { draft } = get();
      if (draft) set({ draft: { ...draft, assignment } });
    },

    selectField: (id) => set({ selectedFieldId: id }),
    addField: (type, label) => {
      const field = newField(type, label);
      updateFields((fields) => [...fields, field]);
      set({ selectedFieldId: field.id });
    },
    duplicateField: (id) => {
      const { draft } = get();
      const index = draft?.fields.findIndex((f) => f.id === id) ?? -1;
      if (!draft || index < 0) return;
      const copy = cloneField(draft.fields[index]);
      updateFields((fields) => [...fields.slice(0, index + 1), copy, ...fields.slice(index + 1)]);
      set({ selectedFieldId: copy.id });
    },
    removeField: (id) => {
      const { draft, selectedFieldId } = get();
      if (!draft) return;
      const index = draft.fields.findIndex((f) => f.id === id);
      updateFields((fields) => fields.filter((f) => f.id !== id));
      if (selectedFieldId === id) {
        const remaining = get().draft?.fields ?? [];
        set({ selectedFieldId: remaining[Math.min(index, remaining.length - 1)]?.id ?? null });
      }
    },
    moveField: (from, to) => updateFields((fields) => move(fields, from, to)),
    updateField: (id, patch) =>
      updateFields((fields) => fields.map((field) => (field.id === id ? { ...field, ...patch } : field))),

    addOption: (fieldId) =>
      updateOptions(fieldId, (options, field) => [
        ...options,
        newOption(options.length, field.type === 'color_swatch'),
      ]),
    updateOption: (fieldId, optionId, patch) =>
      updateOptions(fieldId, (options) =>
        options.map((option) => (option.id === optionId ? { ...option, ...patch } : option))
      ),
    removeOption: (fieldId, optionId) =>
      updateOptions(fieldId, (options) => options.filter((option) => option.id !== optionId)),
    moveOption: (fieldId, from, to) => updateOptions(fieldId, (options) => move(options, from, to)),
  };
});
