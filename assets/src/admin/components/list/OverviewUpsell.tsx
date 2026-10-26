import { __ } from '@wordpress/i18n';
import { ProBadge } from '@/components/shared/ProBadge';
import { upsellUrl } from '@/utils/upsell';

/**
 * Free fallback for the catalog overview slot: a static description with a
 * link to wpmelon.com. It contains no overview functionality.
 */
export function OverviewUpsell() {
  return (
    <div
      className="wpm-pcf-rounded-lg wpm-pcf-border wpm-pcf-border-border wpm-pcf-bg-surface wpm-pcf-p-8 wpm-pcf-text-center"
      data-testid="wpm-pcf-overview-upsell"
    >
      <div className="wpm-pcf-mx-auto wpm-pcf-max-w-[520px]">
        <div className="wpm-pcf-mb-3 wpm-pcf-flex wpm-pcf-items-center wpm-pcf-justify-center wpm-pcf-gap-2">
          <h2 className="wpm-pcf-text-[17px] wpm-pcf-font-semibold">
            {__('See every product and its options in one table', 'wpmelon-product-customization-fields')}
          </h2>
          <ProBadge feature="catalog-overview" />
        </div>
        <p className="wpm-pcf-mb-5 wpm-pcf-text-[13px] wpm-pcf-leading-relaxed wpm-pcf-text-text-secondary">
          {__(
            'The catalog overview in Pro lists which option groups apply to each product, which come from rules and which are attached, and which products have none. Find gaps before your shoppers do.',
            'wpmelon-product-customization-fields'
          )}
        </p>
        <a
          href={upsellUrl('catalog-overview')}
          target="_blank"
          rel="noopener noreferrer"
          className="wpm-pcf-pro-cta-btn wpm-pcf-inline-block wpm-pcf-rounded wpm-pcf-bg-brand-600 wpm-pcf-px-4 wpm-pcf-py-2 wpm-pcf-text-[13px] wpm-pcf-font-medium hover:wpm-pcf-bg-brand-700"
        >
          {__('Learn about Pro', 'wpmelon-product-customization-fields')}
        </a>
      </div>
    </div>
  );
}
