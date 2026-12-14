import { AlertTriangleIcon, CheckCircle2Icon, InfoIcon, XCircleIcon } from "lucide-react"
import * as React from "react"

import { Skeleton } from "@/components/ui/skeleton"
import { cn } from "@/lib/utils"

export type Tone = "success" | "warning" | "error" | "info"

const toneClasses: Record<Tone, string> = {
  success: "bg-success-surface text-success border-success",
  warning: "bg-warning-surface text-warning border-warning",
  error: "bg-error-surface text-error border-error",
  info: "bg-info-surface text-info border-info",
}

const toneIcons: Record<Tone, React.ComponentType<{ className?: string }>> = {
  success: CheckCircle2Icon,
  warning: AlertTriangleIcon,
  error: XCircleIcon,
  info: InfoIcon,
}

/**
 * Inline message for form results and page notices. Errors use role="alert" so they are
 * announced at once; other tones use role="status".
 */
export function Message({ tone = "info", title, children, className }: { tone?: Tone; title?: string; children?: React.ReactNode; className?: string }) {
  const Icon = toneIcons[tone]
  return (
    <div role={tone === "error" ? "alert" : "status"} className={cn("flex gap-3 border-l-4 px-4 py-3", toneClasses[tone], className)}>
      <Icon className="mt-0.5 size-5 shrink-0" aria-hidden />
      <div className="flex flex-col gap-1 type-small">
        {title ? <p className="font-semibold">{title}</p> : null}
        {children ? <div>{children}</div> : null}
      </div>
    </div>
  )
}

/** Status indicator. The colour is always paired with a text label, so meaning never depends on colour alone (WCAG 1.4.1). */
export function StatusIndicator({ tone, label }: { tone: Tone | "neutral"; label: string }) {
  const dot = { success: "bg-success", warning: "bg-warning", error: "bg-error", info: "bg-info", neutral: "bg-disabled" }[tone]
  return (
    <span className="inline-flex items-center gap-2 type-small">
      <span className={cn("size-2.5 rounded-full", dot)} aria-hidden />
      {label}
    </span>
  )
}

/** Loading skeleton for card-style content. Hidden from assistive technology, with an sr-only status message. */
export function LoadingSkeleton({ lines = 3, label = "Loading content" }: { lines?: number; label?: string }) {
  return (
    <div role="status" className="flex flex-col gap-3">
      <span className="sr-only">{label}</span>
      <Skeleton className="h-6 w-2/3 rounded-sm" aria-hidden />
      {Array.from({ length: lines }, (_, i) => (
        <Skeleton key={i} className={cn("h-4 rounded-sm", i === lines - 1 ? "w-1/2" : "w-full")} aria-hidden />
      ))}
    </div>
  )
}
