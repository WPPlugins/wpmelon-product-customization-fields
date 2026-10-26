import type { ReactNode } from 'react';

interface PageHeaderProps {
  title: ReactNode;
  description?: ReactNode;
  actions?: ReactNode;
}

export function PageHeader({ title, description, actions }: PageHeaderProps) {
  return (
    <div className="wpm-pcf-mb-5 wpm-pcf-flex wpm-pcf-flex-wrap wpm-pcf-items-start wpm-pcf-justify-between wpm-pcf-gap-4">
      <div className="wpm-pcf-min-w-0">
        <h1 className="wpm-pcf-text-[22px] wpm-pcf-font-semibold wpm-pcf-leading-tight">{title}</h1>
        {description && (
          <p className="wpm-pcf-mt-1 wpm-pcf-text-[13px] wpm-pcf-text-text-secondary">{description}</p>
        )}
      </div>
      {actions && <div className="wpm-pcf-flex wpm-pcf-items-center wpm-pcf-gap-2">{actions}</div>}
    </div>
  );
}
