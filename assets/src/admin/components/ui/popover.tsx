import * as React from "react"
import * as PopoverPrimitive from "@radix-ui/react-popover"

import { cn } from "@/utils/cn"
import { getPortalContainer } from "@/utils/portal-container"

const Popover = PopoverPrimitive.Root

const PopoverTrigger = PopoverPrimitive.Trigger
const PopoverAnchor = PopoverPrimitive.Anchor

const PopoverContent = React.forwardRef<
  React.ElementRef<typeof PopoverPrimitive.Content>,
  React.ComponentPropsWithoutRef<typeof PopoverPrimitive.Content>
>(({ className, align = "center", sideOffset = 4, ...props }, ref) => (
  <PopoverPrimitive.Portal container={getPortalContainer()}>
    <PopoverPrimitive.Content
      ref={ref}
      align={align}
      sideOffset={sideOffset}
      className={cn(
        // wpm-pcf-box-border: @tailwind base is omitted, so without it padding/border
        // land outside the max-height and the popover still overflows the viewport.
        "wpm-pcf-z-[100000] wpm-pcf-w-72 wpm-pcf-box-border wpm-pcf-max-h-[var(--radix-popover-content-available-height)] wpm-pcf-overflow-y-auto wpm-pcf-rounded-lg wpm-pcf-border wpm-pcf-border-border wpm-pcf-bg-surface wpm-pcf-p-4 wpm-pcf-text-text wpm-pcf-shadow-popover wpm-pcf-outline-none data-[state=open]:wpm-pcf-animate-in data-[state=closed]:wpm-pcf-animate-out data-[state=closed]:wpm-pcf-fade-out-0 data-[state=open]:wpm-pcf-fade-in-0 data-[state=closed]:wpm-pcf-zoom-out-95 data-[state=open]:wpm-pcf-zoom-in-95 data-[side=bottom]:wpm-pcf-slide-in-from-top-2 data-[side=left]:wpm-pcf-slide-in-from-right-2 data-[side=right]:wpm-pcf-slide-in-from-left-2 data-[side=top]:wpm-pcf-slide-in-from-bottom-2 wpm-pcf-origin-[--radix-popover-content-transform-origin]",
        className
      )}
      {...props}
    />
  </PopoverPrimitive.Portal>
))
PopoverContent.displayName = PopoverPrimitive.Content.displayName

export { Popover, PopoverTrigger, PopoverAnchor, PopoverContent }
