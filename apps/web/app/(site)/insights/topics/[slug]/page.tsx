import type { Metadata } from "next"
import { notFound } from "next/navigation"
import { Suspense } from "react"

import { AccentRule, Eyebrow } from "@/components/editorial"
import { ArticleGrid, Pager } from "@/components/insights"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { LoadingSkeleton } from "@/components/system"
import { getTopic, getTopics } from "@/lib/insights-data"
import { pageMetadata } from "@/lib/seo"

export const instant = false

export async function generateStaticParams() {
  const topics = (await getTopics()).filter((t) => t.article_count > 0)
  return topics.length > 0 ? topics.map((t) => ({ slug: t.slug })) : [{ slug: "none" }]
}

/** Thin topic pages (fewer articles than the indexable minimum) are noindex, follow (spec §13). */
export async function generateMetadata({ params }: PageProps<"/insights/topics/[slug]">): Promise<Metadata> {
  const { slug } = await params
  const t = await getTopic(slug)
  if (!t) return { title: "Topic not found", robots: { index: false } }
  return pageMetadata({ title: `${t.title} insights`, description: t.description ?? `Articles on ${t.title}.`, path: `/insights/topics/${t.slug}`, noindex: !t.indexable, follow: true })
}

export default async function TopicPage({ params, searchParams }: PageProps<"/insights/topics/[slug]">) {
  const { slug } = await params
  const t = await getTopic(slug)
  if (!t || t.article_count === 0) notFound()

  return (
    <>
      <section aria-labelledby="page-title" className="border-b border-border">
        <Container className="flex max-w-4xl flex-col gap-6 py-12 md:py-16">
          <Breadcrumbs items={[{ label: "Insights", href: "/insights" }, { label: t.title }]} />
          <div className="flex flex-col gap-4"><Eyebrow>Topic</Eyebrow><h1 id="page-title" className="type-h1">{t.title}</h1></div>
          <AccentRule />
          {t.description ? <p className="type-lead text-muted-foreground">{t.description}</p> : null}
          <p className="type-small text-muted-foreground">{t.article_count} {t.article_count === 1 ? "article" : "articles"}</p>
        </Container>
      </section>
      <Section aria-labelledby="articles-title">
        <Container className="flex flex-col gap-8">
          <h2 id="articles-title" className="sr-only">Articles</h2>
          <Suspense fallback={<LoadingSkeleton lines={6} label="Loading articles" />}>
            <TopicArticles slug={t.slug} searchParams={searchParams} />
          </Suspense>
        </Container>
      </Section>
    </>
  )
}

async function TopicArticles({ slug, searchParams }: { slug: string; searchParams: PageProps<"/insights/topics/[slug]">["searchParams"] }) {
  const sp = await searchParams
  const raw = Array.isArray(sp.page) ? sp.page[0] : sp.page
  const t = await getTopic(slug, Math.max(1, Math.min(500, Number(raw) || 1)))
  if (!t) return null
  return (
    <>
      <ArticleGrid articles={t.items} as="h3" />
      <Pager page={t.pagination.page} last={t.pagination.last_page} base={`/insights/topics/${t.slug}`} />
    </>
  )
}
