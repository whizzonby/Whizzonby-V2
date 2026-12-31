import { ArrowRightIcon, DownloadIcon, ExternalLinkIcon, LockIcon } from "lucide-react"
import Link from "next/link"
import * as React from "react"

import { Container } from "@/components/layout"
import { formatBytes, formatDate } from "@/lib/procurement-data"
import { cn } from "@/lib/utils"
import type { ProcurementDocumentSummary, ProcurementOverview } from "@/types/procurement"

/*
 * Procurement centre building blocks (Sprint 4). Server components only: the document
 * directory, fact tables and section navigation need no client-side JavaScript.
 */

const SECTIONS: Array<{ href: string; label: string; key?: keyof ProcurementOverview["sections"] }> = [
  { href: "/procurement", label: "Overview" },
  { href: "/procurement/supplier-profile", label: "Supplier profile", key: "supplier_profile" },
  { href: "/procurement/capabilities", label: "Capabilities", key: "capabilities" },
  { href: "/procurement/documents", label: "Documents", key: "documents" },
  { href: "/procurement/compliance", label: "Compliance & assurance", key: "compliance" },
  { href: "/procurement/tender-collaboration", label: "Tender collaboration" },
  { href: "/procurement/enquiry", label: "Procurement enquiry" },
]

/** Section navigation across the procurement centre. Pages without published content are left out. */
export function ProcurementNav({ current, sections }: { current: string; sections: ProcurementOverview["sections"] }) {
  const items = SECTIONS.filter((s) => !s.key || sections[s.key])
  return (
    <nav aria-label="Procurement centre" className="border-b border-border bg-warm/60">
      <Container>
        <ul className="-mx-3 flex gap-1 overflow-x-auto py-1 [scrollbar-width:thin]">
          {items.map((s) => (
            <li key={s.href} className="shrink-0">
              <Link
                href={s.href}
                aria-current={s.href === current ? "page" : undefined}
                className={cn(
                  "inline-flex min-h-11 items-center px-3 type-small font-medium text-muted-foreground hover:text-foreground",
                  "aria-[current=page]:text-foreground aria-[current=page]:shadow-[inset_0_-2px_0_var(--color-navy)]",
                )}
              >
                {s.label}
              </Link>
            </li>
          ))}
        </ul>
      </Container>
    </nav>
  )
}

/** Definition list of verified facts. Empty values are never rendered. */
export function FactTable({ facts, caption }: { facts: Array<{ label: string; value: React.ReactNode }>; caption?: string }) {
  const rows = facts.filter((f) => f.value !== null && f.value !== undefined && f.value !== "")
  if (rows.length === 0) return null
  return (
    <dl aria-label={caption} className="divide-y divide-border border-y border-border">
      {rows.map((f) => (
        <div key={f.label} className="grid gap-1 py-4 sm:grid-cols-[minmax(0,14rem)_1fr] sm:gap-6">
          <dt className="type-small font-semibold text-muted-foreground">{f.label}</dt>
          <dd className="type-body break-words">{f.value}</dd>
        </div>
      ))}
    </dl>
  )
}

export function ExternalLink({ href, children }: { href: string; children: React.ReactNode }) {
  return (
    <a href={href} rel="noopener noreferrer" target="_blank" className="inline-flex items-center gap-1 text-blue underline underline-offset-4">
      {children}
      <ExternalLinkIcon aria-hidden className="size-3.5" />
      <span className="sr-only"> (opens in a new tab)</span>
    </a>
  )
}

/** One document in the directory: metadata as a list, a single clear action. */
export function DocumentRow({ doc }: { doc: ProcurementDocumentSummary }) {
  const meta = [
    { label: "Version", value: doc.version },
    { label: "Issued", value: formatDate(doc.issue_date) },
    { label: "Review due", value: formatDate(doc.review_date) },
    { label: "Format", value: `${doc.file_type}, ${formatBytes(doc.size_bytes)}${doc.page_count ? `, ${doc.page_count} ${doc.page_count === 1 ? "page" : "pages"}` : ""}` },
  ].filter((m) => m.value)
  const titleId = `doc-${doc.slug}`

  return (
    <li aria-labelledby={titleId} className="grid gap-4 border-b border-foreground/15 py-6 md:grid-cols-[1fr_auto] md:items-start md:gap-10">
      <div className="flex flex-col gap-2">
        <h3 id={titleId} className="type-h5">{doc.title}</h3>
        {doc.description ? <p className="max-w-prose type-body text-muted-foreground">{doc.description}</p> : null}
        <dl className="flex flex-wrap gap-x-6 gap-y-1 type-small">
          {meta.map((m) => (
            <div key={m.label} className="flex gap-1.5">
              <dt className="text-muted-foreground">{m.label}:</dt>
              <dd className="font-medium">{m.value}</dd>
            </div>
          ))}
          <div className="flex gap-1.5">
            <dt className="sr-only">Access:</dt>
            <dd className="inline-flex items-center gap-1.5 font-medium">
              {doc.access === "download"
                ? <><DownloadIcon aria-hidden className="size-4 text-teal" />Public download</>
                : <><LockIcon aria-hidden className="size-4 text-blue" />Available on request</>}
            </dd>
          </div>
        </dl>
      </div>
      {doc.access === "download" && doc.download_path ? (
        <a
          href={doc.download_path}
          className="inline-flex min-h-11 items-center gap-2 self-start bg-navy px-5 type-button text-white hover:bg-navy-900"
          // A plain link: the PDF is fetched only when the visitor asks for it (never preloaded).
          download
        >
          <DownloadIcon aria-hidden className="size-4" />
          Download<span className="sr-only"> {doc.title}</span> ({doc.file_type})
        </a>
      ) : (
        <Link
          href={`/procurement/document-request?document=${encodeURIComponent(doc.slug)}`}
          className="inline-flex min-h-11 items-center gap-2 self-start border border-navy px-5 type-button text-navy hover:bg-navy hover:text-white"
        >
          <LockIcon aria-hidden className="size-4" />
          Request access<span className="sr-only"> to {doc.title}</span>
        </Link>
      )}
    </li>
  )
}

/** Row link used for cross-references inside the centre. */
export function CentreLink({ href, title, text }: { href: string; title: string; text: string }) {
  return (
    <Link href={href} className="group flex items-start justify-between gap-6 border-t-2 border-navy pt-5">
      <span className="flex flex-col gap-2">
        <span className="type-h5 group-hover:underline group-hover:decoration-2 group-hover:underline-offset-6">{title}</span>
        <span className="type-body text-muted-foreground">{text}</span>
      </span>
      <ArrowRightIcon aria-hidden className="mt-1 size-5 shrink-0 transition-transform group-hover:translate-x-1" />
    </Link>
  )
}

/** Shown wherever a list is deliberately limited to verified information. */
export function VerificationNote({ children }: { children: React.ReactNode }) {
  return <p className="max-w-prose type-small text-muted-foreground">{children}</p>
}
