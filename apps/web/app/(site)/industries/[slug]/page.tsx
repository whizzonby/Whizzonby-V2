import type { Metadata } from "next"
import { TrackView } from "@/components/analytics/track-view"
import { RelatedInsights } from "@/components/insights"
import { getRelatedArticles } from "@/lib/insights-data"
import Link from "next/link"
import { notFound } from "next/navigation"

import { AccentRule, ConversionBand, DirectoryList, Eyebrow, PageHero, Prose, RuleList } from "@/components/editorial"
import { FaqList } from "@/components/editorial/faq-list"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { ProjectRow } from "@/components/portfolio"
import { contextHref } from "@/components/portfolio/views"
import { industryPresentation } from "@/lib/content/site"
import { photos, type Photo } from "@/lib/images"
import { getIndustries, getIndustry } from "@/lib/portfolio-data"
import { pageMetadata } from "@/lib/seo"
import type { IndustryDetail } from "@/types/portfolio"

const APPROVED = ["government-public-sector", "international-development", "financial-services", "education", "healthcare", "retail-commerce", "transport-logistics"]

/**
 * Lets this route block on params. Without it, after a revalidation Next.js regenerated a
 * fallback shell with unknown params and every request to the route returned 500 (Sprint 5
 * §3.2). Concrete paths still prerender, so redirects and 404s keep their status codes.
 */
export const instant = false

export async function generateStaticParams() {
  const industries = await getIndustries()
  return (industries.length > 0 ? industries.map((i) => i.slug) : APPROVED).map((slug) => ({ slug }))
}

function photoFor(i: IndustryDetail): Photo {
  if (i.image?.width && i.image.height) {
    return { src: i.image.url, alt: i.image.alt, width: i.image.width, height: i.image.height, credit: i.image.credit ?? "", sourceUrl: "" }
  }
  return photos[industryPresentation[i.slug] ?? "consultation"]
}

export async function generateMetadata({ params }: PageProps<"/industries/[slug]">): Promise<Metadata> {
  const { slug } = await params
  const i = await getIndustry(slug)
  if (!i) return { title: "Industry not found", robots: { index: false } }
  return pageMetadata({ title: i.seo?.title ?? i.title, description: i.seo?.description ?? i.summary, path: i.href, ogImage: photoFor(i).src })
}

/** Industry template (spec §18): capability-oriented, never claims of past sector work. */
/** Sectors that typically buy through formal procurement (Sprint 4 §39). */
const PROCUREMENT_SECTORS = new Set(["government-public-sector", "international-development", "education", "healthcare", "financial-services"])

export default async function IndustryPage({ params }: PageProps<"/industries/[slug]">) {
  const { slug } = await params
  const industry = await getIndustry(slug)
  if (!industry) notFound()
  const insights = await getRelatedArticles("industry", industry.slug)
  const service = industry.services[0]?.slug

  const titled = (items: Array<{ title: string; text?: string | null }>) => (
    <dl className="grid gap-x-10 md:grid-cols-2">
      {items.map((o) => (
        <div key={o.title} className="flex flex-col gap-1.5 border-t border-foreground/15 py-5">
          <dt className="type-h6">{o.title}</dt>
          {o.text ? <dd className="type-small text-muted-foreground">{o.text}</dd> : null}
        </div>
      ))}
    </dl>
  )

  return (
    <>
      <TrackView event="industry_view" subject={industry.slug} />
      {/* 1. Sector hero */}
      <PageHero
        eyebrow={industry.eyebrow ?? industry.title}
        title={industry.headline ?? industry.title}
        intro={<p>{industry.summary}</p>}
        photo={photoFor(industry)}
        breadcrumbs={<Breadcrumbs items={[{ label: "Industries", href: "/industries" }, { label: industry.title }]} />}
      />

      {/* 2–3. Introduction and challenges */}
      <Section aria-labelledby="challenges-title">
        <Container className="grid gap-12 lg:grid-cols-12 lg:gap-16">
          <div className="flex flex-col gap-5 lg:col-span-6">
            <Eyebrow>Introduction</Eyebrow>
            {industry.introduction ? <Prose html={industry.introduction} className="type-lead" /> : null}
          </div>
          {industry.challenges.length > 0 ? (
            <div className="flex flex-col gap-5 lg:col-span-6">
              <h2 id="challenges-title" className="type-h4">Common organisational challenges</h2>
              <RuleList items={industry.challenges} />
            </div>
          ) : null}
        </Container>
      </Section>

      {/* 4. Technology opportunities */}
      {industry.opportunities.length > 0 ? (
        <Section surface="warm" aria-labelledby="opportunities-title">
          <Container className="flex flex-col gap-8">
            <div className="flex flex-col gap-4"><Eyebrow>Opportunities</Eyebrow><h2 id="opportunities-title" className="type-h2">Where technology can help</h2></div>
            {titled(industry.opportunities)}
          </Container>
        </Section>
      ) : null}

      {/* 5. Potential solutions */}
      {industry.solutions.length > 0 ? (
        <Section aria-labelledby="solutions-title">
          <Container className="grid gap-12 lg:grid-cols-12">
            <div className="flex flex-col gap-4 lg:col-span-4">
              <Eyebrow>Potential solutions</Eyebrow>
              <h2 id="solutions-title" className="type-h3">Potential technology solutions include</h2>
              <AccentRule />
            </div>
            <div className="lg:col-span-8">{titled(industry.solutions)}</div>
          </Container>
        </Section>
      ) : null}

      {/* 6. Relevant services */}
      {industry.services.length > 0 ? (
        <Section surface="warm" aria-labelledby="services-title">
          <Container className="flex flex-col gap-8">
            <div className="flex flex-col gap-4"><Eyebrow>Services</Eyebrow><h2 id="services-title" className="type-h2">Relevant services</h2></div>
            <DirectoryList items={industry.services.map((s) => ({ href: `/services/${s.slug}`, title: s.title, summary: s.summary }))} />
          </Container>
        </Section>
      ) : null}

      {/* 7. Security and data protection */}
      {industry.considerations.length > 0 ? (
        <Section surface="navy" aria-labelledby="considerations-title">
          <Container className="flex flex-col gap-8">
            <div className="flex flex-col gap-4"><Eyebrow>Security and data protection</Eyebrow><h2 id="considerations-title" className="type-h2">Considerations we design for</h2></div>
            <dl className="grid gap-x-10 md:grid-cols-3">
              {industry.considerations.map((c) => (
                <div key={c.title} className="flex flex-col gap-2 border-t border-white/20 py-5">
                  <dt className="type-h5">{c.title}</dt>
                  {c.text ? <dd className="type-body text-muted-foreground">{c.text}</dd> : null}
                </div>
              ))}
            </dl>
          </Container>
        </Section>
      ) : null}

      {/* 8. Delivery approach */}
      {industry.delivery_note ? (
        <Section aria-labelledby="delivery-title">
          <Container className="grid gap-10 lg:grid-cols-12">
            <div className="flex flex-col gap-4 lg:col-span-4"><Eyebrow>Delivery</Eyebrow><h2 id="delivery-title" className="type-h3">How we would work with you</h2></div>
            <div className="lg:col-span-8"><Prose html={industry.delivery_note} /></div>
          </Container>
        </Section>
      ) : null}

      {/* 9. Relevant approved projects (hidden when none are published) */}
      {industry.projects.length > 0 ? (
        <Section aria-labelledby="industry-work-title">
          <Container className="flex flex-col gap-6">
            <h2 id="industry-work-title" className="type-h3">Related work</h2>
            <ul className="border-t border-foreground/15">{industry.projects.map((p) => <ProjectRow key={p.slug} project={p} />)}</ul>
          </Container>
        </Section>
      ) : null}

      {/* 10. FAQs */}
      {industry.faqs.length > 0 ? (
        <Section surface="warm" aria-labelledby="faq-title">
          <Container className="grid gap-12 lg:grid-cols-12">
            <div className="flex flex-col gap-4 lg:col-span-4"><Eyebrow>Questions</Eyebrow><h2 id="faq-title" className="type-h3">Frequently asked questions</h2></div>
            <div className="lg:col-span-8"><FaqList items={industry.faqs} structuredData /></div>
          </Container>
        </Section>
      ) : null}

      {/* Sprint 4: procurement centre links for sectors that usually buy through formal procurement. */}
      {PROCUREMENT_SECTORS.has(industry.slug) ? (
        <Section spacing="compact" aria-labelledby="industry-procurement-title">
          <Container className="grid gap-6 border-t-2 border-navy pt-8 lg:grid-cols-12 lg:items-center">
            <div className="flex flex-col gap-2 lg:col-span-8">
              <h2 id="industry-procurement-title" className="type-h4">Buying through a procurement process?</h2>
              <p className="type-body text-muted-foreground">Our procurement centre brings together our capabilities, supplier information and documents for evaluation teams.</p>
            </div>
            <div className="flex flex-wrap gap-3 lg:col-span-4 lg:justify-end">
              <Link href="/procurement" className="inline-flex min-h-11 items-center border border-navy px-5 type-button text-navy hover:bg-navy hover:text-white">Procurement centre</Link>
              <Link href="/procurement/enquiry" className="inline-flex min-h-11 items-center type-button text-blue underline underline-offset-4">Procurement enquiry</Link>
            </div>
          </Container>
        </Section>
      ) : null}

      {/* 11. Sector-specific CTA */}
      <RelatedInsights articles={insights} id="industry-insights-title" />

      <ConversionBand
        id="industry-cta-title"
        title={industry.cta_heading ?? `Discuss a ${industry.title.toLowerCase()} project`}
        body={industry.cta_text ?? "Tell us what you need to achieve and we'll suggest a sensible first step."}
        primary={{ label: "Start an enquiry", href: contextHref({ industry: industry.slug, service }) }}
        secondary={{ label: "All industries", href: "/industries" }}
      />
    </>
  )
}
