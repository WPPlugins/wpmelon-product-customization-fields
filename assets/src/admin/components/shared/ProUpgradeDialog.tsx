import { __ } from '@wordpress/i18n';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { upsellUrl, type UpsellContent } from '@/utils/upsell';

interface ProUpgradeDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** Which entry opened the dialog: highlights that feature and tags the link. */
  feature?: UpsellContent;
}

interface ProFeature {
  key: UpsellContent;
  title: string;
  text: string;
}

function proFeatures(): ProFeature[] {
  return [
    {
      key: 'formulas',
      title: __('Formula pricing', 'wpmelon-product-customization-fields'),
      text: __('Price by quantity, characters, entered numbers or any formula.', 'wpmelon-product-customization-fields'),
    },
    {
      key: 'advanced-conditions',
      title: __('Advanced conditions', 'wpmelon-product-customization-fields'),
      text: __('Match text that contains a word, and react to the chosen variation.', 'wpmelon-product-customization-fields'),
    },
    {
      key: 'image-swatches',
      title: __('Image swatches', 'wpmelon-product-customization-fields'),
      text: __('Let shoppers pick patterns, materials and finishes from images.', 'wpmelon-product-customization-fields'),
    },
    {
      key: 'catalog-overview',
      title: __('Catalog overview', 'wpmelon-product-customization-fields'),
      text: __('See which options apply to every product, at a glance.', 'wpmelon-product-customization-fields'),
    },
  ];
}

/**
 * Upgrade dialog shown by Pro-badged entries. It is an ad: it holds no Pro
 * functionality, and its only action is a plain link to wpmelon.com.
 */
export function ProUpgradeDialog({ open, onOpenChange, feature = 'upgrade-dialog' }: ProUpgradeDialogProps) {
  const features = proFeatures();
  const highlighted = features.find((f) => f.key === feature);

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent style={{ padding: 0, maxWidth: 640 }}>
        <div className="wpm-pcf-flex wpm-pcf-flex-col sm:wpm-pcf-flex-row">
          <div className="wpm-pcf-flex-1 wpm-pcf-p-7">
            <DialogHeader className="wpm-pcf-mb-4 wpm-pcf-text-left">
              <DialogTitle className="wpm-pcf-text-lg wpm-pcf-font-semibold">
                {highlighted
                  ? highlighted.title
                  : __('Upgrade to WPMelon Product Customization Fields Pro', 'wpmelon-product-customization-fields')}
              </DialogTitle>
              <DialogDescription className="wpm-pcf-text-[13px]">
                {highlighted
                  ? __('Available in WPMelon Product Customization Fields Pro. Everything in Free, plus:', 'wpmelon-product-customization-fields')
                  : __('Everything in Free, plus:', 'wpmelon-product-customization-fields')}
              </DialogDescription>
            </DialogHeader>
            <ul className="wpm-pcf-m-0 wpm-pcf-flex wpm-pcf-list-none wpm-pcf-flex-col wpm-pcf-gap-3 wpm-pcf-p-0">
              {features.map((f) => (
                <li
                  key={f.key}
                  className={`wpm-pcf-m-0 wpm-pcf-flex wpm-pcf-gap-2.5 wpm-pcf-rounded wpm-pcf-p-2 ${
                    f.key === feature ? 'wpm-pcf-bg-brand-50' : ''
                  }`}
                >
                  <CheckCircleIcon />
                  <span>
                    <span className="wpm-pcf-block wpm-pcf-text-[13px] wpm-pcf-font-semibold wpm-pcf-text-text">
                      {f.title}
                    </span>
                    <span className="wpm-pcf-block wpm-pcf-text-[12px] wpm-pcf-text-text-secondary">{f.text}</span>
                  </span>
                </li>
              ))}
            </ul>
          </div>
          <div className="wpm-pcf-flex wpm-pcf-w-full wpm-pcf-flex-col wpm-pcf-items-center wpm-pcf-justify-center wpm-pcf-gap-4 wpm-pcf-rounded-b-xl wpm-pcf-border-t wpm-pcf-border-border wpm-pcf-bg-brand-50 wpm-pcf-p-7 wpm-pcf-text-center sm:wpm-pcf-w-[220px] sm:wpm-pcf-rounded-r-xl sm:wpm-pcf-rounded-bl-none sm:wpm-pcf-border-l sm:wpm-pcf-border-t-0">
            <p className="wpm-pcf-text-[13px] wpm-pcf-text-text-secondary">
              {__('Unlock every Pro feature on this site.', 'wpmelon-product-customization-fields')}
            </p>
            <a
              href={upsellUrl(feature)}
              target="_blank"
              rel="noopener noreferrer"
              className="wpm-pcf-pro-cta-btn wpm-pcf-w-full wpm-pcf-rounded wpm-pcf-bg-brand-600 wpm-pcf-px-4 wpm-pcf-py-2.5 wpm-pcf-text-center wpm-pcf-text-[14px] wpm-pcf-font-medium hover:wpm-pcf-bg-brand-700"
            >
              {__('Get Pro', 'wpmelon-product-customization-fields')}
            </a>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  );
}

function CheckCircleIcon() {
  return (
    <svg width="18" height="18" viewBox="0 0 18 18" fill="none" className="wpm-pcf-mt-0.5 wpm-pcf-flex-shrink-0" aria-hidden="true">
      <circle cx="9" cy="9" r="9" className="wpm-pcf-fill-brand-100" />
      <path
        d="M5.5 9.5L7.5 11.5L12.5 6.5"
        className="wpm-pcf-stroke-brand-600"
        strokeWidth="1.5"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  );
}
