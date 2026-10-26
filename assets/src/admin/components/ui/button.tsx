import * as React from "react"
import { Slot } from "@radix-ui/react-slot"
import { cva, type VariantProps } from "class-variance-authority"

import { cn } from "@/utils/cn"

const buttonVariants = cva(
  "wpm-pcf-inline-flex wpm-pcf-items-center wpm-pcf-justify-center wpm-pcf-gap-2 wpm-pcf-whitespace-nowrap wpm-pcf-rounded wpm-pcf-text-sm wpm-pcf-font-medium wpm-pcf-ring-offset-[rgb(var(--wpm-pcf-ring-offset))] wpm-pcf-transition-colors focus-visible:wpm-pcf-outline-none focus-visible:wpm-pcf-ring-2 focus-visible:wpm-pcf-ring-brand-500 focus-visible:wpm-pcf-ring-offset-2 disabled:wpm-pcf-pointer-events-none disabled:wpm-pcf-opacity-50 [&_svg]:wpm-pcf-pointer-events-none [&_svg]:wpm-pcf-size-4 [&_svg]:wpm-pcf-shrink-0",
  {
    variants: {
      variant: {
        default: "wpm-pcf-bg-brand-600 wpm-pcf-text-white hover:wpm-pcf-bg-brand-700",
        destructive:
          "wpm-pcf-bg-error wpm-pcf-text-white hover:wpm-pcf-bg-error-dark",
        outline:
          "wpm-pcf-border wpm-pcf-border-border wpm-pcf-bg-surface wpm-pcf-text-text-secondary hover:wpm-pcf-bg-surface-subtle hover:wpm-pcf-text-text",
        secondary:
          "wpm-pcf-bg-surface-muted wpm-pcf-text-text hover:wpm-pcf-bg-surface-muted/80",
        ghost: "wpm-pcf-text-text-secondary hover:wpm-pcf-bg-surface-subtle hover:wpm-pcf-text-text",
        link: "wpm-pcf-text-brand-600 wpm-pcf-underline-offset-4 hover:wpm-pcf-underline",
      },
      size: {
        default: "wpm-pcf-h-10 wpm-pcf-px-4 wpm-pcf-py-2",
        sm: "wpm-pcf-h-9 wpm-pcf-rounded wpm-pcf-px-3",
        xs: "wpm-pcf-h-7 wpm-pcf-rounded wpm-pcf-px-2 wpm-pcf-text-xs",
        lg: "wpm-pcf-h-11 wpm-pcf-rounded-md wpm-pcf-px-8",
        icon: "wpm-pcf-h-10 wpm-pcf-w-10",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  }
)

export interface ButtonProps
  extends React.ButtonHTMLAttributes<HTMLButtonElement>,
    VariantProps<typeof buttonVariants> {
  asChild?: boolean
}

const Button = React.forwardRef<HTMLButtonElement, ButtonProps>(
  ({ className, variant, size, asChild = false, ...props }, ref) => {
    const Comp = asChild ? Slot : "button"
    return (
      <Comp
        className={cn(buttonVariants({ variant, size, className }))}
        ref={ref}
        {...props}
      />
    )
  }
)
Button.displayName = "Button"

export { Button, buttonVariants }
