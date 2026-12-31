import type { Metadata } from "next"
import { notFound } from "next/navigation"
import { Suspense } from "react"

import { AccentRule, Eyebrow } from "@/components/editorial"
import { Container } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { ProcurementNav } from "@/components/procurement"
import { LoadingSkeleton } from "@/components/system"
import { getProcurementDocuments, getProcurementOverview } from "@/lib/procurement-data"
import { pageMetadata } from "@/lib/seo"
import { getPage } from "@/lib/site-data"

import { DocumentRequestForm } from "./document-request-form"

/** A utility form: crawlable from the library, but not itself indexed (spec §41). */
export const metadata: Metadata = pageMetadata({
  title: "Request a document",
  description: "Request access to a restricted procurement document.",
  path: "/procurement/document-request",
  noindex: true,
  follow: true,
})

/** Restricted document request (Sprint 4 §15). Exists only while at least one document is available on request. */
export default async function DocumentRequestPage() {
  const [documents, overview, privacy] = await Promise.all([getProcurementDocuments(), getProcurementOverview(), getPage("privacy")])
  const requestable = documents.filter((d) => d.access === "request").map((d) => ({ slug: d.slug, title: d.title }))
  if (requestable.length === 0) notFound()

  return (
    <>
      <section aria-labelledby="request-title">
        <Container className="grid gap-12 py-12 md:py-16 lg:grid-cols-12 lg:gap-16 lg:py-20">
          <div className="flex flex-col gap-7 lg:col-span-5">
            <Breadcrumbs items={[{ label: "Procurement", href: "/procurement" }, { label: "Documents", href: "/procurement/documents" }, { label: "Request a document" }]} />
            <div className="flex flex-col gap-4">
              <Eyebrow>Restricted documents</Eyebrow>
              <h1 id="request-title" className="type-h1">Request a document</h1>
            </div>
            <AccentRule />
            <p className="type-lead text-muted-foreground">
              Some documents are shared only with organisations that need them for a procurement or due-diligence process.
            </p>
            <ul className="flex flex-col type-body [&>li]:border-b [&>li]:border-border [&>li]:py-3 [&>li:first-child]:border-t">
              <li>We review each request; approval is never automatic.</li>
              <li>Approved requests receive a secure link that expires, sent to the address you give.</li>
              <li>Some documents also need a one-time code sent to that address.</li>
            </ul>
          </div>
          <div className="lg:col-span-7">
            <div className="border-t-4 border-navy lg:border lg:border-t-4 lg:border-border lg:border-t-navy lg:p-10">
              <h2 className="sr-only">Document request form</h2>
              <Suspense fallback={<LoadingSkeleton lines={8} label="Loading the request form" />}>
                <DocumentRequestForm documents={requestable} privacyNoticePublished={privacy !== null} />
              </Suspense>
            </div>
          </div>
        </Container>
      </section>
      <ProcurementNav current="/procurement/documents" sections={overview.sections} />
    </>
  )
}
