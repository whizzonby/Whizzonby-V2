import type { Metadata } from "next"
import Link from "next/link"

import { ConversionBand, DirectoryList, Eyebrow, PageHero, StageTimeline } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { deliveryStages } from "@/lib/content/site"
import { photos } from "@/lib/images"
import { pageMetadata } from "@/lib/seo"
import { getServices } from "@/lib/site-data"

export const metadata: Metadata = pageMetadata({
  title: "Services",
  description: "Software engineering, mobile applications, cloud and DevOps, cybersecurity, AI and data, digital transformation and managed technical services.",
  path: "/services",
})

const challenges = [
  { problem: "Processes depend on spreadsheets, email and re-keying", services: "Software engineering, digital transformation" },
  { problem: "A critical system is ageing and risky to change", services: "Software engineering, cloud and DevOps, managed services" },
  { problem: "Releases are slow, manual and stressful", services: "Cloud and DevOps" },
  { problem: "You are unsure how exposed your systems are", services: "Cybersecurity, cloud and DevOps" },
  { problem: "Data is scattered and decisions rely on guesswork", services: "AI and data, software engineering" },
  { problem: "Nobody looks after a system once it is live", services: "Managed technical services" },
]

const engagementModels = [
  { title: "Discovery and advisory", text: "A short engagement to understand a problem and recommend a way forward." },
  { title: "Defined project", text: "Agreed scope, milestones and acceptance criteria for a specific outcome." },
  { title: "Embedded engineering", text: "Our engineers working within your team and processes." },
  { title: "Ongoing support", text: "Continuing maintenance and improvement once a system is live." },
]

export default async function ServicesPage() {
  const services = await getServices()

  return (
    <>
      <PageHero
        eyebrow="Services"
        title="Technology capabilities across the full lifecycle"
        intro={<p>From the first conversation about a problem to supporting a system for years after it goes live, we provide the engineering, infrastructure and security expertise to deliver it properly.</p>}
        photo={photos.transformation}
        breadcrumbs={<Breadcrumbs items={[{ label: "Services" }]} />}
        actions={<Link href="/contact" className="type-body font-semibold text-blue underline underline-offset-4">Discuss your requirements</Link>}
      />

      <Section aria-labelledby="directory-title">
        <Container className="flex flex-col gap-10">
          <div className="flex max-w-3xl flex-col gap-4">
            <Eyebrow>Service areas</Eyebrow>
            <h2 id="directory-title" className="type-h2">Seven ways we can help</h2>
          </div>
          <DirectoryList items={services.map((s) => ({ href: `/services/${s.slug}`, title: s.title, summary: s.summary }))} />
        </Container>
      </Section>

      <Section surface="warm" aria-labelledby="challenges-title">
        <Container className="grid gap-12 lg:grid-cols-12">
          <div className="flex flex-col gap-4 lg:col-span-4">
            <Eyebrow>Common challenges</Eyebrow>
            <h2 id="challenges-title" className="type-h2">Start from the problem, not the technology</h2>
            <p className="type-body text-muted-foreground">
              Most engagements combine services. A modernisation project often involves architecture, cloud infrastructure, application security and
              ongoing technical support together.
            </p>
          </div>
          <div className="lg:col-span-8">
            <table className="w-full border-collapse text-left">
              <caption className="sr-only">Common challenges and the services that address them</caption>
              <thead>
                <tr className="border-b-2 border-foreground/25">
                  <th scope="col" className="py-3 pr-6 type-label">Challenge</th>
                  <th scope="col" className="py-3 type-label">Services involved</th>
                </tr>
              </thead>
              <tbody>
                {challenges.map((c) => (
                  <tr key={c.problem} className="border-b border-foreground/15 align-top">
                    <td className="py-4 pr-6 type-body font-semibold">{c.problem}</td>
                    <td className="py-4 type-body text-muted-foreground">{c.services}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Container>
      </Section>

      <Section aria-labelledby="models-title">
        <Container className="grid gap-12 lg:grid-cols-12">
          <div className="flex flex-col gap-4 lg:col-span-4">
            <Eyebrow>Engagement models</Eyebrow>
            <h2 id="models-title" className="type-h2">Ways of working together</h2>
            <p className="type-body text-muted-foreground">
              Complex work is priced on its scope, so we don&apos;t publish fixed prices. After an initial conversation we propose the engagement model
              that fits.
            </p>
          </div>
          <dl className="grid gap-x-10 gap-y-8 sm:grid-cols-2 lg:col-span-8">
            {engagementModels.map((m) => (
              <div key={m.title} className="flex flex-col gap-2 border-t-2 border-navy pt-5">
                <dt className="type-h5">{m.title}</dt>
                <dd className="type-body text-muted-foreground">{m.text}</dd>
              </div>
            ))}
          </dl>
        </Container>
      </Section>

      <Section surface="warm" aria-labelledby="delivery-title">
        <Container className="flex flex-col gap-10">
          <div className="flex flex-wrap items-end justify-between gap-4">
            <div className="flex flex-col gap-4">
              <Eyebrow>Delivery approach</Eyebrow>
              <h2 id="delivery-title" className="type-h2">One disciplined way of delivering</h2>
            </div>
            <Link href="/our-approach" className="type-body font-semibold text-blue underline underline-offset-4">Our approach in detail</Link>
          </div>
          <StageTimeline stages={deliveryStages} />
        </Container>
      </Section>

      <ConversionBand
        title="Not sure which service you need?"
        body="Describe the challenge and we'll help you work out the right combination."
        primary={{ label: "Discuss Your Project", href: "/contact" }}
      />
    </>
  )
}
