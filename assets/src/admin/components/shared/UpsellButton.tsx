import { useState, type ReactNode } from 'react';
import { ProBadge } from './ProBadge';
import { ProUpgradeDialog } from './ProUpgradeDialog';
import type { UpsellContent } from '@/utils/upsell';

interface UpsellButtonProps {
  feature: UpsellContent;
  children: ReactNode;
  className?: string;
  title?: string;
}

/**
 * Free-side entry for a Pro-only feature: a normal-looking button with a PRO
 * badge that opens the upgrade dialog. No disabled control, no Pro code.
 */
export function UpsellButton({ feature, children, className, title }: UpsellButtonProps) {
  const [open, setOpen] = useState(false);
  if (window.wpmPcf?.isPro) return null;

  return (
    <>
      <button
        type="button"
        title={title}
        onClick={() => setOpen(true)}
        data-upsell={feature}
        className={
          className ??
          'wpm-pcf-inline-flex wpm-pcf-cursor-pointer wpm-pcf-items-center wpm-pcf-gap-1.5 wpm-pcf-rounded wpm-pcf-border wpm-pcf-border-dashed wpm-pcf-border-border-strong wpm-pcf-bg-surface wpm-pcf-px-2.5 wpm-pcf-py-1.5 wpm-pcf-text-[13px] wpm-pcf-text-text-secondary hover:wpm-pcf-bg-surface-subtle hover:wpm-pcf-text-text'
        }
      >
        {children}
        <ProBadge asLabel feature={feature} />
      </button>
      <ProUpgradeDialog open={open} onOpenChange={setOpen} feature={feature} />
    </>
  );
}
