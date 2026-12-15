import type { Metadata } from "next"

import { ConversionBand, Eyebrow, PageHero, PrincipleList, SplitFeature } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { philosophy, values } from "@/lib/content/site"
import { photos } from "@/lib/images"
import { pageMetadata } from "@/lib/seo"
import { getSiteSettings } from "@/lib/site-data"

export const metadata: Metadata = pageMetadata({
  title: "About us",
  description: "Whizzonby is a UK technology company that designs, builds, secures and operates digital solutions. Our mission, engineering philosophy and values.",
  path: "/about",
})

export default async function AboutPage() {
  const settings = await getSiteSettings()
  // Statements of company facts appear only when verified (e.g. country of incorporation).
  const incorporated = settings.company.country_of_incorporation

  return (
    <>
      <PageHero
        eyebrow="About Whizzonby"
        title="An engineering-led technology company"
        intro={
          <p>
            Whizzonby is a {incorporated ? `technology company incorporated in ${incorporated}` : "UK technology company"}. We design, build, secure and
            operate digital solutions for organisations that need technology they can rely on.
          </p>
        }
        photo={photos.team}
        breadcrumbs={<Breadcrumbs items={[{ label: "About us" }]} />}
      />

      <Section aria-labelledby="mission-title">
        <Container className="grid gap-12 lg:grid-cols-2 lg:gap-20">
          <div className="flex flex-col gap-4">
            <Eyebrow>Our mission</Eyebrow>
            <h2 id="mission-title" className="type-h3">
              To help organisations solve meaningful challenges through secure, reliable and thoughtfully engineered technology.
            </h2>
          </div>
          <div className="flex flex-col gap-4">
            <Eyebrow>Our vision</Eyebrow>
            <p className="type-h3 font-semibold">
              To become a dependable international technology partner recognised for engineering quality, practical innovation and responsible digital
              transformation.
            </p>
          </div>
        </Container>
      </Section>

      <Section surface="warm" aria-labelledby="philosophy-title">
        <Container className="grid gap-12 lg:grid-cols-12">
          <div className="flex flex-col gap-4 lg:col-span-4">
            <Eyebrow>Engineering philosophy</Eyebrow>
            <h2 id="philosophy-title" className="type-h2">How we think about technology</h2>
            <p className="type-body text-muted-foreground">Five principles guide the decisions we make on every engagement.</p>
          </div>
          <ol className="flex flex-col lg:col-span-8">
            {philosophy.map((p, i) => (
              <li key={p.title} className="grid grid-cols-[2.5rem_1fr] gap-4 border-b border-foreground/15 py-6 first:border-t">
                <span className="type-small font-semibold tabular-nums text-accent-ink" aria-hidden>{String(i + 1).padStart(2, "0")}</span>
                <div className="flex flex-col gap-2">
                  <h3 className="type-h5">{p.title}</h3>
                  <p className="type-body text-muted-foreground">{p.text}</p>
                </div>
              </li>
            ))}
          </ol>
        </Container>
      </Section>

      <Section aria-labelledby="values-title">
        <Container className="flex flex-col gap-10">
          <div className="flex max-w-2xl flex-col gap-4">
            <Eyebrow>Our values</Eyebrow>
            <h2 id="values-title" className="type-h2">The commitments we hold ourselves to</h2>
            <p className="type-body text-muted-foreground">
              These are the standards we commit to in how we work with clients, partners and each other.
            </p>
          </div>
          <PrincipleList items={values} />
        </Container>
      </Section>

      <SplitFeature photo={photos.remote} surface="warm" reverse labelledBy="reach-title" photoAspect="aspect-[4/3] lg:aspect-[3/4]">
        <Eyebrow>Working internationally</Eyebrow>
        <h2 id="reach-title" className="type-h2">Remote delivery, wherever you are</h2>
        <p className="type-body text-muted-foreground">
          We deliver remotely, working with clients in the UK and internationally through video meetings, shared tools and well-documented processes.
          Engagements can be arranged around different time zones, and we can travel for workshops and key milestones when that helps.
        </p>
        <p className="type-body text-muted-foreground">
          Remote delivery works because it is structured: agreed communication rhythms, visible progress through working software, and written
          decisions that everyone can refer back to.
        </p>
      </SplitFeature>

      <ConversionBand
        title="Talk to us about your requirements."
        body="Whether you have a defined project or an early idea, we're happy to discuss it and suggest a practical way forward."
        primary={{ label: "Discuss Your Project", href: "/contact" }}
        secondary={{ label: "How we work", href: "/our-approach" }}
      />
    </>
  )
}
