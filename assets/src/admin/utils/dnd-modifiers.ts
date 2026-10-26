import type { Modifier } from '@dnd-kit/core';

/** Keeps dragged rows on the vertical axis (avoids @dnd-kit/modifiers for one function). */
export const restrictToVerticalAxis: Modifier = ({ transform }) => ({ ...transform, x: 0 });
