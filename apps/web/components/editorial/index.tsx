import { ArrowRightIcon, CheckIcon } from "lucide-react"
import Image from "next/image"
import Link from "next/link"
import * as React from "react"

import { Container, Section, type Surface } from "@/components/layout"
import { Button } from "@/components/ui/button"
import type { Photo } from "@/lib/images"
import { cn } from "@/lib/utils"

/*
 * Editorial building blocks for the Sprint 2 corporate pages. Each has a distinct composition:
 * a split hero with a tall photograph, numbered directory rows, a staged timeline, an image-led
 * split and a principle list. Pages read as editorial layouts, not grids of identical cards.
 * Solid colours only, with violet as a restrained accent.
 */

export function Eyebrow({ children, className }: { children: React.ReactNode; className?: string }) {
  return <p className={cn("type-eyebrow text-accent-ink", className)}>{children}</p>
}

/** Short solid rule in Brand Violet: the one recurring violet accent, linking the UI to the logo. */
export function AccentRule({ className }: { className?: string }) {
  return <span aria-hidden className={cn("block h-1 w-12 bg-violet [.surface-dark_&]:bg-violet-light", className)} />
}

export function Photograph({
  photo, className, sizes, priority = false, aspect = "aspect-[4/5]",
}: { photo: Photo; className?: string; sizes: string; priority?: boolean; aspect?: string }) {
  return (
    <div className={cn("relative overflow-hidden bg-muted", aspect, className)}>
      <Image
        src={photo.src}
        alt={photo.alt}
        fill
        sizes={sizes}
        preload={priority}
        fetchPriority={priority ? "high" : undefined}
        className="object-cover"
        style={{ objectPosition: photo.position ?? "50% 50%" }}
      />
    </div>
  )
}

/**
 * Page-opening hero: left-aligned headline and copy with a substantial photograph to the right.
 * Deliberately not viewport-filling.
 */
export function PageHero({
  eyebrow, title, intro, photo, actions, breadcrumbs, headingId = "page-title", priority = true,
}: {
  eyebrow?: string
  title: React.ReactNode
  intro?: React.ReactNode
  photo?: Photo
  actions?: React.ReactNode
  breadcrumbs?: React.ReactNode
  headingId?: string
  priority?: boolean
}) {
  return (
    <section aria-labelledby={headingId} className="border-b border-border">
      <Container className={cn("grid gap-10 py-12 md:py-16 lg:gap-16", photo && "lg:grid-cols-12 lg:items-center lg:py-20")}>
        <div className={cn("flex flex-col gap-6", photo ? "lg:col-span-7" : "max-w-3xl")}>
          {breadcrumbs}
          <div className="flex flex-col gap-4">
            {eyebrow ? <Eyebrow>{eyebrow}</Eyebrow> : null}
            <h1 id={headingId} className="type-h1 max-w-[22ch]">{title}</h1>
          </div>
          <AccentRule />
          {intro ? <div className="type-lead max-w-2xl text-muted-foreground">{intro}</div> : null}
          {actions ? <div className="flex flex-wrap gap-3 pt-2">{actions}</div> : null}
        </div>
        {photo ? (
          <Photograph photo={photo} priority={priority} sizes="(min-width: 1024px) 40vw, 100vw" className="lg:col-span-5" aspect="aspect-[4/3] lg:aspect-[4/5]" />
        ) : null}
      </Container>
    </section>
  )
}

/** Numbered directory of rows. Each row is one link with a hover state; no boxed cards. */
export function DirectoryList({
  items, headingLevel: H = "h3",
}: {
  items: Array<{ href?: string; title: string; summary: string; meta?: string }>
  headingLevel?: "h2" | "h3"
}) {
  return (
    <ol className="border-t border-foreground/15">
      {items.map((item, i) => {
        const body = (
          <div className="grid grid-cols-[3rem_1fr] gap-x-4 gap-y-2 py-6 md:grid-cols-[4rem_minmax(0,18rem)_1fr_2rem] md:items-baseline md:gap-x-8 md:py-7">
            <span className="type-small font-semibold tabular-nums text-accent-ink" aria-hidden>{String(i + 1).padStart(2, "0")}</span>
            <H className="type-h4 group-hover:underline group-hover:decoration-violet group-hover:decoration-2 group-hover:underline-offset-6">{item.title}</H>
            <p className="col-start-2 type-body text-muted-foreground md:col-start-auto">{item.summary}</p>
            {item.href ? <ArrowRightIcon aria-hidden className="hidden size-5 transition-transform duration-150 group-hover:translate-x-1 md:block" /> : null}
          </div>
        )
        return (
          <li key={item.title} className="border-b border-foreground/15">
            {item.href ? (
              <Link href={item.href} className="group block transition-colors hover:bg-foreground/[0.03]">{body}</Link>
            ) : body}
          </li>
        )
      })}
    </ol>
  )
}

/** Staged delivery timeline: horizontal with a connecting rule on large screens, vertical on mobile. */
export function StageTimeline({ stages, headingLevel: H = "h3" }: { stages: Array<{ title: string; text: string }>; headingLevel?: "h3" | "h4" }) {
  return (
    <ol className="relative grid gap-8 lg:grid-cols-6 lg:gap-6">
      <span aria-hidden className="absolute top-[1.1rem] right-0 left-0 hidden h-px bg-foreground/20 lg:block" />
      {stages.map((s, i) => (
        <li key={s.title} className="relative flex gap-5 lg:flex-col lg:gap-4">
          <span className="relative z-10 flex size-9 shrink-0 items-center justify-center border border-foreground/30 bg-background type-small font-semibold tabular-nums">
            {i + 1}
          </span>
          <div className="flex flex-col gap-2">
            <H className="type-h6">{s.title}</H>
            <p className="type-small text-muted-foreground">{s.text}</p>
          </div>
        </li>
      ))}
    </ol>
  )
}

/** Image-led split section. Text and photograph side by side; stacks on mobile. */
export function SplitFeature({
  photo, reverse = false, surface = "white", children, labelledBy, photoAspect = "aspect-[4/3]",
}: { photo: Photo; reverse?: boolean; surface?: Surface; children: React.ReactNode; labelledBy?: string; photoAspect?: string }) {
  return (
    <Section surface={surface} aria-labelledby={labelledBy}>
      <Container className="grid items-center gap-10 lg:grid-cols-12 lg:gap-16">
        <Photograph photo={photo} sizes="(min-width: 1024px) 45vw, 100vw" aspect={photoAspect} className={cn("lg:col-span-6", reverse && "lg:order-2")} />
        <div className="flex flex-col gap-6 lg:col-span-6">{children}</div>
      </Container>
    </Section>
  )
}

/** Two-column list of principles with a check mark. */
export function PrincipleList({ items, columns = 2 }: { items: Array<{ title: string; text?: string }>; columns?: 1 | 2 }) {
  return (
    <ul className={cn("grid gap-x-10 gap-y-6", columns === 2 && "sm:grid-cols-2")}>
      {items.map((p) => (
        <li key={p.title} className="flex gap-4">
          <CheckIcon aria-hidden className="mt-1 size-5 shrink-0 text-accent-ink" />
          <div className="flex flex-col gap-1">
            <p className="type-h6">{p.title}</p>
            {p.text ? <p className="type-small text-muted-foreground">{p.text}</p> : null}
          </div>
        </li>
      ))}
    </ul>
  )
}

/** Simple bulleted list used for challenges and deliverables. */
export function RuleList({ items }: { items: string[] }) {
  return (
    <ul className="flex flex-col">
      {items.map((t) => (
        <li key={t} className="flex gap-4 border-b border-foreground/15 py-4 first:border-t">
          <span aria-hidden className="mt-2.5 block h-0.5 w-4 shrink-0 bg-violet [.surface-dark_&]:bg-violet-light" />
          <span className="type-body">{t}</span>
        </li>
      ))}
    </ul>
  )
}

/** Closing conversion band on navy. Solid, restrained, two actions at most. */
export function ConversionBand({
  title, body, primary, secondary, id = "conversion-title",
}: { title: string; body?: string; primary: { label: string; href: string }; secondary?: { label: string; href: string }; id?: string }) {
  return (
    <Section surface="navy" aria-labelledby={id}>
      <Container className="grid gap-10 lg:grid-cols-12 lg:items-end">
        <div className="flex flex-col gap-5 lg:col-span-8">
          <AccentRule />
          <h2 id={id} className="type-h2 max-w-[24ch]">{title}</h2>
          {body ? <p className="type-lead max-w-2xl text-muted-foreground">{body}</p> : null}
        </div>
        <div className="flex flex-wrap gap-3 lg:col-span-4 lg:justify-end">
          {/* Long labels wrap on narrow screens instead of forcing horizontal scrolling. */}
          <Button asChild variant="inverse" size="lg" className="h-auto min-h-12 max-w-full shrink py-3 text-center whitespace-normal"><Link href={primary.href}>{primary.label}</Link></Button>
          {secondary ? <Button asChild variant="outline" size="lg" className="h-auto min-h-12 max-w-full shrink py-3 text-center whitespace-normal"><Link href={secondary.href}>{secondary.label}</Link></Button> : null}
        </div>
      </Container>
    </Section>
  )
}

/**
 * Renders HTML that the API has already sanitised against a strict allowlist
 * (App\Modules\Content\HtmlSanitizer). Never pass unsanitised input here.
 */
export function Prose({ html, className }: { html: string; className?: string }) {
  return (
    <div
      className={cn(
        "prose-measure flex flex-col gap-4 type-body [&_a]:text-blue [&_a]:underline [&_a]:underline-offset-4 [&_blockquote]:border-l-4 [&_blockquote]:border-violet [&_blockquote]:pl-4 [&_h2]:type-h3 [&_h2]:mt-4 [&_h3]:type-h4 [&_h3]:mt-2 [&_li]:ml-5 [&_ol]:list-decimal [&_ol]:flex [&_ol]:flex-col [&_ol]:gap-2 [&_ul]:list-disc [&_ul]:flex [&_ul]:flex-col [&_ul]:gap-2 [.surface-dark_&_a]:text-warm",
        className,
      )}
      dangerouslySetInnerHTML={{ __html: html }}
    />
  )
}
