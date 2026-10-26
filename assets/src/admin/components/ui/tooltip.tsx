import * as React from 'react'
import * as TooltipPrimitive from '@radix-ui/react-tooltip'

import { cn } from '@/utils/cn'
import { getPortalContainer } from '@/utils/portal-container'

const TooltipProvider = TooltipPrimitive.Provider

const Tooltip = TooltipPrimitive.Root

const TooltipTrigger = TooltipPrimitive.Trigger

const TooltipContent = React.forwardRef<
  React.ElementRef<typeof TooltipPrimitive.Content>,
  React.ComponentPropsWithoutRef<typeof TooltipPrimitive.Content>
>(({ className, sideOffset = 4, ...props }, ref) => (
  <TooltipPrimitive.Portal container={getPortalContainer()}>
    <TooltipPrimitive.Content
      ref={ref}
      sideOffset={sideOffset}
      className={cn(
        "wpm-pcf-z-[100000] wpm-pcf-overflow-hidden wpm-pcf-rounded-md wpm-pcf-border wpm-pcf-border-border wpm-pcf-bg-surface wpm-pcf-px-3 wpm-pcf-py-1.5 wpm-pcf-text-[12px] wpm-pcf-text-text wpm-pcf-shadow-popover wpm-pcf-animate-in wpm-pcf-fade-in-0 wpm-pcf-zoom-in-95 data-[state=closed]:wpm-pcf-animate-out data-[state=closed]:wpm-pcf-fade-out-0 data-[state=closed]:wpm-pcf-zoom-out-95 data-[side=bottom]:wpm-pcf-slide-in-from-top-2 data-[side=left]:wpm-pcf-slide-in-from-right-2 data-[side=right]:wpm-pcf-slide-in-from-left-2 data-[side=top]:wpm-pcf-slide-in-from-bottom-2",
        className
      )}
      {...props}
    />
  </TooltipPrimitive.Portal>
))
TooltipContent.displayName = TooltipPrimitive.Content.displayName

export { Tooltip, TooltipTrigger, TooltipContent, TooltipProvider }
