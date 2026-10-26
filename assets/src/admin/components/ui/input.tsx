import * as React from "react"

import { cn } from "@/utils/cn"

const Input = React.forwardRef<HTMLInputElement, React.ComponentProps<"input">>(
  ({ className, type, ...props }, ref) => {
    return (
      <input
        type={type}
        className={cn(
          "wpm-pcf-flex wpm-pcf-h-10 wpm-pcf-w-full wpm-pcf-rounded wpm-pcf-border wpm-pcf-border-border wpm-pcf-bg-surface wpm-pcf-px-3 wpm-pcf-py-2 wpm-pcf-text-base wpm-pcf-text-text wpm-pcf-ring-offset-[rgb(var(--wpm-pcf-ring-offset))] file:wpm-pcf-border-0 file:wpm-pcf-bg-transparent file:wpm-pcf-text-sm file:wpm-pcf-font-medium file:wpm-pcf-text-text placeholder:wpm-pcf-text-text-tertiary focus-visible:wpm-pcf-outline-none focus-visible:wpm-pcf-ring-2 focus-visible:wpm-pcf-ring-brand-500 focus-visible:wpm-pcf-ring-offset-2 disabled:wpm-pcf-cursor-not-allowed disabled:wpm-pcf-opacity-50 md:wpm-pcf-text-sm",
          className
        )}
        ref={ref}
        {...props}
      />
    )
  }
)
Input.displayName = "Input"

export { Input }
