import { type ClassValue, clsx } from 'clsx';
import { extendTailwindMerge } from 'tailwind-merge';

// tailwind-merge must know the `wpm-pcf-` prefix (tailwind.config.ts) to see
// that e.g. `wpm-pcf-w-full` and `wpm-pcf-w-40` conflict. Without it, both classes
// survive and the one Tailwind emits later in the stylesheet wins regardless
// of the order a caller passed them — so a primitive's default (Input's
// `wpm-pcf-w-full`) silently beat every width utility passed via className.
const twMerge = extendTailwindMerge({ prefix: 'wpm-pcf-' });

export function cn(...inputs: ClassValue[]) {
  return twMerge(clsx(inputs));
}
