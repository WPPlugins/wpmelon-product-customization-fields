import { useState } from 'react';
import type { UseQueryResult } from '@tanstack/react-query';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Copy, MoreHorizontal, Pencil, Trash2 } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { SortableItem } from '@/components/shared/SortableItem';
import { SortableList } from '@/components/shared/SortableList';
import { PausedBadge } from '@/components/shared/PausedNotice';
import {
  useDeleteGroup,
  useDuplicateGroup,
  useReorderGroups,
  useToggleGroup,
} from '@/hooks/useGroups';
import type { Group } from '@/types/schema';
import { navigate } from '@/utils/navigation';
import { assignmentSummary } from '@/utils/schema';

interface GroupListProps {
  query: UseQueryResult<Group[]>;
}

export function GroupList({ query }: GroupListProps) {
  const reorder = useReorderGroups();
  const [pendingDelete, setPendingDelete] = useState<Group | null>(null);
  const remove = useDeleteGroup();

  if (query.isLoading) {
    return <p className="wpm-pcf-text-[13px] wpm-pcf-text-text-secondary">{__('Loading…', 'wpmelon-product-customization-fields')}</p>;
  }
  if (query.isError) {
    return (
      <div className="wpm-pcf-rounded wpm-pcf-border wpm-pcf-border-error wpm-pcf-bg-error-light wpm-pcf-p-4 wpm-pcf-text-[13px]">
        {__('The option groups could not be loaded.', 'wpmelon-product-customization-fields')}{' '}
        <Button variant="link" className="wpm-pcf-h-auto wpm-pcf-p-0" onClick={() => query.refetch()}>
          {__('Try again', 'wpmelon-product-customization-fields')}
        </Button>
      </div>
    );
  }

  const groups = query.data ?? [];
  if (groups.length === 0) {
    return <EmptyState />;
  }

  const ids = groups.map((g) => String(g.id));

  return (
    <>
      <div className="wpm-pcf-overflow-hidden wpm-pcf-rounded-lg wpm-pcf-border wpm-pcf-border-border wpm-pcf-bg-surface" data-testid="wpm-pcf-group-list">
        <div className="wpm-pcf-grid wpm-pcf-grid-cols-[32px_minmax(0,1fr)_minmax(0,1.2fr)_96px_40px] wpm-pcf-items-center wpm-pcf-gap-3 wpm-pcf-border-b wpm-pcf-border-border wpm-pcf-bg-surface-subtle wpm-pcf-px-3 wpm-pcf-py-2 wpm-pcf-text-[11px] wpm-pcf-font-semibold wpm-pcf-uppercase wpm-pcf-tracking-wide wpm-pcf-text-text-tertiary">
          <span />
          <span>{__('Group', 'wpmelon-product-customization-fields')}</span>
          <span>{__('Shown on', 'wpmelon-product-customization-fields')}</span>
          <span>{__('Enabled', 'wpmelon-product-customization-fields')}</span>
          <span />
        </div>
        <SortableList
          ids={ids}
          onMove={(from, to) => {
            const next = [...groups];
            const [moved] = next.splice(from, 1);
            next.splice(to, 0, moved);
            reorder.mutate(next.map((g) => g.id));
          }}
        >
          {groups.map((group) => (
            <SortableItem key={group.id} id={String(group.id)} className="wpm-pcf-border-b wpm-pcf-border-border-subtle wpm-pcf-bg-surface last:wpm-pcf-border-b-0">
              {(handle) => <GroupRow group={group} handle={handle} onDelete={() => setPendingDelete(group)} />}
            </SortableItem>
          ))}
        </SortableList>
      </div>
      <p className="wpm-pcf-mt-3 wpm-pcf-text-[12px] wpm-pcf-text-text-tertiary">
        {__(
          'Groups attached on a product come first, then the others in this order. Drag to reorder.',
          'wpmelon-product-customization-fields'
        )}
      </p>

      <AlertDialog open={pendingDelete !== null} onOpenChange={(open) => !open && setPendingDelete(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>
              {sprintf(
                /* translators: %s: group name */
                __('Delete “%s”?', 'wpmelon-product-customization-fields'),
                pendingDelete?.title ?? ''
              )}
            </AlertDialogTitle>
            <AlertDialogDescription>
              {__(
                'The group and its fields are removed from every product. Orders that already used it keep their options.',
                'wpmelon-product-customization-fields'
              )}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>{__('Cancel', 'wpmelon-product-customization-fields')}</AlertDialogCancel>
            <AlertDialogAction
              className="wpm-pcf-bg-error hover:wpm-pcf-bg-error-dark"
              onClick={() => {
                if (!pendingDelete) return;
                const title = pendingDelete.title;
                remove.mutate(pendingDelete.id, {
                  onSuccess: () =>
                    toast.success(
                      /* translators: %s: group name */
                      sprintf(__('Deleted “%s”.', 'wpmelon-product-customization-fields'), title)
                    ),
                });
                setPendingDelete(null);
              }}
            >
              {__('Delete', 'wpmelon-product-customization-fields')}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  );
}

interface GroupRowProps {
  group: Group;
  handle: React.ReactNode;
  onDelete: () => void;
}

function GroupRow({ group, handle, onDelete }: GroupRowProps) {
  const toggle = useToggleGroup();
  const duplicate = useDuplicateGroup();
  const open = () => navigate({ screen: 'edit', groupId: group.id });
  const fieldCount = group.fields.length;

  return (
    <div
      className="wpm-pcf-grid wpm-pcf-grid-cols-[32px_minmax(0,1fr)_minmax(0,1.2fr)_96px_40px] wpm-pcf-items-center wpm-pcf-gap-3 wpm-pcf-px-3 wpm-pcf-py-3"
      data-testid="wpm-pcf-group-row"
      data-group-id={group.id}
    >
      {handle}
      <div className="wpm-pcf-min-w-0">
        <button
          type="button"
          onClick={open}
          className="wpm-pcf-block wpm-pcf-max-w-full wpm-pcf-cursor-pointer wpm-pcf-truncate wpm-pcf-border-0 wpm-pcf-bg-transparent wpm-pcf-p-0 wpm-pcf-text-left wpm-pcf-text-[14px] wpm-pcf-font-semibold wpm-pcf-text-text hover:wpm-pcf-text-brand-700"
        >
          {group.title}
        </button>
        <div className="wpm-pcf-mt-0.5 wpm-pcf-flex wpm-pcf-items-center wpm-pcf-gap-2 wpm-pcf-text-[12px] wpm-pcf-text-text-secondary">
          {sprintf(
            /* translators: %d: number of fields */
            _n('%d field', '%d fields', fieldCount, 'wpmelon-product-customization-fields'),
            fieldCount
          )}
          {group.unsupported.length > 0 && <PausedBadge />}
        </div>
      </div>
      <div className="wpm-pcf-truncate wpm-pcf-text-[13px] wpm-pcf-text-text-secondary">{assignmentSummary(group.assignment)}</div>
      <div>
        <Switch
          checked={group.enabled}
          onCheckedChange={(enabled) => toggle.mutate({ id: group.id, enabled })}
          aria-label={sprintf(
            /* translators: %s: group name */
            __('Enable “%s”', 'wpmelon-product-customization-fields'),
            group.title
          )}
        />
      </div>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button variant="ghost" size="icon" aria-label={__('Actions', 'wpmelon-product-customization-fields')}>
            <MoreHorizontal />
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end">
          <DropdownMenuItem onSelect={open}>
            <Pencil className="wpm-pcf-mr-2 wpm-pcf-h-4 wpm-pcf-w-4" />
            {__('Edit', 'wpmelon-product-customization-fields')}
          </DropdownMenuItem>
          <DropdownMenuItem onSelect={() => duplicate.mutate(group.id)}>
            <Copy className="wpm-pcf-mr-2 wpm-pcf-h-4 wpm-pcf-w-4" />
            {__('Duplicate', 'wpmelon-product-customization-fields')}
          </DropdownMenuItem>
          <DropdownMenuSeparator />
          <DropdownMenuItem onSelect={onDelete} className="wpm-pcf-text-error-dark">
            <Trash2 className="wpm-pcf-mr-2 wpm-pcf-h-4 wpm-pcf-w-4" />
            {__('Delete', 'wpmelon-product-customization-fields')}
          </DropdownMenuItem>
        </DropdownMenuContent>
      </DropdownMenu>
    </div>
  );
}

function EmptyState() {
  return (
    <div className="wpm-pcf-rounded-lg wpm-pcf-border wpm-pcf-border-dashed wpm-pcf-border-border-strong wpm-pcf-bg-surface wpm-pcf-px-6 wpm-pcf-py-12 wpm-pcf-text-center" data-testid="wpm-pcf-empty">
      <h2 className="wpm-pcf-mb-2 wpm-pcf-text-[16px] wpm-pcf-font-semibold">
        {__('No option groups yet', 'wpmelon-product-customization-fields')}
      </h2>
      <p className="wpm-pcf-mx-auto wpm-pcf-mb-5 wpm-pcf-max-w-[440px] wpm-pcf-text-[13px] wpm-pcf-text-text-secondary">
        {__(
          'An option group is a set of fields, like “Engraving text” or “Gift wrap”, that you show on one product, a few, or all of them.',
          'wpmelon-product-customization-fields'
        )}
      </p>
      <Button onClick={() => navigate({ screen: 'edit', groupId: 'new' })}>
        {__('Create your first option group', 'wpmelon-product-customization-fields')}
      </Button>
    </div>
  );
}
