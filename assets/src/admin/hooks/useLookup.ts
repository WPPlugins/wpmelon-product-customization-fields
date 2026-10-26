import { useEffect, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import type { LookupItem } from '@/types/schema';
import { resolveLookup, searchLookup, type LookupKind } from '@/utils/api';

function useDebounced<T>(value: T, delay: number): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(value), delay);
    return () => window.clearTimeout(timer);
  }, [value, delay]);
  return debounced;
}

/** Search results for a picker. */
export function useLookupSearch(kind: LookupKind, search: string, enabled: boolean) {
  const term = useDebounced(search.trim(), 250);
  return useQuery({
    queryKey: ['lookup', kind, 'search', term],
    queryFn: () => searchLookup(kind, term),
    enabled,
    staleTime: 30_000,
  });
}

/** Names for ids already selected. */
export function useLookupNames(kind: LookupKind, ids: number[]) {
  const sorted = [...ids].sort((a, b) => a - b);
  return useQuery<LookupItem[]>({
    queryKey: ['lookup', kind, 'ids', sorted.join(',')],
    queryFn: () => resolveLookup(kind, sorted),
    enabled: sorted.length > 0,
    staleTime: 5 * 60_000,
  });
}
