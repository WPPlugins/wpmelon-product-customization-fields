import { useEffect, useState } from 'react';

/** Screens of the admin page, encoded in the query string next to `page=wpm-pcf`. */
export type Route =
  | { screen: 'list' }
  | { screen: 'overview' }
  | { screen: 'settings' }
  | { screen: 'edit'; groupId: number | 'new' };

export function readRoute(search: string = window.location.search): Route {
  const params = new URLSearchParams(search);
  const group = params.get('group');
  if (group === 'new') return { screen: 'edit', groupId: 'new' };
  if (group && /^\d+$/.test(group)) return { screen: 'edit', groupId: Number(group) };
  if (params.get('view') === 'overview') return { screen: 'overview' };
  if (params.get('view') === 'settings') return { screen: 'settings' };
  return { screen: 'list' };
}

export function routeUrl(route: Route): string {
  const url = new URL(window.location.href);
  url.searchParams.delete('group');
  url.searchParams.delete('view');
  if (route.screen === 'edit') url.searchParams.set('group', String(route.groupId));
  if (route.screen === 'overview' || route.screen === 'settings') url.searchParams.set('view', route.screen);
  return url.toString();
}

const listeners = new Set<() => void>();
let guard: (() => boolean) | null = null;

/** Registers a check that may veto navigation (unsaved changes). */
export function setNavigationGuard(check: (() => boolean) | null): void {
  guard = check;
}

export function navigate(route: Route, { replace = false }: { replace?: boolean } = {}): void {
  if (guard && !guard()) return;
  const url = routeUrl(route);
  if (replace) window.history.replaceState(null, '', url);
  else window.history.pushState(null, '', url);
  listeners.forEach((listener) => listener());
}

export function useRoute(): Route {
  const [route, setRoute] = useState<Route>(() => readRoute());
  useEffect(() => {
    const update = () => setRoute(readRoute());
    listeners.add(update);
    window.addEventListener('popstate', update);
    return () => {
      listeners.delete(update);
      window.removeEventListener('popstate', update);
    };
  }, []);
  return route;
}
