import type { ReactNode } from 'react';

export interface TabItem<T extends string> {
  value: T;
  label: ReactNode;
}

interface TabsProps<T extends string> {
  items: TabItem<T>[];
  value: T;
  onChange: (value: T) => void;
  label: string;
}

/** Underline tabs (G2 style). */
export function Tabs<T extends string>({ items, value, onChange, label }: TabsProps<T>) {
  return (
    <div role="tablist" aria-label={label} className="wpm-pcf-mb-5 wpm-pcf-flex wpm-pcf-gap-1 wpm-pcf-border-b wpm-pcf-border-border">
      {items.map((item) => {
        const active = item.value === value;
        return (
          <button
            key={item.value}
            type="button"
            role="tab"
            aria-selected={active}
            onClick={() => onChange(item.value)}
            className={`-wpm-pcf-mb-px wpm-pcf-inline-flex wpm-pcf-cursor-pointer wpm-pcf-items-center wpm-pcf-gap-1.5 wpm-pcf-border-0 wpm-pcf-border-b-2 wpm-pcf-border-solid wpm-pcf-bg-transparent wpm-pcf-px-3 wpm-pcf-py-2 wpm-pcf-text-[13px] wpm-pcf-font-medium ${
              active
                ? 'wpm-pcf-border-brand-600 wpm-pcf-text-brand-700'
                : 'wpm-pcf-border-transparent wpm-pcf-text-text-secondary hover:wpm-pcf-text-text'
            }`}
          >
            {item.label}
          </button>
        );
      })}
    </div>
  );
}
