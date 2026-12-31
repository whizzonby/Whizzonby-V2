import type { Metadata } from "next"
import Link from "next/link"
import { Suspense } from "react"

import { AccentRule, Eyebrow } from "@/components/editorial"
import { Container } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { ProcurementNav } from "@/components/procurement"
import { LoadingSkeleton } from "@/components/system"
import { getProcurementOverview } from "@/lib/procurement-data"
import { pageMetadata } from "@/lib/seo"
import { getPage } from "@/lib/site-data"

import { ProcurementEnquiryForm } from "./procurement-enquiry-form"

export const metadata: Metadata = pageMetadata({
  title: "Procurement enquiry",
  description: "Contact Whizzonby about a tender, a pre-market engagement, a direct requirement or a subcontracting opportunity.",
  path: "/procurement/enquiry",
})

const steps = [
  "We review the requirement and check it against our capabilities and capacity.",
  "We reply with a clear view of whether and how we could help.",
  "If documents need to be exchanged, we agree a secure way to do it.",
]

/** Procurement enquiry (Sprint 4 §26). Stored in the existing enquiries module, so there is one enquiry record and one retention process. */
export default async function ProcurementEnquiryPage() {
  const [overview, privacy] = await Promise.all([getProcurementOverview(), getPage("privacy")])

  return (
    <>
      <section aria-labelledby="enquiry-title">
        <Container className="grid gap-12 py-12 md:py-16 lg:grid-cols-12 lg:gap-16 lg:py-20">
          <div className="flex flex-col gap-7 lg:col-span-5">
            <Breadcrumbs items={[{ label: "Procurement", href: "/procurement" }, { label: "Procurement enquiry" }]} />
            <div className="flex flex-col gap-4">
              <Eyebrow>Procurement enquiry</Eyebrow>
              <h1 id="enquiry-title" className="type-h1">Discuss a procurement requirement</h1>
            </div>
            <AccentRule />
            <p className="type-lead text-muted-foreground">
              For tenders, pre-market engagement, direct requirements and subcontracting opportunities. Share as much as you can; only the first
              section is required.
            </p>
            <div className="flex flex-col gap-3">
              <h2 className="type-h6">What happens next</h2>
              <ol className="flex flex-col">
                {steps.map((s, i) => (
                  <li key={s} className="flex gap-4 border-b border-border py-3 type-body first:border-t">
                    <span aria-hidden className="type-small font-semibold tabular-nums text-accent-ink">{String(i + 1).padStart(2, "0")}</span>{s}
                  </li>
                ))}
              </ol>
            </div>
            <p className="type-small text-muted-foreground">
              Partnering on a bid? See <Link href="/procurement/tender-collaboration" className="underline">tender collaboration</Link>.
              {overview.procurement_contact ? <> You can also email <a href={`mailto:${overview.procurement_contact}`} className="underline">{overview.procurement_contact}</a>.</> : null}
            </p>
          </div>
          <div className="lg:col-span-7">
            <div className="border-t-4 border-navy lg:border lg:border-t-4 lg:border-border lg:border-t-navy lg:p-10">
              <h2 className="sr-only">Procurement enquiry form</h2>
              <Suspense fallback={<LoadingSkeleton lines={10} label="Loading the enquiry form" />}>
                <ProcurementEnquiryForm services={overview.services.map((s) => ({ slug: s.slug, title: s.title }))} privacyNoticePublished={privacy !== null} />
              </Suspense>
            </div>
          </div>
        </Container>
      </section>
      <ProcurementNav current="/procurement/enquiry" sections={overview.sections} />
    </>
  )
}
