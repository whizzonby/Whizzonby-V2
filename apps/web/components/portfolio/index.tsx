import {
  ArchiveIcon, ArrowRightIcon, BeakerIcon, CircleCheckIcon, CircleDashedIcon, FlaskConicalIcon, HammerIcon, LightbulbIcon, ServerIcon,
} from "lucide-react"
import Image from "next/image"
import Link from "next/link"
import * as React from "react"

import { AccentRule, Eyebrow } from "@/components/editorial"
import { cn } from "@/lib/utils"
import type { ImplementationStatusValue, Labelled, PortfolioImage, ProjectSummary, TechnologyRef } from "@/types/portfolio"

/*
 * Portfolio building blocks (Sprint 3). Editorial, consistent with the Sprint 2 site:
 * large alternating features rather than grids of identical cards, ruled directory rows,
 * restrained borders, solid colours. Status is always conveyed by text plus an icon shape,
 * never by colour alone (WCAG 1.4.1).
 */

const STATUS_ICON: Record<ImplementationStatusValue, React.ComponentType<{ className?: string }>> = {
  concept: LightbulbIcon,
  research: BeakerIcon,
  prototype: FlaskConicalIcon,
  in_development: HammerIcon,
  beta: CircleDashedIcon,
  implemented: CircleCheckIcon,
  production_deployed: ServerIcon,
  archived: ArchiveIcon,
}

/** Implementation status as an icon + text label. */
export function StatusLabel({ status, className }: { status: Labelled<ImplementationStatusValue>; className?: string }) {
  const Icon = STATUS_ICON[status.value] ?? CircleDashedIcon
  return (
    <span className={cn("inline-flex items-center gap-1.5 border border-foreground/25 px-2.5 py-1 type-small font-medium", className)}>
      <Icon aria-hidden className="size-3.5 shrink-0" />
      <span><span className="sr-only">Status: </span>{status.label}</span>
    </span>
  )
}

/** The classification (Internal Product, Research & Development…) shown above every project title. */
export function ClassificationEyebrow({ classification }: { classification: Labelled }) {
  return <Eyebrow><span className="sr-only">Project type: </span>{classification.label}</Eyebrow>
}

export function TechnologyList({ technologies, label = "Technologies" }: { technologies: TechnologyRef[]; label?: string }) {
  if (technologies.length === 0) return null
  return (
    <ul aria-label={label} className="flex flex-wrap gap-x-4 gap-y-1.5 type-small text-muted-foreground">
      {technologies.map((t) => <li key={t.slug}>{t.name}</li>)}
    </ul>
  )
}

/**
 * Image of a project. Preview images are never passed through the image optimiser, so a draft
 * image can't outlive its preview token in the optimiser cache.
 */
export function PortfolioPicture({
  image, sizes, className, aspect = "aspect-[16/10]", priority = false, preview = false,
}: { image: PortfolioImage | { url: string; alt: string; width: number | null; height: number | null }; sizes: string; className?: string; aspect?: string; priority?: boolean; preview?: boolean }) {
  const svg = image.url.endsWith(".svg")
  return (
    <div className={cn("relative overflow-hidden border border-foreground/10 bg-muted", aspect, className)}>
      {svg || preview ? (
        // eslint-disable-next-line @next/next/no-img-element -- SVG diagrams and draft previews bypass the optimiser on purpose
        <img src={image.url} alt={image.alt} loading={priority ? "eager" : "lazy"} decoding="async" className="absolute inset-0 size-full object-contain" />
      ) : (
        <Image src={image.url} alt={image.alt} fill sizes={sizes} preload={priority} fetchPriority={priority ? "high" : undefined} className="object-cover object-top" />
      )}
    </div>
  )
}

function linkLabel(p: ProjectSummary): string {
  return p.case_study ? "Read the case study" : "View the project"
}

/**
 * Large editorial feature for a featured project. Alternates image side; without an approved
 * image the text takes the full width (no placeholders on the public site).
 */
export function ProjectFeature({ project, index, headingLevel: H = "h3", preview = false }: { project: ProjectSummary; index: number; headingLevel?: "h2" | "h3"; preview?: boolean }) {
  const reverse = index % 2 === 1
  const headingId = `feature-${project.slug}`
  const intro = (
    <>
      <ClassificationEyebrow classification={project.classification} />
      <H id={headingId} className="type-h2">{project.title}</H>
      {project.summary ? <p className="type-lead text-muted-foreground">{project.summary}</p> : null}
    </>
  )
  const details = (
    <>
      <div><StatusLabel status={project.implementation_status} /></div>
      {project.capabilities.length > 0 ? (
        <ul aria-label="Demonstrated capabilities" className="flex flex-col">
          {project.capabilities.slice(0, 4).map((c) => (
            <li key={c} className="flex gap-3 border-b border-foreground/10 py-2.5 type-body first:border-t">
              <span aria-hidden className="mt-2.5 block h-0.5 w-3 shrink-0 bg-violet" />{c}
            </li>
          ))}
        </ul>
      ) : null}
      <Link href={project.href} className="group inline-flex items-center gap-2 self-start type-body font-semibold underline-offset-4 hover:underline">
        {linkLabel(project)}<span className="sr-only">: {project.title}</span>
        <ArrowRightIcon aria-hidden className="size-4 transition-transform group-hover:translate-x-1" />
      </Link>
    </>
  )
  return (
    <article aria-labelledby={headingId} className="grid items-center gap-8 border-t border-foreground/15 py-12 first:border-t-0 first:pt-0 lg:grid-cols-12 lg:gap-14">
      {project.cover ? (
        <Link href={project.href} tabIndex={-1} aria-hidden className={cn("block lg:col-span-7", reverse && "lg:order-2")}>
          <PortfolioPicture image={project.cover} preview={preview} sizes="(min-width: 1024px) 55vw, 100vw" />
        </Link>
      ) : null}
      {project.cover ? (
        <div className="flex flex-col gap-5 lg:col-span-5">
          {intro}
          {details}
        </div>
      ) : (
        // Without an approved image (no placeholders in public), the facts form a second column.
        <>
          <div className="flex flex-col gap-5 lg:col-span-7">
            {intro}
            <TechnologyList technologies={project.technologies.slice(0, 6)} />
          </div>
          <div className="flex flex-col gap-5 lg:col-span-5 lg:border-l lg:border-foreground/15 lg:pl-10">{details}</div>
        </>
      )}
    </article>
  )
}

/** Compact ruled row used in the portfolio directory and related-work lists. */
export function ProjectRow({ project, headingLevel: H = "h3", note }: { project: ProjectSummary; headingLevel?: "h2" | "h3"; note?: string }) {
  return (
    <li className="border-b border-foreground/15">
      <Link href={project.href} className="group grid gap-x-8 gap-y-2 py-6 transition-colors hover:bg-foreground/[0.03] md:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_auto] md:items-start">
        <div className="flex flex-col gap-1.5">
          {note ? <span className="type-small font-semibold text-warning">{note}</span> : null}
          <span className="type-eyebrow text-accent-ink">{project.classification.label}</span>
          <H className="type-h4 group-hover:underline group-hover:decoration-violet group-hover:decoration-2 group-hover:underline-offset-6">{project.title}</H>
        </div>
        <div className="flex flex-col gap-3">
          {project.summary ? <p className="type-body text-muted-foreground">{project.summary}</p> : null}
          <TechnologyList technologies={project.technologies.slice(0, 6)} />
        </div>
        <div className="flex items-center gap-4 md:justify-end">
          <StatusLabel status={project.implementation_status} />
          <ArrowRightIcon aria-hidden className="hidden size-5 transition-transform group-hover:translate-x-1 md:block" />
        </div>
      </Link>
    </li>
  )
}

/** Definition list of verified facts. Missing facts are simply omitted. */
export function FactsList({ facts }: { facts: Array<{ label: string; value: React.ReactNode | null | undefined }> }) {
  const present = facts.filter((f) => f.value !== null && f.value !== undefined && f.value !== "" && !(Array.isArray(f.value) && f.value.length === 0))
  return (
    <dl className="grid gap-x-8 sm:grid-cols-2 lg:grid-cols-1">
      {present.map((f) => (
        <div key={f.label} className="flex flex-col gap-1 border-t border-foreground/15 py-4">
          <dt className="type-small font-semibold uppercase tracking-wide text-muted-foreground">{f.label}</dt>
          <dd className="type-body">{f.value}</dd>
        </div>
      ))}
    </dl>
  )
}

/** Shown on every draft preview: makes it impossible to mistake a preview for the live site. */
export function PreviewBanner({ status, expiresAt, approvalCurrent }: { status: string; expiresAt: string | null; approvalCurrent?: boolean }) {
  const expires = expiresAt ? new Date(expiresAt).toLocaleTimeString("en-GB", { hour: "2-digit", minute: "2-digit", timeZone: "Europe/London" }) : null
  return (
    <div role="status" className="border-b-4 border-warning bg-warning-surface">
      <div className="mx-auto flex max-w-7xl flex-wrap items-center gap-x-6 gap-y-1 px-4 py-3 type-small md:px-8">
        <strong className="font-semibold">Draft preview: not published and not visible to the public.</strong>
        <span>Publication status: {status}{approvalCurrent === false ? " (claims not approved)" : ""}.</span>
        {expires ? <span>This preview link expires at {expires} (UK time).</span> : null}
      </div>
    </div>
  )
}

/** Section heading block reused by portfolio pages. */
export function SectionIntro({ eyebrow, title, id, children }: { eyebrow: string; title: string; id: string; children?: React.ReactNode }) {
  return (
    <div className="flex max-w-3xl flex-col gap-4">
      <Eyebrow>{eyebrow}</Eyebrow>
      <h2 id={id} className="type-h2">{title}</h2>
      <AccentRule />
      {children}
    </div>
  )
}
