"use client"

import * as React from "react"
import * as AlertDialogPrimitive from "@radix-ui/react-alert-dialog"

import { cn } from "@/utils/cn"
import { buttonVariants } from "@/components/ui/button"
import { getPortalContainer } from "@/utils/portal-container"

const AlertDialog = AlertDialogPrimitive.Root

const AlertDialogTrigger = AlertDialogPrimitive.Trigger

const AlertDialogPortal = AlertDialogPrimitive.Portal

const AlertDialogOverlay = React.forwardRef<
  React.ElementRef<typeof AlertDialogPrimitive.Overlay>,
  React.ComponentPropsWithoutRef<typeof AlertDialogPrimitive.Overlay>
>(({ className, ...props }, ref) => (
  <AlertDialogPrimitive.Overlay
    className={cn(
      "wpm-pcf-fixed wpm-pcf-inset-0 wpm-pcf-z-[100000] wpm-pcf-bg-black/60 data-[state=open]:wpm-pcf-animate-in data-[state=closed]:wpm-pcf-animate-out data-[state=closed]:wpm-pcf-fade-out-0 data-[state=open]:wpm-pcf-fade-in-0",
      className
    )}
    {...props}
    ref={ref}
  />
))
AlertDialogOverlay.displayName = AlertDialogPrimitive.Overlay.displayName

const AlertDialogContent = React.forwardRef<
  React.ElementRef<typeof AlertDialogPrimitive.Content>,
  React.ComponentPropsWithoutRef<typeof AlertDialogPrimitive.Content>
>(({ className, ...props }, ref) => (
  <AlertDialogPortal container={getPortalContainer()}>
    <AlertDialogOverlay />
    <AlertDialogPrimitive.Content
      ref={ref}
      className={cn(
        "wpm-pcf-fixed wpm-pcf-left-[50%] wpm-pcf-top-[50%] wpm-pcf-z-[100000] wpm-pcf-grid wpm-pcf-w-full wpm-pcf-max-w-lg wpm-pcf-max-h-[calc(100vh-48px)] wpm-pcf-overflow-y-auto wpm-pcf-dialog-centered wpm-pcf-gap-4 wpm-pcf-border wpm-pcf-border-border wpm-pcf-bg-surface wpm-pcf-p-6 wpm-pcf-shadow-lg wpm-pcf-duration-200 data-[state=open]:wpm-pcf-animate-in data-[state=closed]:wpm-pcf-animate-out data-[state=closed]:wpm-pcf-fade-out-0 data-[state=open]:wpm-pcf-fade-in-0 data-[state=closed]:wpm-pcf-zoom-out-95 data-[state=open]:wpm-pcf-zoom-in-95 data-[state=closed]:wpm-pcf-slide-out-to-left-1/2 data-[state=closed]:wpm-pcf-slide-out-to-top-[48%] data-[state=open]:wpm-pcf-slide-in-from-left-1/2 data-[state=open]:wpm-pcf-slide-in-from-top-[48%] wpm-pcf-rounded-xl",
        className
      )}
      {...props}
    />
  </AlertDialogPortal>
))
AlertDialogContent.displayName = AlertDialogPrimitive.Content.displayName

const AlertDialogHeader = ({
  className,
  ...props
}: React.HTMLAttributes<HTMLDivElement>) => (
  <div
    className={cn(
      "wpm-pcf-flex wpm-pcf-flex-col wpm-pcf-space-y-2 wpm-pcf-text-center sm:wpm-pcf-text-left",
      className
    )}
    {...props}
  />
)
AlertDialogHeader.displayName = "AlertDialogHeader"

const AlertDialogFooter = ({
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
AlertDialogFooter.displayName = "AlertDialogFooter"

const AlertDialogTitle = React.forwardRef<
  React.ElementRef<typeof AlertDialogPrimitive.Title>,
  React.ComponentPropsWithoutRef<typeof AlertDialogPrimitive.Title>
>(({ className, ...props }, ref) => (
  <AlertDialogPrimitive.Title
    ref={ref}
    className={cn("wpm-pcf-text-lg wpm-pcf-font-semibold wpm-pcf-text-text", className)}
    {...props}
  />
))
AlertDialogTitle.displayName = AlertDialogPrimitive.Title.displayName

const AlertDialogDescription = React.forwardRef<
  React.ElementRef<typeof AlertDialogPrimitive.Description>,
  React.ComponentPropsWithoutRef<typeof AlertDialogPrimitive.Description>
>(({ className, ...props }, ref) => (
  <AlertDialogPrimitive.Description
    ref={ref}
    className={cn("wpm-pcf-text-sm wpm-pcf-text-text-secondary", className)}
    {...props}
  />
))
AlertDialogDescription.displayName =
  AlertDialogPrimitive.Description.displayName

const AlertDialogAction = React.forwardRef<
  React.ElementRef<typeof AlertDialogPrimitive.Action>,
  React.ComponentPropsWithoutRef<typeof AlertDialogPrimitive.Action>
>(({ className, ...props }, ref) => (
  <AlertDialogPrimitive.Action
    ref={ref}
    className={cn(buttonVariants(), className)}
    {...props}
  />
))
AlertDialogAction.displayName = AlertDialogPrimitive.Action.displayName

const AlertDialogCancel = React.forwardRef<
  React.ElementRef<typeof AlertDialogPrimitive.Cancel>,
  React.ComponentPropsWithoutRef<typeof AlertDialogPrimitive.Cancel>
>(({ className, ...props }, ref) => (
  <AlertDialogPrimitive.Cancel
    ref={ref}
    className={cn(
      buttonVariants({ variant: "outline" }),
      "wpm-pcf-mt-2 sm:wpm-pcf-mt-0",
      className
    )}
    {...props}
  />
))
AlertDialogCancel.displayName = AlertDialogPrimitive.Cancel.displayName

export {
  AlertDialog,
  AlertDialogPortal,
  AlertDialogOverlay,
  AlertDialogTrigger,
  AlertDialogContent,
  AlertDialogHeader,
  AlertDialogFooter,
  AlertDialogTitle,
  AlertDialogDescription,
  AlertDialogAction,
  AlertDialogCancel,
}
