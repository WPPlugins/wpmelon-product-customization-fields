import { useId, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { X } from 'lucide-react';
import { useLookupNames, useLookupSearch } from '@/hooks/useLookup';
import type { LookupKind } from '@/utils/api';

interface EntityPickerProps {
  kind: LookupKind;
  label: string;
  value: number[];
  onChange: (ids: number[]) => void;
  placeholder: string;
}

/** Searchable multi-picker for products, categories or tags, shown as chips. */
export function EntityPicker({ kind, label, value, onChange, placeholder }: EntityPickerProps) {
  const id = useId();
  const [search, setSearch] = useState('');
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(0);
  const inputRef = useRef<HTMLInputElement>(null);
  const names = useLookupNames(kind, value);
  const results = useLookupSearch(kind, search, open);

  const nameOf = (itemId: number) => names.data?.find((n) => n.id === itemId)?.name ?? `#${itemId}`;
  const options = (results.data ?? []).filter((item) => !value.includes(item.id));

  const add = (itemId: number) => {
    onChange([...value, itemId]);
    setSearch('');
    setActive(0);
    inputRef.current?.focus();
  };

  return (
    <div className="wpm-pcf-mb-4" data-testid={`wpm-pcf-picker-${kind}`}>
      <label htmlFor={id} className="wpm-pcf-mb-1.5 wpm-pcf-block wpm-pcf-text-[12px] wpm-pcf-font-semibold wpm-pcf-text-text-secondary">
        {label}
      </label>
      <div className="wpm-pcf-relative">
        <div className="wpm-pcf-flex wpm-pcf-min-h-[36px] wpm-pcf-flex-wrap wpm-pcf-items-center wpm-pcf-gap-1.5 wpm-pcf-rounded-md wpm-pcf-border wpm-pcf-border-border-strong wpm-pcf-bg-surface wpm-pcf-p-1.5 focus-within:wpm-pcf-border-brand-500">
          {value.map((itemId) => (
            <span key={itemId} className="wpm-pcf-inline-flex wpm-pcf-items-center wpm-pcf-gap-1 wpm-pcf-rounded wpm-pcf-bg-surface-muted wpm-pcf-py-0.5 wpm-pcf-pl-2 wpm-pcf-pr-1 wpm-pcf-text-[12px]">
              {nameOf(itemId)}
              <button
                type="button"
                onClick={() => onChange(value.filter((v) => v !== itemId))}
                aria-label={
                  /* translators: %s: item name */
                  __('Remove %s', 'wpmelon-product-customization-fields').replace('%s', nameOf(itemId))
                }
                className="wpm-pcf-flex wpm-pcf-cursor-pointer wpm-pcf-items-center wpm-pcf-rounded wpm-pcf-border-0 wpm-pcf-bg-transparent wpm-pcf-p-0.5 wpm-pcf-text-text-tertiary hover:wpm-pcf-text-text"
              >
                <X className="wpm-pcf-h-3 wpm-pcf-w-3" />
              </button>
            </span>
          ))}
          <input
            ref={inputRef}
            id={id}
            type="search"
            role="combobox"
            aria-expanded={open && options.length > 0}
            aria-controls={`${id}-list`}
            aria-activedescendant={open && options[active] ? `${id}-opt-${options[active].id}` : undefined}
            autoComplete="off"
            value={search}
            placeholder={value.length ? '' : placeholder}
            onChange={(e) => {
              setSearch(e.target.value);
              setActive(0);
              setOpen(true);
            }}
            onFocus={() => setOpen(true)}
            onBlur={() => window.setTimeout(() => setOpen(false), 150)}
            onKeyDown={(e) => {
              if (e.key === 'ArrowDown') {
                e.preventDefault();
                setActive((a) => Math.min(a + 1, options.length - 1));
              } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                setActive((a) => Math.max(a - 1, 0));
              } else if (e.key === 'Enter' && options[active]) {
                e.preventDefault();
                add(options[active].id);
              } else if (e.key === 'Escape') {
                setOpen(false);
              } else if (e.key === 'Backspace' && search === '' && value.length) {
                onChange(value.slice(0, -1));
              }
            }}
            className="!wpm-pcf-min-h-0 wpm-pcf-min-w-[140px] wpm-pcf-flex-1 !wpm-pcf-border-0 !wpm-pcf-p-1 !wpm-pcf-shadow-none"
          />
        </div>
        {open && (
          <ul
            id={`${id}-list`}
            role="listbox"
            className="wpm-pcf-absolute wpm-pcf-left-0 wpm-pcf-right-0 wpm-pcf-top-full wpm-pcf-z-20 wpm-pcf-m-0 wpm-pcf-mt-1 wpm-pcf-max-h-60 wpm-pcf-list-none wpm-pcf-overflow-auto wpm-pcf-rounded-md wpm-pcf-border wpm-pcf-border-border wpm-pcf-bg-surface wpm-pcf-p-1 wpm-pcf-shadow-popover"
          >
            {results.isLoading && (
              <li className="wpm-pcf-m-0 wpm-pcf-px-2 wpm-pcf-py-1.5 wpm-pcf-text-[12px] wpm-pcf-text-text-tertiary">{__('Searching…', 'wpmelon-product-customization-fields')}</li>
            )}
            {!results.isLoading && options.length === 0 && (
              <li className="wpm-pcf-m-0 wpm-pcf-px-2 wpm-pcf-py-1.5 wpm-pcf-text-[12px] wpm-pcf-text-text-tertiary">{__('No matches', 'wpmelon-product-customization-fields')}</li>
            )}
            {options.map((item, index) => (
              <li
                key={item.id}
                id={`${id}-opt-${item.id}`}
                role="option"
                aria-selected={index === active}
                onMouseDown={(e) => {
                  e.preventDefault();
                  add(item.id);
                }}
                onMouseEnter={() => setActive(index)}
                className={`wpm-pcf-m-0 wpm-pcf-cursor-pointer wpm-pcf-rounded wpm-pcf-px-2 wpm-pcf-py-1.5 wpm-pcf-text-[13px] ${
                  index === active ? 'wpm-pcf-bg-brand-50 wpm-pcf-text-brand-700' : ''
                }`}
              >
                {item.name}
                {item.sku && <span className="wpm-pcf-ml-2 wpm-pcf-text-[11px] wpm-pcf-text-text-tertiary">{item.sku}</span>}
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  );
}
