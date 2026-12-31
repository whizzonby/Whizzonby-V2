import type { Metadata } from "next"
import { RelatedInsights } from "@/components/insights"
import { getRelatedArticles } from "@/lib/insights-data"
import Link from "next/link"

import { ConversionBand, Eyebrow, PageHero, PrincipleList } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { CentreLink, DocumentRow, ProcurementNav } from "@/components/procurement"
import { photos } from "@/lib/images"
import { getProcurementOverview } from "@/lib/procurement-data"
import { pageMetadata } from "@/lib/seo"

export const metadata: Metadata = pageMetadata({
  title: "Procurement",
  description: "Engineering capabilities, supplier information and procurement resources for public-sector organisations, institutions, development programmes and commercial partners.",
  path: "/procurement",
})

const approach = [
  { title: "Clear information", text: "Supplier details, capabilities and documents are published only once they have been checked." },
  { title: "Honest scope", text: "We describe what we can deliver and say early if a requirement is outside our experience or capacity." },
  { title: "Secure handling", text: "Restricted documents are shared through time-limited secure links after a review, never as email attachments." },
  { title: "Collaboration", text: "We work as a lead supplier, a subcontractor or as part of a team, depending on what the opportunity needs." },
]

/**
 * Procurement resource centre (Sprint 4 §8). Each section appears only when it has approved
 * content: no empty placeholders, no logos, no implied buyer relationships.
 */
export default async function ProcurementPage() {
  const [overview, insights] = await Promise.all([getProcurementOverview(), getRelatedArticles("procurement")])
  const { sections } = overview

  return (
    <>
      <PageHero
        eyebrow="Procurement"
        title="A technology partner for complex procurement requirements."
        intro={
          <p>
            Explore Whizzonby&apos;s engineering capabilities, supplier information and procurement resources. We welcome opportunities to support
            public-sector organisations, institutions, development programmes and commercial partners.
          </p>
        }
        photo={photos.consultation}
        breadcrumbs={<Breadcrumbs items={[{ label: "Procurement" }]} />}
        actions={
          <>
            <Link href="/procurement/enquiry" className="inline-flex min-h-11 items-center bg-navy px-5 type-button text-white hover:bg-navy-900">
              Discuss a procurement requirement
            </Link>
            <Link href="/procurement/capabilities" className="inline-flex min-h-11 items-center border border-navy px-5 type-button text-navy hover:bg-navy hover:text-white">
              Explore our capabilities
            </Link>
          </>
        }
      />
      <ProcurementNav current="/procurement" sections={sections} />

      <Section aria-labelledby="intro-title">
        <Container className="grid gap-12 lg:grid-cols-12">
          <div className="flex flex-col gap-4 lg:col-span-4">
            <Eyebrow>For buyers and partners</Eyebrow>
            <h2 id="intro-title" className="type-h2">Information for procurement teams</h2>
          </div>
          <div className="flex flex-col gap-5 lg:col-span-8">
            <p className="type-lead text-muted-foreground">
              This centre brings together what procurement officers, evaluators and prospective partners usually need early in a process: what we do,
              how we work, and how to obtain supplier information and documents.
            </p>
            <PrincipleList items={approach} />
          </div>
        </Container>
      </Section>

      {overview.services.length > 0 ? (
        <Section surface="warm" aria-labelledby="capabilities-title">
          <Container className="flex flex-col gap-10">
            <div className="flex max-w-2xl flex-col gap-4">
              <Eyebrow>Core engineering capabilities</Eyebrow>
              <h2 id="capabilities-title" className="type-h2">Seven service areas</h2>
              <p className="type-body text-muted-foreground">Each capability is described for procurement, with the deliverables and engagement models it supports.</p>
            </div>
            <ul className="grid gap-x-10 gap-y-8 md:grid-cols-2 lg:grid-cols-3">
              {overview.services.map((s) => (
                <li key={s.slug}><CentreLink href={`/procurement/capabilities#${s.slug}`} title={s.title} text={s.summary} /></li>
              ))}
            </ul>
          </Container>
        </Section>
      ) : null}

      {sections.supplier_profile || sections.documents || sections.compliance ? (
        <Section aria-labelledby="supplier-title">
          <Container className="flex flex-col gap-10">
            <div className="flex max-w-2xl flex-col gap-4">
              <Eyebrow>Supplier information</Eyebrow>
              <h2 id="supplier-title" className="type-h2">Verified information and documents</h2>
            </div>
            <ul className="grid gap-x-10 gap-y-8 md:grid-cols-3">
              {sections.supplier_profile ? (
                <li><CentreLink href="/procurement/supplier-profile" title="Supplier profile" text="Verified company details, registrations and procurement contact." /></li>
              ) : null}
              {sections.documents ? (
                <li><CentreLink href="/procurement/documents" title="Document library" text="Approved documents to download, and restricted documents available on request." /></li>
              ) : null}
              {sections.compliance ? (
                <li><CentreLink href="/procurement/compliance" title="Compliance and assurance" text="How we approach security, data protection, quality and accessibility." /></li>
              ) : null}
            </ul>
          </Container>
        </Section>
      ) : null}

      {overview.industries.length > 0 ? (
        <Section surface={sections.supplier_profile || sections.documents || sections.compliance ? "warm" : "white"} aria-labelledby="sectors-title">
          <Container className="grid gap-10 lg:grid-cols-12">
            <div className="flex flex-col gap-4 lg:col-span-4">
              <Eyebrow>Target sectors</Eyebrow>
              <h2 id="sectors-title" className="type-h2">Sectors our services are designed for</h2>
              <p className="type-small text-muted-foreground">Listing a sector describes where our capabilities apply. It does not imply existing contracts in that sector.</p>
            </div>
            <ul className="grid gap-x-8 gap-y-3 sm:grid-cols-2 lg:col-span-8">
              {overview.industries.map((i) => (
                <li key={i.slug} className="border-b border-border pb-3">
                  <Link href={`/industries/${i.slug}`} className="type-h6 hover:underline hover:underline-offset-4">{i.title}</Link>
                </li>
              ))}
            </ul>
          </Container>
        </Section>
      ) : null}

      {overview.projects.length > 0 ? (
        <Section aria-labelledby="experience-title">
          <Container className="flex flex-col gap-8">
            <div className="flex max-w-2xl flex-col gap-4">
              <Eyebrow>Approved engineering experience</Eyebrow>
              <h2 id="experience-title" className="type-h2">Verified project work</h2>
            </div>
            <ul className="grid gap-x-10 gap-y-8 md:grid-cols-3">
              {overview.projects.map((p) => (
                <li key={p.href}><CentreLink href={p.href} title={p.title} text={p.summary ?? ""} /></li>
              ))}
            </ul>
          </Container>
        </Section>
      ) : null}

      {overview.capability_statement ? (
        <Section surface="warm" aria-labelledby="statement-title">
          <Container className="flex flex-col gap-6">
            <div className="flex max-w-2xl flex-col gap-4">
              <Eyebrow>Capability statement</Eyebrow>
              <h2 id="statement-title" className="type-h2">Our capability statement</h2>
            </div>
            <ul className="border-t border-foreground/15"><DocumentRow doc={overview.capability_statement} /></ul>
          </Container>
        </Section>
      ) : null}

      <Section aria-labelledby="collab-title">
        <Container className="grid gap-10 lg:grid-cols-12 lg:items-end">
          <div className="flex flex-col gap-4 lg:col-span-7">
            <Eyebrow>Tender collaboration</Eyebrow>
            <h2 id="collab-title" className="type-h2">Working with prime contractors and partners</h2>
            <p className="type-body text-muted-foreground">
              We can contribute specialist software, cloud and security engineering to joint bids and partner-led delivery, as a subcontractor or a
              consortium member, where the opportunity suits our capabilities.
            </p>
          </div>
          <div className="lg:col-span-5 lg:justify-self-end">
            <Link href="/procurement/tender-collaboration" className="inline-flex min-h-11 items-center border border-navy px-5 type-button text-navy hover:bg-navy hover:text-white">
              How tender collaboration works
            </Link>
          </div>
        </Container>
      </Section>

      <RelatedInsights articles={insights} title="Insights for public-sector buyers" id="procurement-insights-title" />

      <ConversionBand
        title="Discuss a procurement requirement."
        body="Tell us about the opportunity, the procurement stage and any deadlines. We'll reply with a realistic view of how we could help."
        primary={{ label: "Start a procurement enquiry", href: "/procurement/enquiry" }}
        secondary={{ label: "Explore our capabilities", href: "/procurement/capabilities" }}
      />
    </>
  )
}
