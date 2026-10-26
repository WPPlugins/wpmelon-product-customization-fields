import type { ReactNode } from 'react';
import { useSortable } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { __ } from '@wordpress/i18n';

interface SortableItemProps {
  id: string;
  children: (handle: ReactNode) => ReactNode;
  className?: string;
}

/**
 * A sortable row. Children receive the drag handle to place where they like;
 * the handle works with pointer and keyboard (space to lift, arrows to move).
 */
export function SortableItem({ id, children, className }: SortableItemProps) {
  const { attributes, listeners, setNodeRef, setActivatorNodeRef, transform, transition, isDragging } =
    useSortable({ id });

  const handle = (
    <button
      type="button"
      ref={setActivatorNodeRef}
      {...attributes}
      {...listeners}
      aria-label={__('Drag to reorder', 'wpmelon-product-customization-fields')}
      className="wpm-pcf-flex wpm-pcf-h-7 wpm-pcf-w-6 wpm-pcf-flex-shrink-0 wpm-pcf-cursor-grab wpm-pcf-items-center wpm-pcf-justify-center wpm-pcf-rounded wpm-pcf-border-0 wpm-pcf-bg-transparent wpm-pcf-p-0 wpm-pcf-text-text-tertiary hover:wpm-pcf-bg-surface-muted hover:wpm-pcf-text-text-secondary"
      data-drag-handle
    >
      <svg width="12" height="16" viewBox="0 0 12 16" fill="currentColor" aria-hidden="true">
        <circle cx="3" cy="3" r="1.4" />
        <circle cx="9" cy="3" r="1.4" />
        <circle cx="3" cy="8" r="1.4" />
        <circle cx="9" cy="8" r="1.4" />
        <circle cx="3" cy="13" r="1.4" />
        <circle cx="9" cy="13" r="1.4" />
      </svg>
    </button>
  );

  return (
    <div
      ref={setNodeRef}
      style={{
        transform: CSS.Translate.toString(transform),
        transition,
        position: 'relative',
        zIndex: isDragging ? 10 : undefined,
      }}
      className={`${className ?? ''} ${isDragging ? 'wpm-pcf-shadow-lg' : ''}`}
    >
      {children(handle)}
    </div>
  );
}
