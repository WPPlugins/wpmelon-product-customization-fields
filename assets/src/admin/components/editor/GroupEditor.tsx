import { useEffect, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { ArrowLeft } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { PausedNotice } from '@/components/shared/PausedNotice';
import { Tabs } from '@/components/shared/Tabs';
import { useCreateGroup, useGroup, useSaveGroup } from '@/hooks/useGroups';
import { isDirty, useEditorStore } from '@/store/editor';
import type { Group, GroupInput } from '@/types/schema';
import { navigate, setNavigationGuard } from '@/utils/navigation';
import { assignmentSummary, conditionTargets, fieldWithIncompleteComparison, isChoiceType } from '@/utils/schema';
import { AssignmentPanel } from './AssignmentPanel';
import { FieldList } from './FieldList';
import { FieldSettings } from './FieldSettings';

interface GroupEditorProps {
  groupId: number | 'new';
}

const NEW_GROUP: Group = {
  id: 0,
  title: '',
  enabled: true,
  menu_order: 0,
  schema_version: 1,
  fields: [],
  assignment: {
    scope: 'none',
    include: { products: [], categories: [], tags: [] },
    exclude: { products: [], categories: [], tags: [] },
  },
  unsupported: [],
};

/** Problems that block saving, in the order they should be fixed. */
function validate(draft: GroupInput): string | null {
  if (draft.title.trim() === '') return __('Give the group a name.', 'wpmelon-product-customization-fields');
  const unlabeled = draft.fields.find((f) => f.label.trim() === '');
  if (unlabeled) return __('Every field needs a label.', 'wpmelon-product-customization-fields');
  const empty = draft.fields.find((f) => isChoiceType(f.type) && f.options.length === 0);
  if (empty)
    return (
      /* translators: %s: field label */
      __('“%s” needs at least one option.', 'wpmelon-product-customization-fields').replace('%s', empty.label)
    );
  const blank = draft.fields.find((f) => f.type === 'paragraph' && f.description.trim() === '');
  if (blank)
    return (
      /* translators: %s: paragraph name */
      __('“%s” needs some text.', 'wpmelon-product-customization-fields').replace('%s', blank.label)
    );
  const incomplete = fieldWithIncompleteComparison(draft.fields);
  if (incomplete)
    return (
      /* translators: %s: field label */
      __('Enter a number to compare with in the conditions of “%s”.', 'wpmelon-product-customization-fields').replace(
        '%s',
        incomplete.label
      )
    );
  return null;
}

export function GroupEditor({ groupId }: GroupEditorProps) {
  const isNew = groupId === 'new';
  const query = useGroup(isNew ? null : groupId);
  const create = useCreateGroup();
  const save = useSaveGroup();
  const store = useEditorStore();
  const { draft, selectedFieldId } = store;
  const dirty = isDirty(store);
  const [tab, setTab] = useState<'fields' | 'assignment'>('fields');
  const [showErrors, setShowErrors] = useState(false);

  // Load the group (or a blank one) into the draft store. Reads the store's
  // current state, not the render-time snapshot: the previous editor's unmount
  // reset (after "create" swaps the URL to the new id) runs after this render.
  useEffect(() => {
    const current = useEditorStore.getState();
    if (isNew) {
      current.load(NEW_GROUP);
      // A new group is unsaved by definition.
      useEditorStore.setState({ savedSnapshot: '' });
    } else if (query.data && (current.draft === null || current.groupId !== query.data.id)) {
      current.load(query.data);
    }
  }, [isNew, query.data]);

  useEffect(() => () => useEditorStore.getState().reset(), []);

  // Unsaved-changes guards: in-app navigation and leaving the page.
  useEffect(() => {
    setNavigationGuard(() =>
      !isDirty(useEditorStore.getState()) ||
      window.confirm(__('You have unsaved changes. Leave without saving?', 'wpmelon-product-customization-fields'))
    );
    const onBeforeUnload = (e: BeforeUnloadEvent) => {
      if (isDirty(useEditorStore.getState())) {
        e.preventDefault();
        e.returnValue = '';
      }
    };
    window.addEventListener('beforeunload', onBeforeUnload);
    return () => {
      setNavigationGuard(null);
      window.removeEventListener('beforeunload', onBeforeUnload);
    };
  }, []);

  if (!isNew && query.isError) {
    return (
      <div className="wpm-pcf-wrap">
        <BackLink />
        <p className="wpm-pcf-text-[13px]">{__('This option group could not be found.', 'wpmelon-product-customization-fields')}</p>
      </div>
    );
  }

  if (!draft || (!isNew && !query.data)) {
    return (
      <div className="wpm-pcf-wrap">
        <p className="wpm-pcf-text-[13px] wpm-pcf-text-text-secondary">{__('Loading…', 'wpmelon-product-customization-fields')}</p>
      </div>
    );
  }

  const error = validate(draft);
  const saving = create.isPending || save.isPending;
  const selectedIndex = draft.fields.findIndex((f) => f.id === selectedFieldId);
  const selected = selectedIndex >= 0 ? draft.fields[selectedIndex] : null;
  const unsupported = isNew ? [] : (query.data?.unsupported ?? []);

  const onSave = () => {
    if (error) {
      setShowErrors(true);
      toast.error(error);
      return;
    }
    setShowErrors(false);
    if (isNew) {
      create.mutate(draft, {
        onSuccess: (group) => {
          store.markSaved(group);
          toast.success(__('Option group created.', 'wpmelon-product-customization-fields'));
          navigate({ screen: 'edit', groupId: group.id }, { replace: true });
        },
      });
    } else {
      save.mutate(
        { id: groupId, input: draft },
        {
          onSuccess: (group) => {
            store.markSaved(group);
            toast.success(__('Changes saved.', 'wpmelon-product-customization-fields'));
          },
        }
      );
    }
  };

  return (
    <div className="wpm-pcf-wrap" data-testid="wpm-pcf-editor">
      <BackLink />

      <div className="wpm-pcf-mb-5 wpm-pcf-flex wpm-pcf-flex-wrap wpm-pcf-items-center wpm-pcf-gap-4">
        <div className="wpm-pcf-min-w-[260px] wpm-pcf-flex-1">
          <label htmlFor="wpm-pcf-group-title" className="wpm-pcf-sr-only">
            {__('Group name', 'wpmelon-product-customization-fields')}
          </label>
          <input
            id="wpm-pcf-group-title"
            type="text"
            value={draft.title}
            placeholder={__('Group name, e.g. “Engraving”', 'wpmelon-product-customization-fields')}
            onChange={(e) => store.setTitle(e.target.value)}
            className="!wpm-pcf-min-h-[42px] wpm-pcf-w-full !wpm-pcf-text-[18px] wpm-pcf-font-semibold"
            data-testid="wpm-pcf-group-title"
            aria-invalid={showErrors && draft.title.trim() === ''}
          />
          <p className="wpm-pcf-mt-1 wpm-pcf-text-[12px] wpm-pcf-text-text-tertiary">
            {__('Only you see this name.', 'wpmelon-product-customization-fields')}
          </p>
        </div>
        <label className="wpm-pcf-flex wpm-pcf-cursor-pointer wpm-pcf-items-center wpm-pcf-gap-2 wpm-pcf-text-[13px]">
          <Switch checked={draft.enabled} onCheckedChange={store.setEnabled} data-testid="wpm-pcf-group-enabled" />
          {draft.enabled ? __('Enabled', 'wpmelon-product-customization-fields') : __('Disabled', 'wpmelon-product-customization-fields')}
        </label>
        <Button onClick={onSave} disabled={saving || (!dirty && !isNew)} data-testid="wpm-pcf-save">
          {saving
            ? __('Saving…', 'wpmelon-product-customization-fields')
            : dirty || isNew
              ? __('Save changes', 'wpmelon-product-customization-fields')
              : __('Saved', 'wpmelon-product-customization-fields')}
        </Button>
      </div>

      {unsupported.length > 0 && <PausedNotice />}

      <Tabs
        label={__('Group sections', 'wpmelon-product-customization-fields')}
        value={tab}
        onChange={setTab}
        items={[
          {
            value: 'fields',
            label: (
              <>
                {__('Fields', 'wpmelon-product-customization-fields')}
                <span className="wpm-pcf-rounded-full wpm-pcf-bg-surface-muted wpm-pcf-px-1.5 wpm-pcf-text-[11px]">{draft.fields.length}</span>
              </>
            ),
          },
          {
            value: 'assignment',
            label: (
              <>
                {__('Where it appears', 'wpmelon-product-customization-fields')}
                <span className="wpm-pcf-text-[11px] wpm-pcf-font-normal wpm-pcf-text-text-tertiary">· {assignmentSummary(draft.assignment)}</span>
              </>
            ),
          },
        ]}
      />

      {tab === 'fields' ? (
        <div className="wpm-pcf-grid wpm-pcf-grid-cols-1 wpm-pcf-items-start wpm-pcf-gap-5 md:wpm-pcf-grid-cols-[300px_minmax(0,1fr)]">
          <FieldList fields={draft.fields} />
          {selected ? (
            <FieldSettings key={selected.id} field={selected} earlierFields={conditionTargets(draft.fields, selectedIndex)} />
          ) : (
            <div className="wpm-pcf-rounded-lg wpm-pcf-border wpm-pcf-border-dashed wpm-pcf-border-border-strong wpm-pcf-p-8 wpm-pcf-text-center wpm-pcf-text-[13px] wpm-pcf-text-text-secondary">
              {__('Add a field, or select one to edit its settings.', 'wpmelon-product-customization-fields')}
            </div>
          )}
        </div>
      ) : (
        <AssignmentPanel assignment={draft.assignment} />
      )}
    </div>
  );
}

function BackLink() {
  return (
    <button
      type="button"
      onClick={() => navigate({ screen: 'list' })}
      className="wpm-pcf-mb-3 wpm-pcf-inline-flex wpm-pcf-cursor-pointer wpm-pcf-items-center wpm-pcf-gap-1 wpm-pcf-border-0 wpm-pcf-bg-transparent wpm-pcf-p-0 wpm-pcf-text-[13px] wpm-pcf-text-text-secondary hover:wpm-pcf-text-text"
      data-testid="wpm-pcf-back"
    >
      <ArrowLeft className="wpm-pcf-h-4 wpm-pcf-w-4" />
      {__('Option groups', 'wpmelon-product-customization-fields')}
    </button>
  );
}
