import type { Metadata } from "next"
import Link from "next/link"
import { notFound } from "next/navigation"

import { TechnologyLabel } from "@/components/content"
import { ConversionBand, Eyebrow, PageHero } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { ProcurementNav } from "@/components/procurement"
import { getCapabilities, getProcurementOverview } from "@/lib/procurement-data"
import { pageMetadata } from "@/lib/seo"

export const metadata: Metadata = pageMetadata({
  title: "Corporate capabilities",
  description: "Whizzonby's seven engineering service areas described for procurement: technical services, deliverables, engagement models and technologies.",
  path: "/procurement/capabilities",
})

/**
 * Procurement-oriented capability summaries (Sprint 4 §10), drawn from the published service
 * pages without duplicating them. Engagement models are described as options, not commitments.
 */
export default async function CapabilitiesPage() {
  const [capabilities, overview] = await Promise.all([getCapabilities(), getProcurementOverview()])
  if (capabilities.length === 0) notFound()

  return (
    <>
      <PageHero
        eyebrow="Corporate capabilities"
        title="What we can deliver"
        intro={<p>A procurement-focused summary of each service area. Every capability links to a detailed service description.</p>}
        breadcrumbs={<Breadcrumbs items={[{ label: "Procurement", href: "/procurement" }, { label: "Capabilities" }]} />}
      />
      <ProcurementNav current="/procurement/capabilities" sections={overview.sections} />

      <Section spacing="compact" aria-labelledby="contents-title">
        <Container className="flex flex-col gap-4">
          <h2 id="contents-title" className="type-h6">On this page</h2>
          <ul className="grid gap-x-8 gap-y-2 sm:grid-cols-2 lg:grid-cols-4">
            {capabilities.map((c) => (
              <li key={c.slug}><a href={`#${c.slug}`} className="inline-flex min-h-11 items-center type-body text-blue underline underline-offset-4">{c.title}</a></li>
            ))}
          </ul>
          <p className="max-w-prose type-small text-muted-foreground">
            Engagement models describe how we can work. They are options, not contractual commitments: staffing, response times and delivery capacity
            are agreed for each opportunity.
          </p>
        </Container>
      </Section>

      {capabilities.map((c, i) => (
        <Section key={c.slug} surface={i % 2 === 0 ? "warm" : "white"} aria-labelledby={`${c.slug}-title`} id={c.slug} className="scroll-mt-24">
          <Container className="grid gap-10 lg:grid-cols-12">
            <div className="flex flex-col gap-4 lg:col-span-4">
              <Eyebrow>{String(i + 1).padStart(2, "0")}</Eyebrow>
              <h2 id={`${c.slug}-title`} className="type-h2">{c.title}</h2>
              <p className="type-body text-muted-foreground">{c.summary}</p>
              <Link href={c.href} className="type-body font-semibold text-blue underline underline-offset-4">
                Full service description<span className="sr-only">: {c.title}</span>
              </Link>
            </div>
            <div className="grid gap-8 sm:grid-cols-2 lg:col-span-8">
              {c.capabilities.length > 0 ? <ListBlock title="Technical services" items={c.capabilities} /> : null}
              {c.deliverables.length > 0 ? <ListBlock title="Potential deliverables" items={c.deliverables} /> : null}
              {c.engagement_models.length > 0 ? <ListBlock title="Engagement models" items={c.engagement_models} /> : null}
              {c.industries.length > 0 ? (
                <div className="flex flex-col gap-3">
                  <h3 className="type-h6">Related industry solutions</h3>
                  <ul className="flex flex-col gap-1.5">
                    {c.industries.map((ind) => <li key={ind.slug}><Link href={`/industries/${ind.slug}`} className="type-body text-blue underline underline-offset-4">{ind.title}</Link></li>)}
                  </ul>
                </div>
              ) : null}
              {c.technologies.length > 0 ? (
                <div className="flex flex-col gap-3 sm:col-span-2">
                  <h3 className="type-h6">Relevant technologies</h3>
                  <ul className="flex flex-wrap gap-2">{c.technologies.map((t) => <li key={t}><TechnologyLabel>{t}</TechnologyLabel></li>)}</ul>
                </div>
              ) : null}
              {c.projects.length > 0 ? (
                <div className="flex flex-col gap-3 sm:col-span-2">
                  <h3 className="type-h6">Approved engineering experience</h3>
                  <ul className="flex flex-col gap-1.5">
                    {c.projects.map((p) => <li key={p.href}><Link href={p.href} className="type-body text-blue underline underline-offset-4">{p.title}</Link></li>)}
                  </ul>
                </div>
              ) : null}
            </div>
          </Container>
        </Section>
      ))}

      <ConversionBand
        title="Have a requirement in one of these areas?"
        body="Share the scope, the procurement stage and any deadlines, and we'll respond with how we could help."
        primary={{ label: "Discuss a procurement requirement", href: "/procurement/enquiry" }}
        secondary={{ label: "Tender collaboration", href: "/procurement/tender-collaboration" }}
      />
    </>
  )
}

function ListBlock({ title, items }: { title: string; items: string[] }) {
  return (
    <div className="flex flex-col gap-3">
      <h3 className="type-h6">{title}</h3>
      <ul className="flex flex-col gap-1.5 pl-5 type-body [&>li]:list-disc">
        {items.map((item) => <li key={item}>{item}</li>)}
      </ul>
    </div>
  )
}
