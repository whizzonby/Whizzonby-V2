import type { Metadata } from "next"
import Link from "next/link"
import { notFound } from "next/navigation"
import { Suspense } from "react"

import { TrackView } from "@/components/analytics/track-view"
import { AccentRule, Eyebrow, PrincipleList, StageTimeline } from "@/components/editorial"
import { FaqList } from "@/components/editorial/faq-list"
import { ApiPicture } from "@/components/insights"
import { Container, Section } from "@/components/layout"
import { getLandingPage } from "@/lib/insights-data"
import { pageMetadata } from "@/lib/seo"
import { getPage } from "@/lib/site-data"

import { EnquiryForm } from "../../contact/enquiry-form"

export const instant = false

export function generateStaticParams() {
  return [{ slug: "none" }]
}

/**
 * Campaign landing pages (Sprint 6 §19). Only approved, published pages exist. The enquiry form
 * carries the campaign so the enquiry, lead and opportunity are attributed to it. Pages are
 * noindex unless the marketer marked them indexable (most campaign pages are for a specific
 * audience and shouldn't compete with the main service pages in search).
 */
export async function generateMetadata({ params }: PageProps<"/campaigns/[slug]">): Promise<Metadata> {
  const { slug } = await params
  const p = await getLandingPage(slug)
  if (!p) return { title: "Page not found", robots: { index: false } }
  const og = p.seo.og_image ?? p.image
  return pageMetadata({
    title: p.seo.title ?? p.title,
    description: p.seo.description ?? p.content.hero.intro ?? undefined,
    path: `/campaigns/${p.slug}`,
    noindex: !p.indexable || p.seo.robots?.includes("noindex"),
    follow: true,
    ogImage: og && !og.url.endsWith(".svg") ? og.url : `/api/og/campaign/${p.slug}`,
  })
}

export default async function CampaignPage({ params }: PageProps<"/campaigns/[slug]">) {
  const { slug } = await params
  const [p, privacy] = await Promise.all([getLandingPage(slug), getPage("privacy").catch(() => null)])
  if (!p) notFound()
  const c = p.content

  return (
    <>
      <TrackView event="campaign_landing_view" subject={p.slug} />
      <section aria-labelledby="page-title" className="border-b border-border">
        <Container className={p.image ? "grid gap-10 py-12 md:py-16 lg:grid-cols-12 lg:items-center" : "flex max-w-4xl flex-col gap-6 py-12 md:py-16"}>
          <div className={p.image ? "flex flex-col gap-6 lg:col-span-7" : "flex flex-col gap-6"}>
            <div className="flex flex-col gap-4">
              {c.hero.eyebrow || p.audience_label ? <Eyebrow>{c.hero.eyebrow ?? p.audience_label}</Eyebrow> : null}
              <h1 id="page-title" className="type-h1 max-w-[22ch]">{c.hero.headline ?? p.title}</h1>
            </div>
            <AccentRule />
            {c.hero.intro ? <p className="type-lead max-w-2xl text-muted-foreground">{c.hero.intro}</p> : null}
            <p><a href="#enquiry" className="type-small font-semibold underline underline-offset-4">{c.cta.label}</a></p>
          </div>
          {p.image ? <div className="lg:col-span-5"><ApiPicture image={p.image} sizes="(min-width: 1024px) 40vw, 100vw" priority /></div> : null}
        </Container>
      </section>

      {c.problem.html ? (
        <Section aria-labelledby="problem-title">
          <Container size="prose" className="flex flex-col gap-5">
            <h2 id="problem-title" className="type-h2">{c.problem.heading ?? "The challenge"}</h2>
            <div className="type-body [&_a]:text-blue [&_a]:underline [&_a]:underline-offset-4" dangerouslySetInnerHTML={{ __html: c.problem.html }} />
          </Container>
        </Section>
      ) : null}

      {c.capabilities.items.length > 0 ? (
        <Section surface="warm" aria-labelledby="capabilities-title">
          <Container className="flex flex-col gap-8">
            <h2 id="capabilities-title" className="type-h2">{c.capabilities.heading ?? "How we can help"}</h2>
            <PrincipleList items={c.capabilities.items} />
            {p.service ? <p className="type-small"><Link href={`/services/${p.service.slug}`} className="font-semibold underline underline-offset-4">More about {p.service.title}</Link></p> : null}
          </Container>
        </Section>
      ) : null}

      {c.approach.steps.length > 0 ? (
        <Section aria-labelledby="approach-title">
          <Container className="flex flex-col gap-8">
            <h2 id="approach-title" className="type-h2">{c.approach.heading ?? "Our approach"}</h2>
            <StageTimeline stages={c.approach.steps} />
          </Container>
        </Section>
      ) : null}

      {c.experience.items.length > 0 ? (
        <Section surface="warm" aria-labelledby="experience-title">
          <Container className="flex flex-col gap-6">
            <h2 id="experience-title" className="type-h2">{c.experience.heading ?? "Relevant work"}</h2>
            <ul className="grid gap-6 md:grid-cols-2">
              {c.experience.items.map((e) => (
                <li key={e.href} className="relative flex flex-col gap-2 border-t border-border pt-4">
                  <h3 className="type-h5"><Link href={e.href} className="after:absolute after:inset-0 hover:underline hover:underline-offset-4">{e.title}</Link></h3>
                  {e.summary ? <p className="type-small text-muted-foreground">{e.summary}</p> : null}
                </li>
              ))}
            </ul>
          </Container>
        </Section>
      ) : null}

      {c.faqs.length > 0 ? (
        <Section aria-labelledby="faq-title">
          <Container size="prose" className="flex flex-col gap-6">
            <h2 id="faq-title" className="type-h2">Questions</h2>
            <FaqList items={c.faqs} />
          </Container>
        </Section>
      ) : null}

      <Section surface="warm" aria-labelledby="enquiry-title" id="enquiry">
        <Container className="grid gap-10 lg:grid-cols-12">
          <div className="flex flex-col gap-4 lg:col-span-4">
            <h2 id="enquiry-title" className="type-h2">{c.cta.heading}</h2>
            {c.cta.text ? <p className="type-body text-muted-foreground">{c.cta.text}</p> : null}
          </div>
          <div className="lg:col-span-8">
            <Suspense fallback={null}>
            <EnquiryForm privacyNoticePublished={privacy !== null} campaign={p.slug}
              context={[...(p.service ? [{ key: "service" as const, slug: p.service.slug, label: p.service.title }] : []), ...(p.industry ? [{ key: "industry" as const, slug: p.industry.slug, label: p.industry.title }] : [])]} />
            </Suspense>
          </div>
        </Container>
      </Section>
    </>
  )
}
