"use client"

import * as React from "react"
import * as CheckboxPrimitive from "@radix-ui/react-checkbox"
import { Check, Minus } from "lucide-react"

import { cn } from "@/utils/cn"

const Checkbox = React.forwardRef<
  React.ElementRef<typeof CheckboxPrimitive.Root>,
  React.ComponentPropsWithoutRef<typeof CheckboxPrimitive.Root>
>(({ className, checked, ...props }, ref) => (
  <CheckboxPrimitive.Root
    ref={ref}
    checked={checked}
    className={cn(
      "wpm-pcf-grid wpm-pcf-place-content-center wpm-pcf-peer wpm-pcf-h-4 wpm-pcf-w-4 wpm-pcf-shrink-0 wpm-pcf-rounded-sm wpm-pcf-bg-transparent wpm-pcf-border wpm-pcf-border-border-strong wpm-pcf-ring-offset-[rgb(var(--wpm-pcf-ring-offset))] focus-visible:wpm-pcf-outline-none focus-visible:wpm-pcf-ring-2 focus-visible:wpm-pcf-ring-brand-500 focus-visible:wpm-pcf-ring-offset-2 disabled:wpm-pcf-cursor-not-allowed disabled:wpm-pcf-opacity-50 data-[state=checked]:wpm-pcf-bg-brand-600 data-[state=checked]:wpm-pcf-text-white data-[state=checked]:wpm-pcf-border-brand-600 data-[state=indeterminate]:wpm-pcf-bg-brand-600 data-[state=indeterminate]:wpm-pcf-text-white data-[state=indeterminate]:wpm-pcf-border-brand-600",
      className
    )}
    {...props}
  >
    <CheckboxPrimitive.Indicator
      className={cn("wpm-pcf-grid wpm-pcf-place-content-center wpm-pcf-text-current")}
    >
      {checked === 'indeterminate' ? (
        <Minus className="wpm-pcf-h-4 wpm-pcf-w-4" />
      ) : (
        <Check className="wpm-pcf-h-4 wpm-pcf-w-4" />
      )}
    </CheckboxPrimitive.Indicator>
  </CheckboxPrimitive.Root>
))
Checkbox.displayName = CheckboxPrimitive.Root.displayName

export { Checkbox }
