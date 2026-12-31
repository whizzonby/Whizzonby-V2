import type { Metadata } from "next"
import { notFound } from "next/navigation"

import { CaseStudyView } from "@/components/portfolio/views"
import { env } from "@/lib/env"
import { getCaseStudies, getCaseStudy } from "@/lib/portfolio-data"
import { jsonLdScript, pageMetadata } from "@/lib/seo"

/**
 * Lets this route block on params. Without it, after a revalidation Next.js regenerated a
 * fallback shell with unknown params and every request to the route returned 500 (Sprint 5
 * §3.2). Concrete paths still prerender, so redirects and 404s keep their status codes.
 */
export const instant = false

export async function generateStaticParams() {
  const studies = await getCaseStudies()
  return studies.length > 0 ? studies.map((s) => ({ slug: s.slug })) : [{ slug: "none" }]
}

export async function generateMetadata({ params }: PageProps<"/case-studies/[slug]">): Promise<Metadata> {
  const { slug } = await params
  const cs = await getCaseStudy(slug)
  if (!cs) return { title: "Case study not found", robots: { index: false } }
  return pageMetadata({
    title: cs.seo?.title ?? cs.title,
    description: cs.seo?.description ?? cs.summary ?? undefined,
    path: cs.href,
    ogImage: cs.project.cover && !cs.project.cover.url.endsWith(".svg") ? cs.project.cover.url : undefined,
  })
}

export default async function CaseStudyPage({ params }: PageProps<"/case-studies/[slug]">) {
  const { slug } = await params
  const cs = await getCaseStudy(slug)
  if (!cs) notFound()

  // Article: a technical write-up. No ratings, metrics or dates beyond what is published.
  const ld = {
    "@context": "https://schema.org",
    "@type": "Article",
    headline: cs.title,
    description: cs.summary ?? undefined,
    url: `${env.siteUrl}${cs.href}`,
    dateModified: cs.updated_at ?? undefined,
    author: { "@type": "Organization", name: "Whizzonby", url: env.siteUrl },
    publisher: { "@type": "Organization", name: "Whizzonby", url: env.siteUrl },
    about: { "@type": "CreativeWork", name: cs.project.title },
  }

  return (
    <>
      <CaseStudyView caseStudy={cs} />
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLdScript(ld) }} />
    </>
  )
}
