import * as React from "react"
import * as SwitchPrimitives from "@radix-ui/react-switch"

import { cn } from "@/utils/cn"

const Switch = React.forwardRef<
  React.ElementRef<typeof SwitchPrimitives.Root>,
  React.ComponentPropsWithoutRef<typeof SwitchPrimitives.Root>
>(({ className, ...props }, ref) => (
  <SwitchPrimitives.Root
    className={cn(
      "wpm-pcf-peer wpm-pcf-inline-flex wpm-pcf-h-5 wpm-pcf-w-9 wpm-pcf-shrink-0 wpm-pcf-cursor-pointer wpm-pcf-items-center wpm-pcf-rounded-full wpm-pcf-border-2 wpm-pcf-border-transparent wpm-pcf-p-0 wpm-pcf-transition-colors focus-visible:wpm-pcf-outline-none focus-visible:wpm-pcf-ring-2 focus-visible:wpm-pcf-ring-brand-500 focus-visible:wpm-pcf-ring-offset-2 focus-visible:wpm-pcf-ring-offset-[rgb(var(--wpm-pcf-ring-offset))] disabled:wpm-pcf-cursor-not-allowed disabled:wpm-pcf-opacity-50 data-[state=checked]:wpm-pcf-bg-brand-600 data-[state=unchecked]:wpm-pcf-bg-border-strong",
      className
    )}
    {...props}
    ref={ref}
  >
    <SwitchPrimitives.Thumb
      className={cn(
        "wpm-pcf-pointer-events-none wpm-pcf-block wpm-pcf-h-4 wpm-pcf-w-4 wpm-pcf-rounded-full wpm-pcf-bg-white wpm-pcf-shadow-sm wpm-pcf-ring-0 wpm-pcf-translate-y-0 wpm-pcf-transition-transform data-[state=checked]:wpm-pcf-translate-x-4 data-[state=unchecked]:wpm-pcf-translate-x-0"
      )}
    />
  </SwitchPrimitives.Root>
))
Switch.displayName = SwitchPrimitives.Root.displayName

export { Switch }
