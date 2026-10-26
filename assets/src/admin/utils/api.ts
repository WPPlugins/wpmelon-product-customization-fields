import apiFetch from '@wordpress/api-fetch';
import type { Group, GroupInput, LookupItem } from '@/types/schema';

const ns = () => `/${window.wpmPcf?.restNamespace ?? 'wpm-pcf/v1'}`;

export function fetchGroups(): Promise<Group[]> {
  return apiFetch<Group[]>({ path: `${ns()}/groups` });
}

export function fetchGroup(id: number): Promise<Group> {
  return apiFetch<Group>({ path: `${ns()}/groups/${id}` });
}

export function createGroup(input: Partial<GroupInput>): Promise<Group> {
  return apiFetch<Group>({ path: `${ns()}/groups`, method: 'POST', data: input });
}

export function updateGroup(id: number, input: Partial<GroupInput>): Promise<Group> {
  return apiFetch<Group>({ path: `${ns()}/groups/${id}`, method: 'PUT', data: input });
}

export function deleteGroup(id: number): Promise<{ deleted: boolean; id: number }> {
  return apiFetch({ path: `${ns()}/groups/${id}`, method: 'DELETE' });
}

export function duplicateGroup(id: number): Promise<Group> {
  return apiFetch<Group>({ path: `${ns()}/groups/${id}/duplicate`, method: 'POST' });
}

export function reorderGroups(ids: number[]): Promise<Group[]> {
  return apiFetch<Group[]>({ path: `${ns()}/groups/reorder`, method: 'POST', data: { ids } });
}

export type Settings = Record<string, boolean>;

export function fetchSettings(): Promise<Settings> {
  return apiFetch<Settings>({ path: `${ns()}/settings` });
}

export function updateSettings(changes: Settings): Promise<Settings> {
  return apiFetch<Settings>({ path: `${ns()}/settings`, method: 'PUT', data: changes });
}

export type LookupKind = 'products' | 'categories' | 'tags';

function lookupPath(kind: LookupKind): string {
  if (kind === 'products') return `${ns()}/lookup/products`;
  const taxonomy = kind === 'categories' ? 'product_cat' : 'product_tag';
  return `${ns()}/lookup/terms?taxonomy=${taxonomy}`;
}

function withParam(path: string, key: string, value: string): string {
  return `${path}${path.includes('?') ? '&' : '?'}${key}=${encodeURIComponent(value)}`;
}

export function searchLookup(kind: LookupKind, search: string): Promise<LookupItem[]> {
  return apiFetch<LookupItem[]>({ path: withParam(lookupPath(kind), 'search', search) });
}

export function resolveLookup(kind: LookupKind, ids: number[]): Promise<LookupItem[]> {
  if (ids.length === 0) return Promise.resolve([]);
  return apiFetch<LookupItem[]>({ path: withParam(lookupPath(kind), 'include', ids.join(',')) });
}

/** Message of a REST error, for toasts. */
export function errorMessage(error: unknown): string {
  if (error && typeof error === 'object' && 'message' in error && typeof error.message === 'string') {
    return error.message;
  }
  return String(error);
}
