import type { Metadata } from "next"
import Link from "next/link"

import { ConversionBand, Eyebrow, PageHero, PrincipleList, SplitFeature } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { collaborationModels } from "@/lib/content/site"
import { photos } from "@/lib/images"
import { pageMetadata } from "@/lib/seo"

export const metadata: Metadata = pageMetadata({
  title: "Partnerships",
  description: "Whizzonby collaborates with technology consultancies, prime contractors, systems integrators and development organisations as a specialist engineering partner.",
  path: "/partnerships",
})

const audiences = [
  { title: "Technology consultancies", text: "Additional engineering capacity or specialist skills for client projects." },
  { title: "Prime contractors", text: "A dependable subcontractor for defined workstreams within larger programmes." },
  { title: "Systems integrators", text: "Integration, cloud and application engineering as part of a wider solution." },
  { title: "NGOs and development organisations", text: "Technology delivery for programmes that need practical, maintainable systems." },
  { title: "Businesses needing specialist capacity", text: "Engineers who can join an existing team and contribute quickly." },
]

export default function PartnershipsPage() {
  return (
    <>
      <PageHero
        eyebrow="Partnerships"
        title="Working with other organisations to deliver technology"
        intro={
          <p>
            We collaborate with consultancies, contractors, integrators and development organisations, either leading delivery or contributing
            specialist engineering to a larger team.
          </p>
        }
        photo={photos.collaboration}
        breadcrumbs={<Breadcrumbs items={[{ label: "Partnerships" }]} />}
        actions={<Link href="/contact?category=partnership" className="inline-flex h-11 items-center bg-navy px-5 type-button text-white hover:bg-navy-900">Discuss a partnership</Link>}
      />

      <Section aria-labelledby="who-title">
        <Container className="grid gap-12 lg:grid-cols-12">
          <div className="flex flex-col gap-4 lg:col-span-4">
            <Eyebrow>Who we work with</Eyebrow>
            <h2 id="who-title" className="type-h2">Organisations we&apos;re keen to collaborate with</h2>
          </div>
          <ul className="grid gap-x-10 gap-y-8 sm:grid-cols-2 lg:col-span-8">
            {audiences.map((a) => (
              <li key={a.title} className="flex flex-col gap-2 border-t-2 border-navy pt-5">
                <h3 className="type-h5">{a.title}</h3>
                <p className="type-body text-muted-foreground">{a.text}</p>
              </li>
            ))}
          </ul>
        </Container>
      </Section>

      <Section surface="warm" aria-labelledby="models-title">
        <Container className="flex flex-col gap-10">
          <div className="flex max-w-2xl flex-col gap-4">
            <Eyebrow>Collaboration models</Eyebrow>
            <h2 id="models-title" className="type-h2">Ways we can work together</h2>
            <p className="type-body text-muted-foreground">
              Each arrangement is agreed case by case, with responsibilities, interfaces and commercial terms set out in writing.
            </p>
          </div>
          <PrincipleList items={collaborationModels} />
        </Container>
      </Section>

      <SplitFeature photo={photos.remote} labelledBy="expect-title" photoAspect="aspect-[4/3] lg:aspect-[3/4]">
        <Eyebrow>What partners can expect</Eyebrow>
        <h2 id="expect-title" className="type-h2">Reliable delivery within your governance</h2>
        <p className="type-body text-muted-foreground">
          When we work as part of a wider team, we follow the lead organisation&apos;s standards, reporting and quality processes. We are clear about
          what we can deliver, document our work for handover, and raise risks early.
        </p>
        <p className="type-body text-muted-foreground">
          We do not list partner organisations on this website unless a partnership has been formally agreed.
        </p>
      </SplitFeature>

      <ConversionBand
        title="Explore a partnership with Whizzonby."
        body="Tell us about the opportunity, the capability you need and the timescales involved."
        primary={{ label: "Start a partnership enquiry", href: "/contact?category=partnership" }}
        secondary={{ label: "View our services", href: "/services" }}
      />
    </>
  )
}
