/** Which upsell entry a link comes from (`utm_content`). */
export type UpsellContent =
  | 'formulas'
  | 'advanced-conditions'
  | 'image-swatches'
  | 'catalog-overview'
  | 'upgrade-dialog';

/**
 * Plain link to wpmelon.com with UTM parameters. Nothing is sent anywhere
 * unless the merchant clicks it.
 */
export function upsellUrl(content: UpsellContent): string {
  const base = window.wpmPcf?.upgradeUrl || 'https://wpmelon.com/product-options/';
  const url = new URL(base);
  url.searchParams.set('utm_source', 'wp-admin');
  url.searchParams.set('utm_medium', 'pcf-free');
  url.searchParams.set('utm_campaign', 'upsell');
  url.searchParams.set('utm_content', content);
  return url.toString();
}
