import type { ProRegistry } from '@/types/pro-registry';

const listeners = new Set<() => void>();
let ready = false;

/** Free's registry, exposed as window.__wpmPcfProRegistry in main.tsx. */
export const proRegistry: ProRegistry = {
  fieldTypes: [],
  priceTypes: [],
  conditionBuilder: null,
  overviewScreen: null,
  markReady: () => {
    ready = true;
    listeners.forEach((listener) => listener());
  },
};

export function isProReady(): boolean {
  return ready;
}

export function subscribeProReady(listener: () => void): () => void {
  listeners.add(listener);
  return () => listeners.delete(listener);
}
