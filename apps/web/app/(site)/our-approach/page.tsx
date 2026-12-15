import type { Metadata } from "next"

import { ConversionBand, Eyebrow, PageHero, Photograph, PrincipleList } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { approachStages, governance } from "@/lib/content/site"
import { photos } from "@/lib/images"
import { pageMetadata } from "@/lib/seo"
import { cn } from "@/lib/utils"

export const metadata: Metadata = pageMetadata({
  title: "Our approach",
  description: "How Whizzonby structures technology delivery: discovery, planning and architecture, engineering, quality assurance, deployment and continuous support.",
  path: "/our-approach",
})

export default function OurApproachPage() {
  return (
    <>
      <PageHero
        eyebrow="Our approach"
        title="How we deliver technology projects"
        intro={
          <p>
            Our delivery methodology follows six stages, scaled to the size and risk of each engagement. It is designed so you always know what is
            happening, what has been decided and what comes next.
          </p>
        }
        photo={photos.workshop}
        breadcrumbs={<Breadcrumbs items={[{ label: "Our approach" }]} />}
      />

      <nav aria-label="Stages on this page" className="border-b border-border bg-warm">
        <Container>
          <ol className="flex gap-1 overflow-x-auto py-3">
            {approachStages.map((s, i) => (
              <li key={s.id} className="shrink-0">
                <a href={`#${s.id}`} className="inline-flex min-h-11 items-center gap-2 rounded-md px-3 type-small font-semibold hover:bg-foreground/5">
                  <span className="tabular-nums text-accent-ink">{i + 1}</span>{s.title}
                </a>
              </li>
            ))}
          </ol>
        </Container>
      </nav>

      {approachStages.map((stage, i) => {
        const photo = stage.photo ? photos[stage.photo] : null
        return (
          <Section key={stage.id} id={stage.id} surface={i % 2 === 1 ? "warm" : "white"} aria-labelledby={`${stage.id}-title`} className="scroll-mt-24">
            <Container className="grid gap-10 lg:grid-cols-12 lg:gap-16">
              <div className={cn("flex flex-col gap-5", photo ? "lg:col-span-7" : "lg:col-span-6")}>
                <p className="type-eyebrow text-accent-ink">Stage {i + 1}</p>
                <h2 id={`${stage.id}-title`} className="type-h2">{stage.title}</h2>
                <p className="type-lead text-muted-foreground">{stage.summary}</p>
              </div>
              <div className={cn("flex flex-col gap-6", photo ? "lg:col-span-5" : "lg:col-span-6")}>
                {photo ? <Photograph photo={photo} sizes="(min-width: 1024px) 35vw, 100vw" aspect="aspect-[4/3]" /> : null}
                <ul className="flex flex-col">
                  {stage.points.map((p) => (
                    <li key={p} className="flex gap-4 border-b border-foreground/15 py-3 type-body first:border-t">
                      <span aria-hidden className="mt-2.5 block h-0.5 w-4 shrink-0 bg-violet" />{p}
                    </li>
                  ))}
                </ul>
              </div>
            </Container>
          </Section>
        )
      })}

      <Section surface="navy" aria-labelledby="governance-title">
        <Container className="grid gap-12 lg:grid-cols-12">
          <div className="flex flex-col gap-4 lg:col-span-4">
            <Eyebrow>Throughout every engagement</Eyebrow>
            <h2 id="governance-title" className="type-h2">Governance and collaboration</h2>
            <p className="type-body text-muted-foreground">
              Alongside the stages, these practices keep work transparent and under control.
            </p>
          </div>
          <div className="lg:col-span-8"><PrincipleList items={governance} /></div>
        </Container>
      </Section>

      <ConversionBand
        title="Start with a conversation."
        body="We'll talk through what you need, then suggest whether a discovery phase, a defined project or ongoing support makes sense."
        primary={{ label: "Discuss Your Project", href: "/contact" }}
        secondary={{ label: "Explore our services", href: "/services" }}
      />
    </>
  )
}
