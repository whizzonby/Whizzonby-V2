import type { Metadata } from "next"
import Link from "next/link"
import { notFound } from "next/navigation"

import { ConversionBand, PageHero } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { DocumentRow, ProcurementNav } from "@/components/procurement"
import { getProcurementDocuments, getProcurementOverview } from "@/lib/procurement-data"
import { pageMetadata } from "@/lib/seo"
import type { ProcurementDocumentSummary } from "@/types/procurement"

export const metadata: Metadata = pageMetadata({
  title: "Procurement document library",
  description: "Approved procurement documents: capability statements, policies and corporate information, to download or request.",
  path: "/procurement/documents",
})

const ORDER: Array<ProcurementDocumentSummary["category"]["value"]> = ["corporate", "technical", "policy", "assurance"]

/**
 * Document directory (Sprint 4 §11). Server-rendered and grouped by category with jump links,
 * so it needs no client-side filtering. Only approved, published documents are listed; restricted
 * files are requested, never linked directly. The page doesn't exist while the library is empty.
 */
export default async function DocumentsPage() {
  const [documents, overview] = await Promise.all([getProcurementDocuments(), getProcurementOverview()])
  if (documents.length === 0) notFound()

  const groups = ORDER
    .map((key) => ({ key, items: documents.filter((d) => d.category.value === key) }))
    .filter((g) => g.items.length > 0)
  const anyRestricted = documents.some((d) => d.access === "request")

  return (
    <>
      <PageHero
        eyebrow="Document library"
        title="Procurement documents"
        intro={
          <p>
            Approved documents for procurement and due diligence. Public documents can be downloaded directly.
            {anyRestricted ? " Restricted documents are shared after a short review, through a secure, time-limited link." : null}
          </p>
        }
        breadcrumbs={<Breadcrumbs items={[{ label: "Procurement", href: "/procurement" }, { label: "Documents" }]} />}
      />
      <ProcurementNav current="/procurement/documents" sections={overview.sections} />

      {groups.length > 1 ? (
        <Section spacing="compact" aria-labelledby="categories-title">
          <Container className="flex flex-col gap-3">
            <h2 id="categories-title" className="type-h6">Categories</h2>
            <ul className="flex flex-wrap gap-x-6 gap-y-2">
              {groups.map((g) => (
                <li key={g.key}>
                  <a href={`#${g.key}`} className="inline-flex min-h-11 items-center type-body text-blue underline underline-offset-4">
                    {g.items[0].category.label} ({g.items.length})
                  </a>
                </li>
              ))}
            </ul>
          </Container>
        </Section>
      ) : null}

      {groups.map((g, i) => (
        <Section key={g.key} id={g.key} surface={i % 2 === 0 ? "white" : "warm"} spacing="compact" aria-labelledby={`${g.key}-title`} className="scroll-mt-24">
          <Container className="flex flex-col gap-4">
            <h2 id={`${g.key}-title`} className="type-h3">{g.items[0].category.label}</h2>
            <ul className="border-t border-foreground/15">
              {g.items.map((d) => <DocumentRow key={d.slug} doc={d} />)}
            </ul>
          </Container>
        </Section>
      ))}

      <Section spacing="compact" aria-labelledby="missing-title">
        <Container className="flex flex-col gap-3">
          <h2 id="missing-title" className="type-h5">Need a document that isn&apos;t listed?</h2>
          <p className="max-w-3xl type-body text-muted-foreground">
            Tell us what your procurement process requires. We&apos;ll confirm what we can provide. <Link href="/procurement/enquiry" className="text-blue underline underline-offset-4">Make a procurement enquiry</Link>.
          </p>
        </Container>
      </Section>

      <ConversionBand
        title="Discuss a procurement requirement."
        primary={{ label: "Start a procurement enquiry", href: "/procurement/enquiry" }}
        secondary={{ label: "Explore our capabilities", href: "/procurement/capabilities" }}
      />
    </>
  )
}
