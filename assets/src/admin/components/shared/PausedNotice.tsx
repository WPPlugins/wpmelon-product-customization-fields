import { __ } from '@wordpress/i18n';
import { ProBadge } from './ProBadge';

/** Badge for a group the storefront skips (Pro-only settings without Pro). */
export function PausedBadge() {
  return (
    <span
      className="wpm-pcf-inline-flex wpm-pcf-items-center wpm-pcf-rounded-full wpm-pcf-bg-warning-light wpm-pcf-px-2 wpm-pcf-py-0.5 wpm-pcf-text-[11px] wpm-pcf-font-semibold wpm-pcf-text-warning-dark"
      title={__('Uses Pro features, so shoppers do not see it.', 'wpmelon-product-customization-fields')}
    >
      {__('Paused', 'wpmelon-product-customization-fields')}
    </span>
  );
}

/** Banner in the editor for a paused group. */
export function PausedNotice() {
  return (
    <div
      className="wpm-pcf-mb-5 wpm-pcf-flex wpm-pcf-items-start wpm-pcf-gap-3 wpm-pcf-rounded-lg wpm-pcf-border wpm-pcf-border-warning wpm-pcf-bg-warning-light wpm-pcf-p-4 wpm-pcf-text-[13px]"
      role="status"
    >
      <div className="wpm-pcf-flex-1">
        <strong className="wpm-pcf-block wpm-pcf-mb-1">{__('This group is paused', 'wpmelon-product-customization-fields')}</strong>
        {__(
          'It uses pricing or conditions from WPMelon Product Customization Fields Pro, so shoppers do not see it. Activate Pro, or change those settings and save.',
          'wpmelon-product-customization-fields'
        )}
      </div>
      <ProBadge />
    </div>
  );
}
