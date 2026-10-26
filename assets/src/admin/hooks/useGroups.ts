import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { toast } from 'sonner';
import { __ } from '@wordpress/i18n';
import type { Group, GroupInput } from '@/types/schema';
import {
  createGroup,
  deleteGroup,
  duplicateGroup,
  errorMessage,
  fetchGroup,
  fetchGroups,
  reorderGroups,
  updateGroup,
} from '@/utils/api';

export const groupsKey = ['groups'] as const;
export const groupKey = (id: number) => ['groups', id] as const;

export function useGroups() {
  return useQuery({ queryKey: groupsKey, queryFn: fetchGroups });
}

export function useGroup(id: number | null) {
  return useQuery({
    queryKey: groupKey(id ?? 0),
    queryFn: () => fetchGroup(id ?? 0),
    enabled: id !== null && id > 0,
  });
}

function useOnSaved() {
  const client = useQueryClient();
  return (group: Group) => {
    client.setQueryData(groupKey(group.id), group);
    client.invalidateQueries({ queryKey: groupsKey, exact: true });
  };
}

export function useCreateGroup() {
  const onSaved = useOnSaved();
  return useMutation({
    mutationFn: (input: Partial<GroupInput>) => createGroup(input),
    onSuccess: onSaved,
    onError: (error) => toast.error(errorMessage(error)),
  });
}

export function useSaveGroup() {
  const onSaved = useOnSaved();
  return useMutation({
    mutationFn: ({ id, input }: { id: number; input: Partial<GroupInput> }) => updateGroup(id, input),
    onSuccess: onSaved,
    onError: (error) => toast.error(errorMessage(error)),
  });
}

export function useToggleGroup() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ id, enabled }: { id: number; enabled: boolean }) => updateGroup(id, { enabled }),
    onMutate: async ({ id, enabled }) => {
      await client.cancelQueries({ queryKey: groupsKey, exact: true });
      const previous = client.getQueryData<Group[]>(groupsKey);
      client.setQueryData<Group[]>(groupsKey, (groups) =>
        groups?.map((g) => (g.id === id ? { ...g, enabled } : g))
      );
      return { previous };
    },
    onError: (error, _vars, context) => {
      if (context?.previous) client.setQueryData(groupsKey, context.previous);
      toast.error(errorMessage(error));
    },
    onSuccess: (group) => client.setQueryData(groupKey(group.id), group),
    onSettled: () => client.invalidateQueries({ queryKey: groupsKey, exact: true }),
  });
}

export function useDuplicateGroup() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => duplicateGroup(id),
    onSuccess: (group) => {
      client.invalidateQueries({ queryKey: groupsKey, exact: true });
      toast.success(
        /* translators: %s: group name */
        __('Created “%s”. It starts disabled.', 'wpmelon-product-customization-fields').replace('%s', group.title)
      );
    },
    onError: (error) => toast.error(errorMessage(error)),
  });
}

export function useDeleteGroup() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => deleteGroup(id),
    onSuccess: ({ id }) => {
      client.removeQueries({ queryKey: groupKey(id), exact: true });
      client.invalidateQueries({ queryKey: groupsKey, exact: true });
    },
    onError: (error) => toast.error(errorMessage(error)),
  });
}

export function useReorderGroups() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (ids: number[]) => reorderGroups(ids),
    onMutate: async (ids) => {
      await client.cancelQueries({ queryKey: groupsKey, exact: true });
      const previous = client.getQueryData<Group[]>(groupsKey);
      if (previous) {
        const byId = new Map(previous.map((g) => [g.id, g]));
        client.setQueryData<Group[]>(
          groupsKey,
          ids.map((id) => byId.get(id)).filter((g): g is Group => g !== undefined)
        );
      }
      return { previous };
    },
    onError: (error, _ids, context) => {
      if (context?.previous) client.setQueryData(groupsKey, context.previous);
      toast.error(errorMessage(error));
    },
    onSuccess: (groups) => client.setQueryData(groupsKey, groups),
  });
}
