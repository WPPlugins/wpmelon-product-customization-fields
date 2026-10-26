import type { ReactNode } from 'react';

interface FormRowProps {
  label: ReactNode;
  htmlFor?: string;
  hint?: ReactNode;
  error?: ReactNode;
  children: ReactNode;
}

export function FormRow({ label, htmlFor, hint, error, children }: FormRowProps) {
  return (
    <div className="wpm-pcf-mb-4">
      <label htmlFor={htmlFor} className="wpm-pcf-mb-1.5 wpm-pcf-block wpm-pcf-text-[12px] wpm-pcf-font-semibold wpm-pcf-text-text-secondary">
        {label}
      </label>
      {children}
      {error ? (
        <p className="wpm-pcf-mt-1 wpm-pcf-text-[12px] wpm-pcf-text-error-dark" role="alert">
          {error}
        </p>
      ) : (
        hint && <p className="wpm-pcf-mt-1 wpm-pcf-text-[12px] wpm-pcf-text-text-tertiary">{hint}</p>
      )}
    </div>
  );
}

interface SectionProps {
  title: ReactNode;
  description?: ReactNode;
  actions?: ReactNode;
  children: ReactNode;
}

export function Section({ title, description, actions, children }: SectionProps) {
  return (
    <section className="wpm-pcf-border-t wpm-pcf-border-border-subtle wpm-pcf-pt-5 first:wpm-pcf-border-t-0 first:wpm-pcf-pt-0 [&+&]:wpm-pcf-mt-5">
      <div className="wpm-pcf-mb-3 wpm-pcf-flex wpm-pcf-items-start wpm-pcf-justify-between wpm-pcf-gap-3">
        <div>
          <h3 className="wpm-pcf-text-[13px] wpm-pcf-font-semibold">{title}</h3>
          {description && <p className="wpm-pcf-mt-0.5 wpm-pcf-text-[12px] wpm-pcf-text-text-tertiary">{description}</p>}
        </div>
        {actions}
      </div>
      {children}
    </section>
  );
}
