"use client"

import { Toaster as Sonner, type ToasterProps } from "sonner"
import { CircleCheckIcon, InfoIcon, TriangleAlertIcon, OctagonXIcon, Loader2Icon } from "lucide-react"

/**
 * Notification system. Toasts are announced through Sonner's aria-live region.
 * The public site is light-only, so the theme is fixed.
 */
const Toaster = (props: ToasterProps) => (
  <Sonner
    theme="light"
    position="bottom-right"
    className="toaster group"
    icons={{
      success: <CircleCheckIcon className="size-4 text-success" aria-hidden />,
      info: <InfoIcon className="size-4 text-info" aria-hidden />,
      warning: <TriangleAlertIcon className="size-4 text-warning" aria-hidden />,
      error: <OctagonXIcon className="size-4 text-error" aria-hidden />,
      loading: <Loader2Icon className="size-4 animate-spin" aria-hidden />,
    }}
    style={
      {
        "--normal-bg": "var(--popover)",
        "--normal-text": "var(--popover-foreground)",
        "--normal-border": "var(--border)",
        "--border-radius": "var(--radius)",
      } as React.CSSProperties
    }
    {...props}
  />
)

export { Toaster }
