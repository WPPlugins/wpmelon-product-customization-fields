import { useState } from 'react';
import { __ } from '@wordpress/i18n';
import { ProUpgradeDialog } from './ProUpgradeDialog';
import type { UpsellContent } from '@/utils/upsell';

interface ProBadgeProps {
  className?: string;
  /** Non-interactive label: use when the parent element opens the dialog. */
  asLabel?: boolean;
  feature?: UpsellContent;
}

/** "PRO" pill (G2 pattern). Renders nothing when Pro is active. */
export function ProBadge({ className, asLabel, feature = 'upgrade-dialog' }: ProBadgeProps) {
  const [open, setOpen] = useState(false);

  if (window.wpmPcf?.isPro) return null;

  const classes = `wpm-pcf-inline-flex wpm-pcf-items-center wpm-pcf-rounded-full wpm-pcf-border-none wpm-pcf-bg-brand-100 wpm-pcf-px-1.5 wpm-pcf-py-0.5 wpm-pcf-text-[10px] wpm-pcf-font-semibold wpm-pcf-uppercase wpm-pcf-leading-none wpm-pcf-tracking-wide wpm-pcf-text-brand-700 ${className ?? ''}`;

  if (asLabel) {
    return <span className={classes}>{__('PRO', 'wpmelon-product-customization-fields')}</span>;
  }

  return (
    <>
      <button
        type="button"
        aria-label={__('Upgrade to Pro', 'wpmelon-product-customization-fields')}
        onClick={(e) => {
          e.stopPropagation();
          setOpen(true);
        }}
        className={`${classes} wpm-pcf-cursor-pointer hover:wpm-pcf-bg-brand-200`}
      >
        {__('PRO', 'wpmelon-product-customization-fields')}
      </button>
      <ProUpgradeDialog open={open} onOpenChange={setOpen} feature={feature} />
    </>
  );
}
