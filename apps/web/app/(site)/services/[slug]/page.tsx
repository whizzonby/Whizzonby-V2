import type { Metadata } from "next"
import { TrackView } from "@/components/analytics/track-view"
import { RelatedInsights } from "@/components/insights"
import { getRelatedArticles } from "@/lib/insights-data"
import Link from "next/link"
import { notFound } from "next/navigation"

import { AccentRule, ConversionBand, DirectoryList, Eyebrow, PageHero, Photograph, Prose, RuleList, StageTimeline } from "@/components/editorial"
import { FaqList } from "@/components/editorial/faq-list"
import { TechnologyLabel } from "@/components/content"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { deliveryStages, servicePresentation } from "@/lib/content/site"
import { env } from "@/lib/env"
import { photos, type Photo } from "@/lib/images"
import { jsonLdScript, pageMetadata } from "@/lib/seo"
import { ProjectRow } from "@/components/portfolio"
import { getProjects } from "@/lib/portfolio-data"
import { brandName, getService, getServices, getSiteSettings } from "@/lib/site-data"
import type { ServiceDetail } from "@/types/api"

/** The seven approved services are prerendered. Fallback list used if the API is unreachable at build time. */
const APPROVED = ["software-engineering", "mobile-app-development", "cloud-devops", "cybersecurity", "ai-data", "digital-transformation", "managed-services"]

/**
 * Lets this route block on params. Without it, after a revalidation Next.js regenerated a
 * fallback shell with unknown params and every request to the route returned 500 (Sprint 5
 * §3.2). Concrete paths still prerender, so redirects and 404s keep their status codes.
 */
export const instant = false

export async function generateStaticParams() {
  const services = await getServices()
  const slugs = services.length > 0 ? services.map((s) => s.slug) : APPROVED
  return slugs.map((slug) => ({ slug }))
}

export async function generateMetadata({ params }: PageProps<"/services/[slug]">): Promise<Metadata> {
  const { slug } = await params
  const s = await getService(slug)
  if (!s) return { title: "Service not found", robots: { index: false } }
  return pageMetadata({
    title: s.seo?.title ?? s.title,
    description: s.seo?.description ?? s.summary,
    path: `/services/${s.slug}`,
    ogImage: s.image?.url ?? photoFor(s).src,
  })
}

function photoFor(s: ServiceDetail): Photo {
  if (s.image?.width && s.image.height) {
    return { src: s.image.url, alt: s.image.alt, width: s.image.width, height: s.image.height, credit: s.image.credit ?? "", sourceUrl: "" }
  }
  return photos[servicePresentation[s.slug]?.photo ?? "consultation"]
}

export default async function ServicePage({ params }: PageProps<"/services/[slug]">) {
  const { slug } = await params
  const [service, settings, work] = await Promise.all([getService(slug), getSiteSettings(), getProjects({ service: slug }, 3).catch(() => ({ projects: [], pagination: { total: 0, page: 1, per_page: 3, last_page: 1 } }))]) // related work is secondary: never fail the page for it
  if (!service) notFound()
  const insights = await getRelatedArticles("service", service.slug)

  const variant = servicePresentation[service.slug]?.variant ?? "split"
  const photo = photoFor(service)
  const contactHref = `/contact?service=${encodeURIComponent(service.slug)}`

  const serviceLd = {
    "@context": "https://schema.org",
    "@type": "Service",
    name: service.title,
    description: service.summary,
    serviceType: service.title,
    url: `${env.siteUrl}/services/${service.slug}`,
    provider: { "@type": "Organization", name: brandName(settings), url: env.siteUrl },
  }

  const hero = (
    <PageHero
      eyebrow={service.eyebrow ?? "Service"}
      title={service.headline ?? service.title}
      intro={<p>{service.summary}</p>}
      photo={variant === "split" ? photo : undefined}
      breadcrumbs={<Breadcrumbs items={[{ label: "Services", href: "/services" }, { label: service.title }]} />}
      actions={
        <>
      <TrackView event="service_view" subject={service.slug} />
          <Link href={contactHref} className="inline-flex h-11 items-center bg-navy px-5 type-button text-white hover:bg-navy-900">Discuss this service</Link>
          <a href="#capabilities" className="inline-flex h-11 items-center border border-foreground px-5 type-button hover:bg-foreground/5">What we provide</a>
        </>
      }
    />
  )

  const capabilities = (
    <div className="flex flex-col gap-10">
      <div className="flex max-w-2xl flex-col gap-4">
        <Eyebrow>Capabilities</Eyebrow>
        <h2 id="capabilities-title" className="type-h2">What we provide</h2>
      </div>
      <dl className="grid gap-x-10 gap-y-0 md:grid-cols-2">
        {service.capabilities.map((c) => (
          <div key={c.title} className="flex flex-col gap-1.5 border-t border-foreground/15 py-5">
            <dt className="type-h6">{c.title}</dt>
            {c.text ? <dd className="type-small text-muted-foreground">{c.text}</dd> : null}
          </div>
        ))}
      </dl>
    </div>
  )

  return (
    <>
      {hero}

      {variant === "band" ? (
        <div className="relative">
          <Photograph photo={photo} priority sizes="100vw" aspect="aspect-[16/7] max-h-[28rem] w-full" />
        </div>
      ) : null}

      {/* Introduction + challenges */}
      <Section aria-labelledby="challenges-title">
        <Container className="grid gap-12 lg:grid-cols-12 lg:gap-16">
          <div className="flex flex-col gap-5 lg:col-span-6">
            <Eyebrow>Overview</Eyebrow>
            {service.description ? <Prose html={service.description} className="type-lead" /> : <p className="type-lead">{service.summary}</p>}
          </div>
          {service.challenges.length > 0 ? (
            <div className="flex flex-col gap-5 lg:col-span-6">
              <h2 id="challenges-title" className="type-h4">Challenges we help with</h2>
              <RuleList items={service.challenges} />
            </div>
          ) : null}
        </Container>
      </Section>

      {/* Capabilities: editorial variant places a portrait photograph alongside */}
      <Section surface="warm" id="capabilities" aria-labelledby="capabilities-title">
        <Container className={variant === "editorial" ? "grid gap-12 lg:grid-cols-12 lg:gap-16" : undefined}>
          {variant === "editorial" ? (
            <>
              <Photograph photo={photo} sizes="(min-width: 1024px) 33vw, 100vw" aspect="aspect-[4/3] lg:aspect-[3/4]" className="lg:sticky lg:top-28 lg:col-span-4 lg:self-start" />
              <div className="lg:col-span-8">{capabilities}</div>
            </>
          ) : capabilities}
        </Container>
      </Section>

      {/* Deliverables + technologies */}
      <Section aria-labelledby="deliverables-title">
        <Container className="grid gap-12 lg:grid-cols-12 lg:gap-16">
          <div className="flex flex-col gap-5 lg:col-span-7">
            <Eyebrow>Deliverables</Eyebrow>
            <h2 id="deliverables-title" className="type-h3">What you typically receive</h2>
            <RuleList items={service.deliverables} />
          </div>
          {service.technologies.length > 0 ? (
            <div className="flex flex-col gap-5 lg:col-span-5">
              <Eyebrow>Technologies</Eyebrow>
              <h2 className="type-h3">Tools we commonly use</h2>
              <p className="type-small text-muted-foreground">We choose technology to suit the problem and your existing estate; these are typical, not prescriptive.</p>
              <ul className="flex flex-wrap gap-2" aria-label="Technologies">
                {service.technologies.map((t) => <li key={t}><TechnologyLabel className="px-3 py-1.5 type-small">{t}</TechnologyLabel></li>)}
              </ul>
            </div>
          ) : null}
        </Container>
      </Section>

      {/* Delivery methodology */}
      <Section surface="navy" aria-labelledby="method-title">
        <Container className="flex flex-col gap-10">
          <div className="flex flex-wrap items-end justify-between gap-4">
            <div className="flex flex-col gap-4">
              <Eyebrow>How we deliver</Eyebrow>
              <h2 id="method-title" className="type-h2">A structured delivery approach</h2>
            </div>
            <Link href="/our-approach" className="type-body font-semibold underline underline-offset-4">Our approach in detail</Link>
          </div>
          <StageTimeline stages={deliveryStages} />
        </Container>
      </Section>

      {/* Engagement models */}
      {service.engagement_models.length > 0 ? (
        <Section aria-labelledby="engagement-title">
          <Container className="grid gap-12 lg:grid-cols-12">
            <div className="flex flex-col gap-4 lg:col-span-4">
              <Eyebrow>Engagement models</Eyebrow>
              <h2 id="engagement-title" className="type-h3">How we can work together</h2>
              <AccentRule />
            </div>
            <dl className="grid gap-x-10 gap-y-8 sm:grid-cols-2 lg:col-span-8">
              {service.engagement_models.map((m) => (
                <div key={m.title} className="flex flex-col gap-2 border-t-2 border-navy pt-5">
                  <dt className="type-h5">{m.title}</dt>
                  {m.text ? <dd className="type-body text-muted-foreground">{m.text}</dd> : null}
                </div>
              ))}
            </dl>
          </Container>
        </Section>
      ) : null}

      {/* FAQs */}
      {service.faqs.length > 0 ? (
        <Section surface="warm" aria-labelledby="faq-title">
          <Container className="grid gap-12 lg:grid-cols-12">
            <div className="flex flex-col gap-4 lg:col-span-4">
              <Eyebrow>Questions</Eyebrow>
              <h2 id="faq-title" className="type-h3">Frequently asked questions</h2>
            </div>
            <div className="lg:col-span-8"><FaqList items={service.faqs} structuredData /></div>
          </Container>
        </Section>
      ) : null}

      {/* Related work (Sprint 3 §36): approved, published projects only; hidden when there are none */}
      {work.projects.length > 0 ? (
        <Section aria-labelledby="service-work-title">
          <Container className="flex flex-col gap-6">
            <div className="flex flex-wrap items-end justify-between gap-4">
              <div className="flex flex-col gap-4">
                <Eyebrow>Our work</Eyebrow>
                <h2 id="service-work-title" className="type-h3">Related work</h2>
              </div>
              {work.pagination.total > work.projects.length ? (
                <Link href={`/our-work?service=${service.slug}`} className="type-body font-semibold underline underline-offset-4">All related work</Link>
              ) : null}
            </div>
            <ul className="border-t border-foreground/15">{work.projects.map((p) => <ProjectRow key={p.slug} project={p} />)}</ul>
          </Container>
        </Section>
      ) : null}

      {/* Related services */}
      {service.related.length > 0 ? (
        <Section aria-labelledby="related-title">
          <Container className="flex flex-col gap-8">
            <h2 id="related-title" className="type-h3">Related services</h2>
            <DirectoryList items={service.related.map((r) => ({ href: `/services/${r.slug}`, title: r.title, summary: r.summary }))} />
          </Container>
        </Section>
      ) : null}

      <RelatedInsights articles={insights} id="service-insights-title" />

      <ConversionBand
        id="service-cta-title"
        title={`Discuss your requirements for ${service.title}`}
        body="Tell us what you need to achieve. We'll respond to discuss it and suggest a sensible first step."
        primary={{ label: "Start an enquiry", href: contactHref }}
        secondary={{ label: "All services", href: "/services" }}
      />

      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLdScript(serviceLd) }} />
    </>
  )
}
