import * as React from "react"
import * as DropdownMenuPrimitive from "@radix-ui/react-dropdown-menu"
import { Check, ChevronRight, Circle } from "lucide-react"

import { cn } from "@/utils/cn"
import { getPortalContainer } from "@/utils/portal-container"

const DropdownMenu = DropdownMenuPrimitive.Root

const DropdownMenuTrigger = DropdownMenuPrimitive.Trigger

const DropdownMenuGroup = DropdownMenuPrimitive.Group

const DropdownMenuPortal = DropdownMenuPrimitive.Portal

const DropdownMenuSub = DropdownMenuPrimitive.Sub

const DropdownMenuRadioGroup = DropdownMenuPrimitive.RadioGroup

const DropdownMenuSubTrigger = React.forwardRef<
  React.ElementRef<typeof DropdownMenuPrimitive.SubTrigger>,
  React.ComponentPropsWithoutRef<typeof DropdownMenuPrimitive.SubTrigger> & {
    inset?: boolean
  }
>(({ className, inset, children, ...props }, ref) => (
  <DropdownMenuPrimitive.SubTrigger
    ref={ref}
    className={cn(
      "wpm-pcf-flex wpm-pcf-cursor-default wpm-pcf-select-none wpm-pcf-items-center wpm-pcf-gap-2 wpm-pcf-rounded-sm wpm-pcf-px-2 wpm-pcf-py-1.5 wpm-pcf-text-sm wpm-pcf-outline-none focus:wpm-pcf-bg-brand-50 data-[state=open]:wpm-pcf-bg-brand-50 [&_svg]:wpm-pcf-pointer-events-none [&_svg]:wpm-pcf-size-4 [&_svg]:wpm-pcf-shrink-0",
      inset && "wpm-pcf-pl-8",
      className
    )}
    {...props}
  >
    {children}
    <ChevronRight className="wpm-pcf-ml-auto" />
  </DropdownMenuPrimitive.SubTrigger>
))
DropdownMenuSubTrigger.displayName =
  DropdownMenuPrimitive.SubTrigger.displayName

const DropdownMenuSubContent = React.forwardRef<
  React.ElementRef<typeof DropdownMenuPrimitive.SubContent>,
  React.ComponentPropsWithoutRef<typeof DropdownMenuPrimitive.SubContent>
>(({ className, ...props }, ref) => (
  <DropdownMenuPrimitive.SubContent
    ref={ref}
    className={cn(
      "wpm-pcf-z-[100000] wpm-pcf-min-w-[8rem] wpm-pcf-overflow-hidden wpm-pcf-rounded-lg wpm-pcf-border wpm-pcf-border-border wpm-pcf-bg-surface wpm-pcf-p-1 wpm-pcf-text-text wpm-pcf-shadow-popover data-[state=open]:wpm-pcf-animate-in data-[state=closed]:wpm-pcf-animate-out data-[state=closed]:wpm-pcf-fade-out-0 data-[state=open]:wpm-pcf-fade-in-0 data-[state=closed]:wpm-pcf-zoom-out-95 data-[state=open]:wpm-pcf-zoom-in-95 data-[side=bottom]:wpm-pcf-slide-in-from-top-2 data-[side=left]:wpm-pcf-slide-in-from-right-2 data-[side=right]:wpm-pcf-slide-in-from-left-2 data-[side=top]:wpm-pcf-slide-in-from-bottom-2 wpm-pcf-origin-[--radix-dropdown-menu-content-transform-origin]",
      className
    )}
    {...props}
  />
))
DropdownMenuSubContent.displayName =
  DropdownMenuPrimitive.SubContent.displayName

const DropdownMenuContent = React.forwardRef<
  React.ElementRef<typeof DropdownMenuPrimitive.Content>,
  React.ComponentPropsWithoutRef<typeof DropdownMenuPrimitive.Content>
>(({ className, sideOffset = 4, ...props }, ref) => (
  <DropdownMenuPrimitive.Portal container={getPortalContainer()}>
    <DropdownMenuPrimitive.Content
      ref={ref}
      sideOffset={sideOffset}
      className={cn(
        "wpm-pcf-z-[100000] wpm-pcf-max-h-[var(--radix-dropdown-menu-content-available-height)] wpm-pcf-min-w-[8rem] wpm-pcf-overflow-y-auto wpm-pcf-overflow-x-hidden wpm-pcf-rounded-lg wpm-pcf-border wpm-pcf-border-border wpm-pcf-bg-surface wpm-pcf-p-1 wpm-pcf-text-text wpm-pcf-shadow-popover data-[state=open]:wpm-pcf-animate-in data-[state=closed]:wpm-pcf-animate-out data-[state=closed]:wpm-pcf-fade-out-0 data-[state=open]:wpm-pcf-fade-in-0 data-[state=closed]:wpm-pcf-zoom-out-95 data-[state=open]:wpm-pcf-zoom-in-95 data-[side=bottom]:wpm-pcf-slide-in-from-top-2 data-[side=left]:wpm-pcf-slide-in-from-right-2 data-[side=right]:wpm-pcf-slide-in-from-left-2 data-[side=top]:wpm-pcf-slide-in-from-bottom-2 wpm-pcf-origin-[--radix-dropdown-menu-content-transform-origin]",
        className
      )}
      {...props}
    />
  </DropdownMenuPrimitive.Portal>
))
DropdownMenuContent.displayName = DropdownMenuPrimitive.Content.displayName

const DropdownMenuItem = React.forwardRef<
  React.ElementRef<typeof DropdownMenuPrimitive.Item>,
  React.ComponentPropsWithoutRef<typeof DropdownMenuPrimitive.Item> & {
    inset?: boolean
  }
>(({ className, inset, ...props }, ref) => (
  <DropdownMenuPrimitive.Item
    ref={ref}
    className={cn(
      "wpm-pcf-relative wpm-pcf-flex wpm-pcf-cursor-default wpm-pcf-select-none wpm-pcf-items-center wpm-pcf-gap-2 wpm-pcf-rounded-sm wpm-pcf-px-2 wpm-pcf-py-1.5 wpm-pcf-text-sm wpm-pcf-outline-none wpm-pcf-transition-colors focus:wpm-pcf-bg-brand-50 focus:wpm-pcf-text-text data-[disabled]:wpm-pcf-pointer-events-none data-[disabled]:wpm-pcf-opacity-50 [&_svg]:wpm-pcf-pointer-events-none [&_svg]:wpm-pcf-size-4 [&_svg]:wpm-pcf-shrink-0",
      inset && "wpm-pcf-pl-8",
      className
    )}
    {...props}
  />
))
DropdownMenuItem.displayName = DropdownMenuPrimitive.Item.displayName

const DropdownMenuCheckboxItem = React.forwardRef<
  React.ElementRef<typeof DropdownMenuPrimitive.CheckboxItem>,
  React.ComponentPropsWithoutRef<typeof DropdownMenuPrimitive.CheckboxItem>
>(({ className, children, checked, ...props }, ref) => (
  <DropdownMenuPrimitive.CheckboxItem
    ref={ref}
    className={cn(
      "wpm-pcf-relative wpm-pcf-flex wpm-pcf-cursor-default wpm-pcf-select-none wpm-pcf-items-center wpm-pcf-rounded-sm wpm-pcf-py-1.5 wpm-pcf-pl-8 wpm-pcf-pr-2 wpm-pcf-text-sm wpm-pcf-outline-none wpm-pcf-transition-colors focus:wpm-pcf-bg-brand-50 focus:wpm-pcf-text-text data-[disabled]:wpm-pcf-pointer-events-none data-[disabled]:wpm-pcf-opacity-50",
      className
    )}
    checked={checked}
    {...props}
  >
    <span className="wpm-pcf-absolute wpm-pcf-left-2 wpm-pcf-flex wpm-pcf-h-3.5 wpm-pcf-w-3.5 wpm-pcf-items-center wpm-pcf-justify-center">
      <DropdownMenuPrimitive.ItemIndicator>
        <Check className="wpm-pcf-h-4 wpm-pcf-w-4" />
      </DropdownMenuPrimitive.ItemIndicator>
    </span>
    {children}
  </DropdownMenuPrimitive.CheckboxItem>
))
DropdownMenuCheckboxItem.displayName =
  DropdownMenuPrimitive.CheckboxItem.displayName

const DropdownMenuRadioItem = React.forwardRef<
  React.ElementRef<typeof DropdownMenuPrimitive.RadioItem>,
  React.ComponentPropsWithoutRef<typeof DropdownMenuPrimitive.RadioItem>
>(({ className, children, ...props }, ref) => (
  <DropdownMenuPrimitive.RadioItem
    ref={ref}
    className={cn(
      "wpm-pcf-relative wpm-pcf-flex wpm-pcf-cursor-default wpm-pcf-select-none wpm-pcf-items-center wpm-pcf-rounded-sm wpm-pcf-py-1.5 wpm-pcf-pl-8 wpm-pcf-pr-2 wpm-pcf-text-sm wpm-pcf-outline-none wpm-pcf-transition-colors focus:wpm-pcf-bg-brand-50 focus:wpm-pcf-text-text data-[disabled]:wpm-pcf-pointer-events-none data-[disabled]:wpm-pcf-opacity-50",
      className
    )}
    {...props}
  >
    <span className="wpm-pcf-absolute wpm-pcf-left-2 wpm-pcf-flex wpm-pcf-h-3.5 wpm-pcf-w-3.5 wpm-pcf-items-center wpm-pcf-justify-center">
      <DropdownMenuPrimitive.ItemIndicator>
        <Circle className="wpm-pcf-h-2 wpm-pcf-w-2 wpm-pcf-fill-current" />
      </DropdownMenuPrimitive.ItemIndicator>
    </span>
    {children}
  </DropdownMenuPrimitive.RadioItem>
))
DropdownMenuRadioItem.displayName = DropdownMenuPrimitive.RadioItem.displayName

const DropdownMenuLabel = React.forwardRef<
  React.ElementRef<typeof DropdownMenuPrimitive.Label>,
  React.ComponentPropsWithoutRef<typeof DropdownMenuPrimitive.Label> & {
    inset?: boolean
  }
>(({ className, inset, ...props }, ref) => (
  <DropdownMenuPrimitive.Label
    ref={ref}
    className={cn(
      "wpm-pcf-px-2 wpm-pcf-py-1.5 wpm-pcf-text-sm wpm-pcf-font-semibold",
      inset && "wpm-pcf-pl-8",
      className
    )}
    {...props}
  />
))
DropdownMenuLabel.displayName = DropdownMenuPrimitive.Label.displayName

const DropdownMenuSeparator = React.forwardRef<
  React.ElementRef<typeof DropdownMenuPrimitive.Separator>,
  React.ComponentPropsWithoutRef<typeof DropdownMenuPrimitive.Separator>
>(({ className, ...props }, ref) => (
  <DropdownMenuPrimitive.Separator
    ref={ref}
    className={cn("wpm-pcf--mx-1 wpm-pcf-my-1 wpm-pcf-h-px wpm-pcf-bg-border-subtle", className)}
    {...props}
  />
))
DropdownMenuSeparator.displayName = DropdownMenuPrimitive.Separator.displayName

const DropdownMenuShortcut = ({
  className,
  ...props
}: React.HTMLAttributes<HTMLSpanElement>) => {
  return (
    <span
      className={cn("wpm-pcf-ml-auto wpm-pcf-text-xs wpm-pcf-tracking-widest wpm-pcf-opacity-60", className)}
      {...props}
    />
  )
}
DropdownMenuShortcut.displayName = "DropdownMenuShortcut"

export {
  DropdownMenu,
  DropdownMenuTrigger,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuCheckboxItem,
  DropdownMenuRadioItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuShortcut,
  DropdownMenuGroup,
  DropdownMenuPortal,
  DropdownMenuSub,
  DropdownMenuSubContent,
  DropdownMenuSubTrigger,
  DropdownMenuRadioGroup,
}
