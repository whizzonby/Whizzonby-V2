import { ArrowRightIcon, FileTextIcon, LockIcon } from "lucide-react"
import Image from "next/image"
import Link from "next/link"
import * as React from "react"

import { Container, Section, type Surface } from "@/components/layout"
import { Button } from "@/components/ui/button"
import { cn } from "@/lib/utils"

/*
 * Content components. Restrained, editorial cards: square corners, a single hairline
 * border, no shadows or gradients. Each whole card is one link target, with the
 * accessible name taken from its heading.
 */

type HeadingLevel = "h2" | "h3" | "h4"

function CardLink({ href, children, className }: { href: string; children: React.ReactNode; className?: string }) {
  return (
    <Link
      href={href}
      className={cn("group relative flex h-full flex-col border-t-2 border-navy bg-background pt-6 transition-colors [.surface-dark_&]:border-warm", className)}
    >
      {children}
    </Link>
  )
}

function MoreLink({ label }: { label: string }) {
  return (
    <span className="mt-auto inline-flex items-center gap-2 pt-6 type-small font-semibold text-blue [.surface-dark_&]:text-warm" aria-hidden>
      {label}
      <ArrowRightIcon className="size-4 transition-transform duration-150 group-hover:translate-x-1" />
    </span>
  )
}

/**
 * Service summary. Number labels allow an editorial, numbered layout.
 * Leave out `href` while the destination page isn't live: the card then renders as plain
 * content, never as a link to an unfinished route.
 */
export function ServiceCard({ title, summary, href, index, as: H = "h3" }: { title: string; summary: string; href?: string; index?: number; as?: HeadingLevel }) {
  const body = (
    <>
      {index !== undefined ? <span className="type-eyebrow text-teal [.surface-dark_&]:text-[#8fd3c6]" aria-hidden>{String(index).padStart(2, "0")}</span> : null}
      <H className="type-h4 mt-2 group-hover:underline group-hover:underline-offset-4">{title}</H>
      <p className="mt-3 type-body text-muted-foreground">{summary}</p>
      {href ? <MoreLink label="Learn more" /> : null}
    </>
  )
  return href ? (
    <CardLink href={href}>{body}</CardLink>
  ) : (
    <div className="flex h-full flex-col border-t-2 border-navy pt-6 [.surface-dark_&]:border-warm">{body}</div>
  )
}

export type ProjectClassification = "Internal product" | "Engineering project" | "Research & development" | "Client engagement"

/**
 * Case study or project card. The `classification` is required and always shown, so an
 * internal product can never be presented as a client engagement (see the credibility rules).
 */
export function CaseStudyCard({
  title, summary, href, classification, image, technologies = [], as: H = "h3",
}: {
  title: string; summary: string; href: string; classification: ProjectClassification
  image?: { src: string; alt: string }; technologies?: string[]; as?: HeadingLevel
}) {
  return (
    <Link href={href} className="group flex h-full flex-col gap-5">
      {image ? (
        <div className="relative aspect-[3/2] overflow-hidden bg-muted">
          <Image src={image.src} alt={image.alt} fill sizes="(min-width: 1024px) 33vw, (min-width: 768px) 50vw, 100vw" className="object-cover" />
        </div>
      ) : null}
      <div className="flex flex-col gap-3">
        <p className="type-eyebrow text-teal">{classification}</p>
        <H className="type-h4 group-hover:underline group-hover:underline-offset-4">{title}</H>
        <p className="type-body text-muted-foreground">{summary}</p>
        {technologies.length > 0 ? (
          <ul className="flex flex-wrap gap-2 pt-1" aria-label="Technologies">
            {technologies.map((t) => <li key={t}><TechnologyLabel>{t}</TechnologyLabel></li>)}
          </ul>
        ) : null}
      </div>
    </Link>
  )
}

export function IndustryCard({ title, summary, href, as: H = "h3" }: { title: string; summary: string; href: string; as?: HeadingLevel }) {
  return (
    <CardLink href={href} className="border-t border-border pt-5">
      <H className="type-h5 group-hover:underline group-hover:underline-offset-4">{title}</H>
      <p className="mt-2 type-small text-muted-foreground">{summary}</p>
    </CardLink>
  )
}

export function ArticleCard({
  title, excerpt, href, category, publishedAt, as: H = "h3",
}: { title: string; excerpt: string; href: string; category: string; publishedAt: string; as?: HeadingLevel }) {
  const date = new Date(publishedAt)
  return (
    <article className="relative flex h-full flex-col gap-3 border-t border-border pt-5">
      <p className="type-caption">
        <span className="font-semibold text-foreground">{category}</span>
        <span aria-hidden> · </span>
        <time dateTime={date.toISOString()}>{date.toLocaleDateString("en-GB", { day: "numeric", month: "long", year: "numeric", timeZone: "UTC" })}</time>
      </p>
      <H className="type-h4">
        <Link href={href} className="after:absolute after:inset-0 hover:underline hover:underline-offset-4">{title}</Link>
      </H>
      <p className="type-body text-muted-foreground">{excerpt}</p>
    </article>
  )
}

/** Editorial image-and-text block. The image can sit on either side; it stacks on mobile. */
export function ImageTextSection({
  image, imagePosition = "start", children, surface = "white",
}: { image: { src: string; alt: string; width: number; height: number }; imagePosition?: "start" | "end"; children: React.ReactNode; surface?: Surface }) {
  return (
    <Section surface={surface}>
      <Container className="grid items-center gap-10 md:grid-cols-2 lg:gap-16">
        <div className={cn("relative", imagePosition === "end" && "md:order-2")}>
          <Image src={image.src} alt={image.alt} width={image.width} height={image.height} sizes="(min-width: 768px) 50vw, 100vw" className="h-auto w-full" />
        </div>
        <div className="flex flex-col gap-5">{children}</div>
      </Container>
    </Section>
  )
}

/** Closing call to action band. A solid navy surface, never a gradient. */
export function CtaSection({
  title, body, primary, secondary, as: H = "h2", id,
}: { title: string; body?: string; primary: { label: string; href: string }; secondary?: { label: string; href: string }; as?: HeadingLevel; id?: string }) {
  return (
    <Section surface="navy" aria-labelledby={id}>
      <Container className="flex flex-col gap-8 md:flex-row md:items-end md:justify-between">
        <div className="flex max-w-2xl flex-col gap-4">
          <H id={id} className="type-h2">{title}</H>
          {body ? <p className="type-lead text-muted-foreground">{body}</p> : null}
        </div>
        <div className="flex flex-wrap gap-3">
          <Button asChild variant="inverse" size="lg"><Link href={primary.href}>{primary.label}</Link></Button>
          {secondary ? <Button asChild variant="outline" size="lg"><Link href={secondary.href}>{secondary.label}</Link></Button> : null}
        </div>
      </Container>
    </Section>
  )
}

export type DocumentVisibility = "public" | "on-request" | "internal"

/**
 * Procurement document card. Visibility follows the three planned classifications.
 * "Internal" documents must never be rendered on the public site; the card refuses to render them.
 */
export function DocumentCard({
  title, description, visibility, format, size, href,
}: { title: string; description?: string; visibility: DocumentVisibility; format?: string; size?: string; href?: string }) {
  if (visibility === "internal") return null
  const onRequest = visibility === "on-request"
  return (
    <div className="flex gap-4 border border-border p-5">
      <span className="mt-0.5 text-blue" aria-hidden>{onRequest ? <LockIcon className="size-5" /> : <FileTextIcon className="size-5" />}</span>
      <div className="flex flex-1 flex-col gap-1.5">
        <p className="type-h6">{title}</p>
        {description ? <p className="type-small text-muted-foreground">{description}</p> : null}
        <p className="type-caption">{[format, size, onRequest ? "Available on request" : "Public document"].filter(Boolean).join(" · ")}</p>
      </div>
      {href ? (
        <Button asChild variant="outline" size="sm" className="self-center">
          <a href={href}>{onRequest ? "Request" : "Download"}<span className="sr-only"> {title}</span></a>
        </Button>
      ) : null}
    </div>
  )
}

export function TechnologyLabel({ children, className }: { children: React.ReactNode; className?: string }) {
  return <span className={cn("inline-flex items-center border border-border px-2 py-0.5 type-caption font-medium text-foreground", className)}>{children}</span>
}

/** Empty state for lists with no published content yet. Says so honestly; never filled with placeholders. */
export function EmptyState({ title, description, action, icon }: { title: string; description?: string; action?: React.ReactNode; icon?: React.ReactNode }) {
  return (
    <div className="flex flex-col items-start gap-3 border border-dashed border-input px-6 py-10">
      {icon ? <span className="text-muted-foreground" aria-hidden>{icon}</span> : null}
      <p className="type-h5">{title}</p>
      {description ? <p className="max-w-prose type-small text-muted-foreground">{description}</p> : null}
      {action}
    </div>
  )
}
