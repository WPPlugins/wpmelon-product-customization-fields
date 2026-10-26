import * as React from "react"
import * as DialogPrimitive from "@radix-ui/react-dialog"
import { X } from "lucide-react"

import { cn } from "@/utils/cn"
import { getPortalContainer } from "@/utils/portal-container"

const Dialog = DialogPrimitive.Root

const DialogTrigger = DialogPrimitive.Trigger

const DialogPortal = DialogPrimitive.Portal

const DialogClose = DialogPrimitive.Close

const DialogOverlay = React.forwardRef<
  React.ElementRef<typeof DialogPrimitive.Overlay>,
  React.ComponentPropsWithoutRef<typeof DialogPrimitive.Overlay>
>(({ className, ...props }, ref) => (
  <DialogPrimitive.Overlay
    ref={ref}
    className={cn(
      "wpm-pcf-fixed wpm-pcf-inset-0 wpm-pcf-z-[100000] wpm-pcf-bg-black/60 data-[state=open]:wpm-pcf-animate-in data-[state=closed]:wpm-pcf-animate-out data-[state=closed]:wpm-pcf-fade-out-0 data-[state=open]:wpm-pcf-fade-in-0",
      className
    )}
    {...props}
  />
))
DialogOverlay.displayName = DialogPrimitive.Overlay.displayName

const DialogContent = React.forwardRef<
  React.ElementRef<typeof DialogPrimitive.Content>,
  React.ComponentPropsWithoutRef<typeof DialogPrimitive.Content>
>(({ className, children, ...props }, ref) => (
  <DialogPortal container={getPortalContainer()}>
    <DialogOverlay />
    <DialogPrimitive.Content
      ref={ref}
      className={cn(
        "wpm-pcf-fixed wpm-pcf-left-[50%] wpm-pcf-top-[50%] wpm-pcf-z-[100000] wpm-pcf-grid wpm-pcf-w-full wpm-pcf-max-w-lg wpm-pcf-max-h-[calc(100vh-48px)] wpm-pcf-overflow-y-auto wpm-pcf-dialog-centered wpm-pcf-gap-4 wpm-pcf-border wpm-pcf-border-border wpm-pcf-bg-surface wpm-pcf-p-6 wpm-pcf-shadow-lg wpm-pcf-duration-200 data-[state=open]:wpm-pcf-animate-in data-[state=closed]:wpm-pcf-animate-out data-[state=closed]:wpm-pcf-fade-out-0 data-[state=open]:wpm-pcf-fade-in-0 data-[state=closed]:wpm-pcf-zoom-out-95 data-[state=open]:wpm-pcf-zoom-in-95 data-[state=closed]:wpm-pcf-slide-out-to-left-1/2 data-[state=closed]:wpm-pcf-slide-out-to-top-[48%] data-[state=open]:wpm-pcf-slide-in-from-left-1/2 data-[state=open]:wpm-pcf-slide-in-from-top-[48%] wpm-pcf-rounded-xl",
        className
      )}
      {...props}
    >
      {children}
      <DialogPrimitive.Close className="wpm-pcf-absolute wpm-pcf-right-4 wpm-pcf-top-4 wpm-pcf-rounded-sm wpm-pcf-opacity-70 wpm-pcf-ring-offset-[rgb(var(--wpm-pcf-ring-offset))] wpm-pcf-transition-opacity hover:wpm-pcf-opacity-100 focus:wpm-pcf-outline-none focus:wpm-pcf-ring-2 focus:wpm-pcf-ring-brand-500 focus:wpm-pcf-ring-offset-2 disabled:wpm-pcf-pointer-events-none data-[state=open]:wpm-pcf-bg-surface-subtle data-[state=open]:wpm-pcf-text-text-secondary">
        <X className="wpm-pcf-h-4 wpm-pcf-w-4" />
        <span className="wpm-pcf-sr-only">Close</span>
      </DialogPrimitive.Close>
    </DialogPrimitive.Content>
  </DialogPortal>
))
DialogContent.displayName = DialogPrimitive.Content.displayName

const DialogHeader = ({
  className,
  ...props
}: React.HTMLAttributes<HTMLDivElement>) => (
  <div
    className={cn(
      "wpm-pcf-flex wpm-pcf-flex-col wpm-pcf-space-y-1.5 wpm-pcf-text-center sm:wpm-pcf-text-left",
      className
    )}
    {...props}
  />
)
DialogHeader.displayName = "DialogHeader"

const DialogFooter = ({
  className,
  ...props
}: React.HTMLAttributes<HTMLDivElement>) => (
  <div
    className={cn(
      "wpm-pcf-flex wpm-pcf-flex-col-reverse sm:wpm-pcf-flex-row sm:wpm-pcf-justify-end sm:wpm-pcf-space-x-2",
      className
    )}
    {...props}
  />
)
DialogFooter.displayName = "DialogFooter"

const DialogTitle = React.forwardRef<
  React.ElementRef<typeof DialogPrimitive.Title>,
  React.ComponentPropsWithoutRef<typeof DialogPrimitive.Title>
>(({ className, ...props }, ref) => (
  <DialogPrimitive.Title
    ref={ref}
    className={cn(
      "wpm-pcf-text-lg wpm-pcf-font-semibold wpm-pcf-leading-none wpm-pcf-tracking-tight wpm-pcf-text-text",
      className
    )}
    {...props}
  />
))
DialogTitle.displayName = DialogPrimitive.Title.displayName

const DialogDescription = React.forwardRef<
  React.ElementRef<typeof DialogPrimitive.Description>,
  React.ComponentPropsWithoutRef<typeof DialogPrimitive.Description>
>(({ className, ...props }, ref) => (
  <DialogPrimitive.Description
    ref={ref}
    className={cn("wpm-pcf-text-sm wpm-pcf-text-text-secondary", className)}
    {...props}
  />
))
DialogDescription.displayName = DialogPrimitive.Description.displayName

export {
  Dialog,
  DialogPortal,
  DialogOverlay,
  DialogClose,
  DialogTrigger,
  DialogContent,
  DialogHeader,
  DialogFooter,
  DialogTitle,
  DialogDescription,
}
