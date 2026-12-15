import type { Metadata } from "next"
import { notFound } from "next/navigation"

import { AccentRule, ConversionBand, DirectoryList, Eyebrow, Photograph } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { photos } from "@/lib/images"
import { getIndustries } from "@/lib/portfolio-data"
import { pageMetadata } from "@/lib/seo"

const DESCRIPTION = "How our software, cloud, security and data capabilities apply to government, development, finance, education, healthcare, retail and logistics organisations."

export const metadata: Metadata = pageMetadata({ title: "Industries", description: DESCRIPTION, path: "/industries" })

export default async function IndustriesPage() {
  const industries = await getIndustries()
  if (industries.length === 0) notFound()

  return (
    <>
      <section aria-labelledby="page-title" className="border-b border-border">
        <Container className="grid gap-10 py-12 md:py-16 lg:grid-cols-12 lg:items-center lg:gap-16 lg:py-20">
          <div className="flex flex-col gap-6 lg:col-span-7">
            <Breadcrumbs items={[{ label: "Industries" }]} />
            <div className="flex flex-col gap-4">
              <Eyebrow>Industries</Eyebrow>
              <h1 id="page-title" className="type-h1 max-w-[20ch]">Technology solutions for complex organisational needs.</h1>
            </div>
            <AccentRule />
            <p className="type-lead text-muted-foreground">{DESCRIPTION}</p>
            <p className="type-small text-muted-foreground">
              These are the sectors our capabilities are designed for. They describe how we can help, not a list of past clients. Where we have published work in a sector, it is shown on that sector&apos;s page.
            </p>
          </div>
          <Photograph photo={photos.workshop} priority sizes="(min-width: 1024px) 40vw, 100vw" className="lg:col-span-5" aspect="aspect-[4/3]" />
        </Container>
      </section>

      <Section aria-labelledby="sectors-title">
        <Container className="flex flex-col gap-8">
          <h2 id="sectors-title" className="type-h2">Sectors we support</h2>
          <DirectoryList items={industries.map((i) => ({ href: i.href, title: i.title, summary: i.summary }))} />
        </Container>
      </Section>

      <ConversionBand
        id="industries-cta-title"
        title="Working in a sector not listed here?"
        body="Our engineering capabilities apply across many kinds of organisation. Tell us about yours."
        primary={{ label: "Start an enquiry", href: "/contact" }}
        secondary={{ label: "Explore our services", href: "/services" }}
      />
    </>
  )
}
