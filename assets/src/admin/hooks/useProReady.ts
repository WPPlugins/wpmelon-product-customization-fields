import { useSyncExternalStore } from 'react';
import { isProReady, subscribeProReady } from '@/utils/pro-registry';

/**
 * True once Pro's bundle has registered its slots. Pro loads after Free has
 * already rendered, so slot consumers read this to re-render. Stays false
 * forever on Free: use it to re-run, never to withhold Free behaviour.
 */
export function useProReady(): boolean {
  return useSyncExternalStore(subscribeProReady, isProReady, isProReady);
}
