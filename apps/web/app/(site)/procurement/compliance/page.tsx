import type { Metadata } from "next"
import { notFound } from "next/navigation"

import { ConversionBand, Eyebrow, PageHero, Prose } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { DocumentRow, ExternalLink, ProcurementNav, VerificationNote } from "@/components/procurement"
import { formatDate, getComplianceCentre, getProcurementOverview } from "@/lib/procurement-data"
import { pageMetadata } from "@/lib/seo"

export const metadata: Metadata = pageMetadata({
  title: "Compliance and assurance",
  description: "How Whizzonby approaches information security, data protection, engineering quality and accessibility, with any verified credentials.",
  path: "/procurement/compliance",
})

/**
 * Compliance and assurance centre (Sprint 4 §17). Each statement shows its basis (approved
 * policy, internal commitment, implemented control), so nothing reads as certification.
 * Independently issued credentials appear only once verified. Outstanding requirements stay
 * internal: there is no list of missing certifications here.
 */
export default async function CompliancePage() {
  const [centre, overview] = await Promise.all([getComplianceCentre(), getProcurementOverview()])
  if (!centre?.available) notFound()

  return (
    <>
      <PageHero
        eyebrow="Compliance and assurance"
        title="How we protect information and build quality in"
        intro={<p>Our approach to security, data protection, quality and accessibility. Each statement says what it is based on.</p>}
        breadcrumbs={<Breadcrumbs items={[{ label: "Procurement", href: "/procurement" }, { label: "Compliance & assurance" }]} />}
      />
      <ProcurementNav current="/procurement/compliance" sections={overview.sections} />

      {centre.topics.length > 0 ? (
        <Section aria-labelledby="topics-title">
          <Container className="flex flex-col gap-10">
            <div className="flex max-w-2xl flex-col gap-3">
              <h2 id="topics-title" className="type-h2">Our approach</h2>
              <VerificationNote>
                These statements describe our policies, commitments and the controls we operate. Unless a credential is listed below as
                independently verified, they are not a claim of certification or audited compliance.
              </VerificationNote>
            </div>
            <div className="flex flex-col divide-y divide-border border-y border-border">
              {centre.topics.map((t) => (
                <article key={t.key} aria-labelledby={`topic-${t.key}`} className="grid gap-6 py-10 lg:grid-cols-12">
                  <div className="flex flex-col gap-3 lg:col-span-4">
                    <h3 id={`topic-${t.key}`} className="type-h3">{t.title}</h3>
                    <p className="inline-flex self-start border border-border px-2.5 py-1 type-caption font-medium">Basis: {t.basis.label}</p>
                  </div>
                  <div className="flex flex-col gap-4 lg:col-span-8">
                    <p className="type-lead text-muted-foreground">{t.summary}</p>
                    {t.body ? <Prose html={t.body} /> : null}
                    {t.document ? <ul className="border-t border-foreground/15"><DocumentRow doc={t.document} /></ul> : null}
                  </div>
                </article>
              ))}
            </div>
          </Container>
        </Section>
      ) : null}

      {centre.credentials.length > 0 || centre.insurance.length > 0 || centre.registrations.length > 0 ? (
        <Section surface="warm" aria-labelledby="verified-title">
          <Container className="flex flex-col gap-8">
            <div className="flex max-w-2xl flex-col gap-4">
              <Eyebrow>Independently verifiable</Eyebrow>
              <h2 id="verified-title" className="type-h2">Verified credentials, insurance and registrations</h2>
            </div>
            <ul className="grid gap-x-10 gap-y-8 md:grid-cols-2">
              {centre.credentials.map((c) => (
                <li key={`c-${c.name}`} className="flex flex-col gap-2 border-t-2 border-navy pt-4">
                  <h3 className="type-h5">{c.name}</h3>
                  <p className="type-body text-muted-foreground">{c.type}, issued by {c.issuer}{c.scope ? `. Scope: ${c.scope}` : ""}</p>
                  {c.expires_on ? <p className="type-small">Valid until {formatDate(c.expires_on)}</p> : null}
                  {c.verification_url ? <ExternalLink href={c.verification_url}>Verify with the issuer</ExternalLink> : null}
                </li>
              ))}
              {centre.insurance.map((i) => (
                <li key={`i-${i.type}`} className="flex flex-col gap-2 border-t-2 border-navy pt-4">
                  <h3 className="type-h5">{i.type}</h3>
                  <p className="type-body text-muted-foreground">{[i.provider, i.coverage ? `Limit ${i.coverage}` : null, i.territorial_scope].filter(Boolean).join(". ")}</p>
                  {i.valid_until ? <p className="type-small">Valid until {formatDate(i.valid_until)}</p> : null}
                </li>
              ))}
              {centre.registrations.map((r) => (
                <li key={`r-${r.platform}`} className="flex flex-col gap-2 border-t-2 border-navy pt-4">
                  <h3 className="type-h5">{r.platform}</h3>
                  <p className="type-body text-muted-foreground">{[r.registration_type, r.jurisdiction].filter(Boolean).join(", ")}</p>
                  {r.identifier ? <p className="type-small">Identifier: {r.identifier}</p> : null}
                </li>
              ))}
            </ul>
          </Container>
        </Section>
      ) : null}

      {centre.policies.length > 0 ? (
        <Section aria-labelledby="policies-title">
          <Container className="flex flex-col gap-4">
            <h2 id="policies-title" className="type-h3">Approved policies</h2>
            <ul className="border-t border-foreground/15">{centre.policies.map((d) => <DocumentRow key={d.slug} doc={d} />)}</ul>
          </Container>
        </Section>
      ) : null}

      <ConversionBand
        title="Questions about our approach?"
        body="If your evaluation needs information that isn't published here, ask us. We'll tell you what we can provide and evidence."
        primary={{ label: "Ask a procurement question", href: "/procurement/enquiry" }}
      />
    </>
  )
}
