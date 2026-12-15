import type { Metadata } from "next"
import { notFound } from "next/navigation"

import { SectionRenderer } from "@/components/cms/section-renderer"
import { PageHero, Prose } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { pageMetadata } from "@/lib/seo"
import { getPage, getSitemapEntries } from "@/lib/site-data"

/**
 * CMS pages (Sprint 2 §23), including legal notices once approved and published. Coded routes
 * (about, services…) take precedence, and those slugs are reserved in the CMS. Unpublished,
 * scheduled or deleted pages return 404 because the API never returns them.
 */
export async function generateStaticParams() {
  const entries = await getSitemapEntries()
  const slugs = entries.map((e) => e.path.replace(/^\//, "")).filter((s) => s && !s.includes("/"))
  // At least one param is required for prerendering; a non-existent slug simply renders a 404.
  return (slugs.length > 0 ? slugs : ["privacy"]).map((slug) => ({ slug }))
}

export async function generateMetadata({ params }: PageProps<"/[slug]">): Promise<Metadata> {
  const { slug } = await params
  const page = await getPage(slug)
  if (!page) return { title: "Page not found", robots: { index: false } }
  const base = pageMetadata({
    title: page.seo?.title ?? page.title,
    description: page.seo?.description ?? page.summary ?? undefined,
    path: `/${page.slug}`,
    noindex: page.seo?.robots?.includes("noindex"),
    ogImage: page.image?.url,
  })
  return page.seo?.canonical ? { ...base, alternates: { canonical: page.seo.canonical } } : base
}

export default async function CmsPage({ params }: PageProps<"/[slug]">) {
  const { slug } = await params
  const page = await getPage(slug)
  if (!page) notFound()

  const updated = page.updated_at ? new Date(page.updated_at).toLocaleDateString("en-GB", { day: "numeric", month: "long", year: "numeric", timeZone: "UTC" }) : null

  return (
    <>
      <PageHero
        eyebrow={page.type === "legal" ? "Legal" : undefined}
        title={page.title}
        intro={page.introduction ? <p>{page.introduction}</p> : undefined}
        breadcrumbs={<Breadcrumbs items={[{ label: page.title }]} />}
      />
      {page.body ? (
        <Section spacing="compact">
          <Container size="prose"><Prose html={page.body} /></Container>
        </Section>
      ) : null}
      <SectionRenderer sections={page.sections} />
      {page.type === "legal" && updated ? (
        <Section spacing="compact">
          <Container size="prose"><p className="type-caption">Last updated {updated}</p></Container>
        </Section>
      ) : null}
    </>
  )
}
