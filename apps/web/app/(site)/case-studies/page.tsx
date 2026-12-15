import type { Metadata } from "next"
import Link from "next/link"
import { notFound } from "next/navigation"

import { AccentRule, ConversionBand, Eyebrow } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { ClassificationEyebrow, PortfolioPicture, StatusLabel, TechnologyList } from "@/components/portfolio"
import { getCaseStudies } from "@/lib/portfolio-data"
import { pageMetadata } from "@/lib/seo"
import { cn } from "@/lib/utils"

const DESCRIPTION = "Technical case studies: the challenge, the engineering approach, the architecture and what was built, described honestly with each project's current status."

export const metadata: Metadata = pageMetadata({ title: "Case studies", description: DESCRIPTION, path: "/case-studies" })

/**
 * Case study directory. With a handful of case studies, service and industry are shown on each
 * entry rather than as a separate filter UI. Returns 404 while none are published.
 */
export default async function CaseStudiesPage() {
  const studies = await getCaseStudies()
  if (studies.length === 0) notFound()
  const [lead, ...rest] = studies

  return (
    <>
      <section aria-labelledby="page-title" className="border-b border-border">
        <Container className="flex max-w-4xl flex-col gap-6 py-12 md:py-16 lg:py-20">
          <Breadcrumbs items={[{ label: "Case studies" }]} />
          <div className="flex flex-col gap-4">
            <Eyebrow>Case studies</Eyebrow>
            <h1 id="page-title" className="type-h1">A closer look at our engineering work.</h1>
          </div>
          <AccentRule />
          <p className="type-lead text-muted-foreground">{DESCRIPTION}</p>
        </Container>
      </section>

      <Section aria-labelledby="studies-title">
        <Container className="flex flex-col gap-12">
          <h2 id="studies-title" className="sr-only">All case studies</h2>
          {[lead, ...rest].map((cs, i) => {
            const featured = i === 0
            return (
              <article key={cs.slug} aria-labelledby={`cs-${cs.slug}`} className={cn("grid gap-8 border-t border-foreground/15 pt-10 first:border-t-0 first:pt-0", featured && cs.project.cover && "lg:grid-cols-12 lg:items-center lg:gap-14")}>
                {featured && cs.project.cover ? <PortfolioPicture image={cs.project.cover} sizes="(min-width: 1024px) 55vw, 100vw" className="lg:col-span-7" /> : null}
                <div className={cn("flex flex-col gap-4", featured && cs.project.cover ? "lg:col-span-5" : "max-w-4xl")}>
                  <ClassificationEyebrow classification={cs.project.classification} />
                  <h3 id={`cs-${cs.slug}`} className={featured ? "type-h2" : "type-h3"}>{cs.title}</h3>
                  {cs.summary ? <p className="type-lead text-muted-foreground">{cs.summary}</p> : null}
                  <dl className="grid gap-4 sm:grid-cols-2">
                    {cs.challenge_excerpt ? <div className="flex flex-col gap-1"><dt className="type-h6">Challenge</dt><dd className="type-small text-muted-foreground">{cs.challenge_excerpt}</dd></div> : null}
                    {cs.approach_excerpt ? <div className="flex flex-col gap-1"><dt className="type-h6">Engineering approach</dt><dd className="type-small text-muted-foreground">{cs.approach_excerpt}</dd></div> : null}
                  </dl>
                  <div className="flex flex-wrap items-center gap-3">
                    <StatusLabel status={cs.project.implementation_status} />
                    {cs.project.services.map((s) => <span key={s.slug} className="type-small text-muted-foreground">{s.title}</span>)}
                  </div>
                  <TechnologyList technologies={cs.project.technologies.slice(0, 6)} />
                  <Link href={cs.href} className="self-start type-body font-semibold underline underline-offset-4">
                    Read the case study<span className="sr-only">: {cs.title}</span>
                  </Link>
                </div>
              </article>
            )
          })}
        </Container>
      </Section>

      <ConversionBand
        id="cs-cta-title"
        title="Have a similar technology challenge?"
        body="Tell us what you need to achieve and we'll suggest a sensible first step."
        primary={{ label: "Start an enquiry", href: "/contact" }}
        secondary={{ label: "Explore our services", href: "/services" }}
      />
    </>
  )
}
