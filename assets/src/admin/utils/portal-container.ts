/**
 * Where Radix portals (dialogs, popovers, menus) render. document.body, so
 * they escape WP admin's stacking contexts; main.css styles them by the
 * `body > [data-state]` and `body > [data-radix-popper-content-wrapper]`
 * shapes (same approach as G2).
 */
export function getPortalContainer(): HTMLElement {
  return document.body;
}
