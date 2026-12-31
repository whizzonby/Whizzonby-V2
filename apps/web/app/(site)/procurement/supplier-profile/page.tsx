import type { Metadata } from "next"
import Link from "next/link"
import { notFound } from "next/navigation"

import { ConversionBand, Eyebrow, PageHero } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { CentreLink, ExternalLink, FactTable, ProcurementNav, VerificationNote } from "@/components/procurement"
import { formatDate, getProcurementOverview, getSupplierProfile } from "@/lib/procurement-data"
import { pageMetadata } from "@/lib/seo"

export const metadata: Metadata = pageMetadata({
  title: "Supplier profile",
  description: "Verified supplier information for procurement teams: company details, procurement contact, capabilities and verified registrations.",
  path: "/procurement/supplier-profile",
})

/**
 * Structured supplier profile (Sprint 4 §9). Every value comes from verified, published company
 * settings or verified supplier records. Unverified fields are omitted, not shown as placeholders.
 * The page doesn't exist until the registered legal name is verified.
 */
export default async function SupplierProfilePage() {
  const [profile, overview] = await Promise.all([getSupplierProfile(), getProcurementOverview()])
  if (!profile?.available) notFound()

  const c = profile.corporate
  const contact = profile.contact
  const email = contact.procurement_email ?? contact.general_email

  return (
    <>
      <PageHero
        eyebrow="Supplier profile"
        title={c.legal_name}
        intro={profile.description ? <p>{profile.description}</p> : undefined}
        breadcrumbs={<Breadcrumbs items={[{ label: "Procurement", href: "/procurement" }, { label: "Supplier profile" }]} />}
      />
      <ProcurementNav current="/procurement/supplier-profile" sections={overview.sections} />

      <Section aria-labelledby="corporate-title">
        <Container className="grid gap-12 lg:grid-cols-12">
          <div className="flex flex-col gap-4 lg:col-span-4">
            <Eyebrow>Corporate information</Eyebrow>
            <h2 id="corporate-title" className="type-h2">Company details</h2>
            <VerificationNote>Only details that have been checked against official records are shown. Where an official register is available, you can verify the entry yourself.</VerificationNote>
          </div>
          <div className="lg:col-span-8">
            <FactTable
              caption="Company details"
              facts={[
                { label: "Registered name", value: c.legal_name },
                { label: "Trading name", value: c.trading_name },
                { label: "Company type", value: c.company_type },
                {
                  label: "Company number",
                  value: c.company_number ? (
                    <span className="flex flex-wrap items-baseline gap-x-3">
                      {c.company_number}
                      {c.company_number_url ? <ExternalLink href={c.company_number_url}>View at Companies House</ExternalLink> : null}
                    </span>
                  ) : null,
                },
                { label: "Country of incorporation", value: c.country_of_incorporation },
                { label: "Registered office", value: c.registered_office ? <span className="whitespace-pre-line">{c.registered_office}</span> : null },
                { label: "VAT registration", value: c.vat_number },
                { label: "ICO registration", value: c.ico_registration },
                { label: "Website", value: c.website ? <ExternalLink href={c.website}>{c.website.replace(/^https?:\/\//, "")}</ExternalLink> : null },
              ]}
            />
          </div>
        </Container>
      </Section>

      {email || contact.phone ? (
        <Section surface="warm" aria-labelledby="contact-title">
          <Container className="grid gap-12 lg:grid-cols-12">
            <div className="flex flex-col gap-4 lg:col-span-4">
              <Eyebrow>Procurement contact</Eyebrow>
              <h2 id="contact-title" className="type-h2">Who to contact</h2>
            </div>
            <div className="flex flex-col gap-6 lg:col-span-8">
              <FactTable
                caption="Procurement contact"
                facts={[
                  { label: "Contact", value: contact.procurement_contact },
                  { label: "Email", value: email ? <a href={`mailto:${email}`} className="text-blue underline underline-offset-4">{email}</a> : null },
                  { label: "Telephone", value: contact.phone ? <a href={`tel:${contact.phone.replace(/[^+0-9]/g, "")}`} className="text-blue underline underline-offset-4">{contact.phone}</a> : null },
                ]}
              />
              <p className="type-body">Or use the <Link href="/procurement/enquiry" className="text-blue underline underline-offset-4">procurement enquiry form</Link>.</p>
            </div>
          </Container>
        </Section>
      ) : null}

      {profile.registrations.length > 0 ? (
        <Section aria-labelledby="registrations-title">
          <Container className="grid gap-12 lg:grid-cols-12">
            <div className="flex flex-col gap-4 lg:col-span-4">
              <Eyebrow>Supplier registrations</Eyebrow>
              <h2 id="registrations-title" className="type-h2">Verified registrations</h2>
              <VerificationNote>Registration on a platform lets buyers find and verify us. It does not by itself mean we are eligible for, or have been awarded, any contract.</VerificationNote>
            </div>
            <ul className="flex flex-col gap-6 lg:col-span-8">
              {profile.registrations.map((r) => (
                <li key={r.platform} className="border-t-2 border-navy pt-4">
                  <h3 className="type-h5">{r.platform}</h3>
                  <FactTable facts={[
                    { label: "Jurisdiction", value: r.jurisdiction },
                    { label: "Registration", value: r.registration_type },
                    { label: "Identifier", value: r.identifier },
                    { label: "Registered", value: formatDate(r.registered_on) },
                    { label: "Platform", value: r.official_url ? <ExternalLink href={r.official_url}>Official website</ExternalLink> : null },
                  ]} />
                </li>
              ))}
            </ul>
          </Container>
        </Section>
      ) : null}

      {profile.credentials.length > 0 || profile.insurance.length > 0 ? (
        <Section surface="warm" aria-labelledby="assurance-title">
          <Container className="flex flex-col gap-8">
            <div className="flex max-w-2xl flex-col gap-4">
              <Eyebrow>Verified credentials</Eyebrow>
              <h2 id="assurance-title" className="type-h2">Certifications and insurance</h2>
            </div>
            <ul className="grid gap-x-10 gap-y-8 md:grid-cols-2">
              {profile.credentials.map((cr) => (
                <li key={cr.name} className="flex flex-col gap-2 border-t-2 border-navy pt-4">
                  <h3 className="type-h5">{cr.name}</h3>
                  <p className="type-body text-muted-foreground">Issued by {cr.issuer}{cr.scope ? `. Scope: ${cr.scope}` : ""}</p>
                  <p className="type-small">{cr.expires_on ? `Valid until ${formatDate(cr.expires_on)}` : null}</p>
                  {cr.verification_url ? <ExternalLink href={cr.verification_url}>Verify with the issuer</ExternalLink> : null}
                </li>
              ))}
              {profile.insurance.map((i) => (
                <li key={i.type} className="flex flex-col gap-2 border-t-2 border-navy pt-4">
                  <h3 className="type-h5">{i.type}</h3>
                  <p className="type-body text-muted-foreground">{[i.provider, i.coverage ? `Limit ${i.coverage}` : null].filter(Boolean).join(". ")}</p>
                  {i.valid_until ? <p className="type-small">Valid until {formatDate(i.valid_until)}</p> : null}
                </li>
              ))}
            </ul>
          </Container>
        </Section>
      ) : null}

      <Section aria-labelledby="capability-title">
        <Container className="grid gap-12 lg:grid-cols-12">
          <div className="flex flex-col gap-4 lg:col-span-4">
            <Eyebrow>What we do</Eyebrow>
            <h2 id="capability-title" className="type-h2">Core service capabilities</h2>
            {profile.intended_markets ? <p className="type-body text-muted-foreground"><strong className="font-semibold text-foreground">Intended markets:</strong> {profile.intended_markets}</p> : null}
          </div>
          <div className="flex flex-col gap-10 lg:col-span-8">
            <ul className="grid gap-x-10 gap-y-8 sm:grid-cols-2">
              {profile.capabilities.map((s) => (
                <li key={s.slug}><CentreLink href={`/procurement/capabilities#${s.slug}`} title={s.title} text={s.summary} /></li>
              ))}
            </ul>
            <div className="flex flex-col gap-3">
              <h3 className="type-h4">Potential engagement models</h3>
              <p className="type-small text-muted-foreground">Ways we can work. These describe options, not existing contractual commitments.</p>
              <ul className="flex flex-wrap gap-2">
                {profile.engagement_models.map((m) => <li key={m.value} className="border border-border px-3 py-1.5 type-small">{m.label}</li>)}
              </ul>
            </div>
          </div>
        </Container>
      </Section>

      {profile.projects.length > 0 ? (
        <Section surface="warm" aria-labelledby="experience-title">
          <Container className="flex flex-col gap-8">
            <h2 id="experience-title" className="type-h2">Approved engineering experience</h2>
            <ul className="grid gap-x-10 gap-y-8 md:grid-cols-3">
              {profile.projects.map((p) => <li key={p.href}><CentreLink href={p.href} title={p.title} text={p.summary ?? ""} /></li>)}
            </ul>
          </Container>
        </Section>
      ) : null}

      <ConversionBand
        title="Need more supplier information?"
        body="Tell us what your process requires and we'll respond with the information we can verify."
        primary={{ label: "Discuss a procurement requirement", href: "/procurement/enquiry" }}
        secondary={overview.sections.documents ? { label: "Browse the document library", href: "/procurement/documents" } : undefined}
      />
    </>
  )
}
