import type { Metadata } from "next"
import Link from "next/link"
import { Suspense } from "react"

import { AccentRule, Eyebrow } from "@/components/editorial"
import { Container } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { LoadingSkeleton } from "@/components/system"
import { pageMetadata } from "@/lib/seo"
import { getPage, getSiteSettings } from "@/lib/site-data"

import { ContextualEnquiryForm } from "./enquiry-context"

export const metadata: Metadata = pageMetadata({
  title: "Contact us",
  description: "Discuss a software, cloud, security, AI or digital transformation project with Whizzonby, or contact us about procurement and partnership opportunities.",
  path: "/contact",
})

const enquiryTypes = [
  "New software, mobile or cloud projects",
  "Security reviews and remediation",
  "Modernising existing systems",
  "Ongoing technical support",
  "Procurement and tender opportunities",
  "Partnership and subcontracting opportunities",
]

export default async function ContactPage({ searchParams }: PageProps<"/contact">) {
  const [settings, privacy] = await Promise.all([getSiteSettings(), getPage("privacy")])
  const { contact } = settings

  return (
    <section aria-labelledby="contact-title">
      <Container className="grid gap-12 py-12 md:py-16 lg:grid-cols-12 lg:gap-16 lg:py-20">
        <div className="flex flex-col gap-7 lg:col-span-5">
          <Breadcrumbs items={[{ label: "Contact us" }]} />
          <div className="flex flex-col gap-4">
            <Eyebrow>Contact</Eyebrow>
            <h1 id="contact-title" className="type-h1">Let&apos;s discuss your technology requirements.</h1>
          </div>
          <AccentRule />
          <p className="type-lead text-muted-foreground">
            Tell us about your project, challenge or opportunity. We&apos;ll review your enquiry and get back to you to discuss it.
          </p>
          <div className="flex flex-col gap-3">
            <h2 className="type-h6">Enquiries we welcome</h2>
            <ul className="flex flex-col">
              {enquiryTypes.map((t) => (
                <li key={t} className="flex gap-3 border-b border-border py-3 type-body first:border-t">
                  <span aria-hidden className="mt-2.5 block h-0.5 w-4 shrink-0 bg-violet" />{t}
                </li>
              ))}
            </ul>
          </div>
          {contact.general_email || contact.procurement_email || contact.phone ? (
            <div className="flex flex-col gap-2">
              <h2 className="type-h6">Other ways to reach us</h2>
              <address className="flex flex-col gap-1.5 type-body not-italic">
                {contact.general_email ? <a href={`mailto:${contact.general_email}`} className="text-blue underline underline-offset-4">{contact.general_email}</a> : null}
                {contact.procurement_email ? <span>Procurement: <a href={`mailto:${contact.procurement_email}`} className="text-blue underline underline-offset-4">{contact.procurement_email}</a></span> : null}
                {contact.phone ? <a href={`tel:${contact.phone.replace(/\s+/g, "")}`} className="text-blue underline underline-offset-4">{contact.phone}</a> : null}
              </address>
            </div>
          ) : null}
          <p className="type-small text-muted-foreground">
            Interested in working together on a bid or programme? See <Link href="/partnerships" className="underline">partnership opportunities</Link>.
          </p>
        </div>

        <div className="lg:col-span-7">
          <div className="border-t-4 border-navy bg-background p-0 lg:border lg:border-t-4 lg:border-border lg:border-t-navy lg:p-10">
            <h2 className="sr-only">Enquiry form</h2>
            <Suspense fallback={<LoadingSkeleton lines={8} label="Loading the enquiry form" />}>
              <ContextualEnquiryForm searchParams={searchParams} privacyNoticePublished={privacy !== null} />
            </Suspense>
          </div>
        </div>
      </Container>
    </section>
  )
}
