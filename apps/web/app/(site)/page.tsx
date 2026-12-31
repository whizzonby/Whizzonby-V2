import type { Metadata } from "next"
import { RelatedInsights } from "@/components/insights"
import { getFeaturedArticles } from "@/lib/insights-data"
import Link from "next/link"

import { AccentRule, ConversionBand, DirectoryList, Eyebrow, Photograph, PrincipleList, StageTimeline } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { Button } from "@/components/ui/button"
import { deliveryStages, engineeringPrinciples, positioning, sectors } from "@/lib/content/site"
import { env } from "@/lib/env"
import { photos } from "@/lib/images"
import { jsonLdScript, organizationJsonLd, pageMetadata } from "@/lib/seo"
import { ProjectFeature } from "@/components/portfolio"
import { getFeaturedProjects, getIndustries } from "@/lib/portfolio-data"
import { brandName, getServices, getSiteSettings } from "@/lib/site-data"

/*
 * Homepage (Sprint 2 §12, Sprint 3 §35).
 *  - "Technology in practice" shows up to three approved, published featured projects. With
 *    none published, the section isn't rendered at all (no placeholders).
 *  - Industries link to their pages while those pages are published.
 *  - Insights: omitted until there are approved articles (Sprint 5).
 */
export const metadata: Metadata = pageMetadata({
  title: "Technology Consulting & Engineering",
  description: "Whizzonby designs, builds, secures and operates digital solutions: software engineering, cloud and DevOps, cybersecurity, AI and data, and digital transformation.",
  path: "/",
})

export default async function HomePage() {
  const [services, settings, featured, industries, articles] = await Promise.all([getServices(), getSiteSettings(), getFeaturedProjects(3), getIndustries(), getFeaturedArticles(3)])
  const publishedIndustries = new Set(industries.map((i) => i.slug))
  const brand = brandName(settings)
  const org = organizationJsonLd(settings)
  const website = { "@context": "https://schema.org", "@type": "WebSite", name: brand, url: env.siteUrl, inLanguage: "en-GB" }

  return (
    <>
      {/* 1. Hero */}
      <section aria-labelledby="hero-title" className="border-b border-border">
        <Container className="grid gap-10 py-12 md:py-16 lg:grid-cols-12 lg:items-center lg:gap-14 lg:py-20">
          <div className="flex flex-col gap-7 lg:col-span-6">
            <Eyebrow>{positioning.line}</Eyebrow>
            <h1 id="hero-title" className="type-display max-w-[16ch]">{positioning.heroTitle}</h1>
            <AccentRule />
            <p className="type-lead max-w-xl text-muted-foreground">{positioning.heroIntro}</p>
            <div className="flex flex-wrap gap-3">
              <Button asChild size="lg"><Link href="/contact">Discuss Your Project</Link></Button>
              <Button asChild size="lg" variant="outline"><Link href="/services">Explore Our Capabilities</Link></Button>
            </div>
          </div>
          <div className="relative lg:col-span-6">
            <Photograph photo={photos.consultation} priority sizes="(min-width: 1024px) 48vw, 100vw" aspect="aspect-[4/3] lg:aspect-[5/4]" />
            <span aria-hidden className="absolute -bottom-3 left-6 hidden h-1.5 w-24 bg-violet lg:block" />
          </div>
        </Container>
      </section>

      {/* 2. Corporate introduction */}
      <Section aria-labelledby="intro-title">
        <Container className="grid gap-10 lg:grid-cols-12 lg:gap-16">
          <div className="flex flex-col gap-5 lg:col-span-5">
            <Eyebrow>Who we are</Eyebrow>
            <h2 id="intro-title" className="type-h2">Your technology partner, from strategy to delivery.</h2>
          </div>
          <div className="flex flex-col gap-5 type-lead text-muted-foreground lg:col-span-7">
            <p>
              Whizzonby brings software engineering, modern cloud infrastructure, security and applied AI together in one team. We help organisations
              decide what to build, build it properly and keep it running once people depend on it.
            </p>
            <p className="type-body">
              Our work covers the whole technology lifecycle: understanding the problem, designing an architecture that fits, engineering and testing the
              solution, deploying it safely and supporting it afterwards. We work remotely with clients across the UK and internationally, and we document
              what we build so your organisation keeps the knowledge.
            </p>
            <div><Link href="/about" className="type-body font-semibold text-blue underline underline-offset-4">More about Whizzonby</Link></div>
          </div>
        </Container>
      </Section>

      {/* 3. Core capabilities */}
      <Section surface="warm" aria-labelledby="capabilities-title">
        <Container className="flex flex-col gap-12">
          <div className="grid gap-6 lg:grid-cols-12 lg:items-end">
            <div className="flex flex-col gap-4 lg:col-span-7">
              <Eyebrow>Capabilities</Eyebrow>
              <h2 id="capabilities-title" className="type-h2">Engineering solutions for a changing world.</h2>
            </div>
            <p className="type-body text-muted-foreground lg:col-span-5">
              Seven service areas that can be engaged on their own or combined. A modernisation project, for example, often brings together software
              engineering, cloud infrastructure, security and ongoing support.
            </p>
          </div>
          {services.length > 0 ? (
            <DirectoryList items={services.map((s) => ({ href: `/services/${s.slug}`, title: s.title, summary: s.summary }))} />
          ) : (
            <p className="type-body text-muted-foreground">Service information is temporarily unavailable. Please <Link href="/contact" className="underline">contact us</Link>.</p>
          )}
        </Container>
      </Section>

      {/* 4. Engineering experience: only approved, published projects */}
      {featured.length > 0 ? (
        <Section aria-labelledby="practice-title">
          <Container className="flex flex-col gap-10">
            <div className="flex flex-wrap items-end justify-between gap-4">
              <div className="flex max-w-2xl flex-col gap-4">
                <Eyebrow>Engineering experience</Eyebrow>
                <h2 id="practice-title" className="type-h2">Technology in practice.</h2>
              </div>
              <Link href="/our-work" className="type-body font-semibold underline underline-offset-4">See all our work</Link>
            </div>
            <div>{featured.map((p, i) => <ProjectFeature key={p.slug} project={p} index={i} />)}</div>
          </Container>
        </Section>
      ) : null}

      {/* 5. Industries (target sectors, not claimed experience) */}
      <Section surface="navy" aria-labelledby="sectors-title">
        <Container className="grid gap-12 lg:grid-cols-12">
          <div className="flex flex-col gap-5 lg:col-span-4">
            <Eyebrow>Sectors</Eyebrow>
            <h2 id="sectors-title" className="type-h2">Technology for organisations that make a difference.</h2>
            <p className="type-body text-muted-foreground">
              Our services are designed for organisations with demanding requirements around accessibility, security, data protection and accountability.
            </p>
          </div>
          <ul className="grid gap-x-10 gap-y-8 sm:grid-cols-2 lg:col-span-8">
            {sectors.map((s) => (
              <li key={s.title} className="flex flex-col gap-2 border-t border-border pt-5">
                <h3 className="type-h5">
                  {publishedIndustries.has(s.slug)
                    ? <Link href={`/industries/${s.slug}`} className="underline-offset-4 hover:underline">{s.title}</Link>
                    : s.title}
                </h3>
                <p className="type-small text-muted-foreground">{s.text}</p>
              </li>
            ))}
          </ul>
        </Container>
      </Section>

      {/* 6. Delivery methodology */}
      <Section aria-labelledby="method-title">
        <Container className="flex flex-col gap-12">
          <div className="grid gap-6 lg:grid-cols-12 lg:items-end">
            <div className="flex flex-col gap-4 lg:col-span-7">
              <Eyebrow>How we work</Eyebrow>
              <h2 id="method-title" className="type-h2">A structured approach to technology delivery.</h2>
            </div>
            <div className="flex flex-col gap-4 lg:col-span-5">
              <p className="type-body text-muted-foreground">
                Every engagement follows the same disciplined stages, scaled to its size and risk, so you always know what is happening and what comes next.
              </p>
              <Link href="/our-approach" className="type-body font-semibold text-blue underline underline-offset-4">Read about our approach</Link>
            </div>
          </div>
          <StageTimeline stages={deliveryStages} />
        </Container>
      </Section>

      {/* 7. Security and engineering quality */}
      <Section surface="warm" aria-labelledby="quality-title">
        <Container className="grid items-start gap-12 lg:grid-cols-12 lg:gap-16">
          <Photograph photo={photos.security} sizes="(min-width: 1024px) 30vw, 100vw" aspect="aspect-[4/3] lg:aspect-[3/4]" className="lg:col-span-4" />
          <div className="flex flex-col gap-8 lg:col-span-8">
            <div className="flex flex-col gap-4">
              <Eyebrow>Engineering quality</Eyebrow>
              <h2 id="quality-title" className="type-h2">Built with security and reliability in mind.</h2>
              <p className="type-body max-w-2xl text-muted-foreground">
                Good engineering reduces risk. These principles shape how we design, build and operate systems. No system can be made perfectly secure,
                so we focus on sensible controls, visibility and the ability to recover.
              </p>
            </div>
            <PrincipleList items={engineeringPrinciples} />
          </div>
        </Container>
      </Section>

      {/* 8. Procurement and partnerships */}
      <Section aria-labelledby="partners-title">
        <Container className="grid gap-12 lg:grid-cols-12 lg:gap-16">
          <div className="flex flex-col gap-5 lg:col-span-6">
            <Eyebrow>Procurement and partnerships</Eyebrow>
            <h2 id="partners-title" className="type-h2">A technology delivery partner for ambitious organisations.</h2>
            <p className="type-body text-muted-foreground">
              We welcome conversations about public-sector technology projects, international development programmes and collaboration with other
              technology providers, whether we lead the work or contribute specialist engineering to a wider team.
            </p>
            <p className="type-body text-muted-foreground">
              Procurement teams can find our capabilities, supplier information and approved documents in one place, and contact us about a specific
              requirement.
            </p>
            <div className="flex flex-wrap gap-3 pt-2">
              <Button asChild variant="secondary"><Link href="/procurement">Procurement resource centre</Link></Button>
              <Button asChild variant="outline"><Link href="/procurement/tender-collaboration">Tender collaboration</Link></Button>
            </div>
          </div>
          <ul className="flex flex-col lg:col-span-6">
            {["Public-sector technology projects", "International development programmes", "Subcontracting and specialist engineering", "Systems integration", "Consortium collaboration"].map((t) => (
              <li key={t} className="flex items-center justify-between gap-4 border-b border-border py-4 type-h6 first:border-t">
                {t}
                <span aria-hidden className="h-0.5 w-6 bg-violet" />
              </li>
            ))}
          </ul>
        </Container>
      </Section>

      {/* 10. Final conversion */}
      {/* Insights appear only once articles are live (Sprint 6 §16). */}
      <RelatedInsights articles={articles} title="Latest insights" id="home-insights-title" />

      <ConversionBand
        title="Let's build something that makes a difference."
        body="Tell us about the challenge you are facing. We'll discuss it with you and suggest a sensible next step, whether or not that involves working with us."
        primary={{ label: "Discuss Your Project", href: "/contact" }}
        secondary={{ label: "Explore Partnership Opportunities", href: "/partnerships" }}
      />

      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLdScript(website) }} />
      {org ? <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLdScript(org) }} /> : null}
    </>
  )
}
