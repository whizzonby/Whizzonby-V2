import * as React from "react"

import { cn } from "@/lib/utils"

/**
 * Layout primitives. They are server components with no client JavaScript.
 *
 *  Container      - horizontal gutters and maximum content width
 *  Section        - vertical rhythm plus surface (white / warm / navy), so sections can alternate
 *  Stack          - vertical spacing between children
 *  Grid           - responsive column grid
 *  SectionHeading - eyebrow, heading and intro, with heading level set by the caller
 *  Divider        - restrained horizontal rule
 */

type DivProps = React.ComponentProps<"div">

export function Container({ className, size = "content", ...props }: DivProps & { size?: "content" | "prose" | "wide" }) {
  return (
    <div
      className={cn(
        "mx-auto w-full px-5 sm:px-8 lg:px-10",
        size === "content" && "max-w-(--container-content)",
        size === "prose" && "max-w-[calc(var(--container-prose)+5rem)]",
        size === "wide" && "max-w-[96rem]",
        className,
      )}
      {...props}
    />
  )
}

export type Surface = "white" | "warm" | "navy"

export function Section({
  className,
  surface = "white",
  spacing = "default",
  as: Comp = "section",
  ...props
}: Omit<React.ComponentProps<"section">, "ref"> & { surface?: Surface; spacing?: "compact" | "default" | "spacious"; as?: "section" | "div" | "aside" }) {
  return (
    <Comp
      data-surface={surface}
      className={cn(
        surface === "warm" && "surface-warm",
        surface === "navy" && "surface-dark",
        spacing === "compact" && "py-10 md:py-14",
        spacing === "default" && "py-16 md:py-24",
        spacing === "spacious" && "py-20 md:py-32",
        className,
      )}
      {...props}
    />
  )
}

const stackGaps = { xs: "gap-2", sm: "gap-4", md: "gap-6", lg: "gap-10", xl: "gap-16" } as const

export function Stack({ className, gap = "md", ...props }: DivProps & { gap?: keyof typeof stackGaps }) {
  return <div className={cn("flex flex-col", stackGaps[gap], className)} {...props} />
}

const gridCols = {
  2: "md:grid-cols-2",
  3: "md:grid-cols-2 lg:grid-cols-3",
  4: "sm:grid-cols-2 lg:grid-cols-4",
  12: "md:grid-cols-12",
} as const

export function Grid({ className, cols = 3, ...props }: DivProps & { cols?: keyof typeof gridCols }) {
  return <div className={cn("grid grid-cols-1 gap-x-8 gap-y-10", gridCols[cols], className)} {...props} />
}

type HeadingLevel = "h1" | "h2" | "h3"

export function SectionHeading({
  eyebrow,
  title,
  intro,
  as: Heading = "h2",
  align = "start",
  className,
  id,
}: {
  eyebrow?: string
  title: React.ReactNode
  intro?: React.ReactNode
  as?: HeadingLevel
  align?: "start" | "center"
  className?: string
  id?: string
}) {
  const size = Heading === "h1" ? "type-h1" : Heading === "h2" ? "type-h2" : "type-h3"
  return (
    <header className={cn("flex max-w-3xl flex-col gap-4", align === "center" && "mx-auto items-center text-center", className)}>
      {eyebrow ? <p className="type-eyebrow text-teal [.surface-dark_&]:text-[#8fd3c6]">{eyebrow}</p> : null}
      <Heading id={id} className={size}>{title}</Heading>
      {intro ? <div className="type-lead text-muted-foreground">{intro}</div> : null}
    </header>
  )
}

export function Divider({ className, ...props }: React.ComponentProps<"hr">) {
  return <hr className={cn("border-0 border-t border-border", className)} {...props} />
}

/** Wraps page content below the header. `id` is the skip link target. */
export function PageWrapper({ className, ...props }: React.ComponentProps<"main">) {
  return <main id="main-content" tabIndex={-1} className={cn("flex-1 focus:outline-none", className)} {...props} />
}
