import type { Metadata } from "next"
import Link from "next/link"
import { notFound } from "next/navigation"
import { Suspense } from "react"

import { AccentRule, ConversionBand, Eyebrow } from "@/components/editorial"
import { ArticleGrid, Pager } from "@/components/insights"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { LoadingSkeleton } from "@/components/system"
import { getArticles, getFeaturedArticles } from "@/lib/insights-data"
import { pageMetadata } from "@/lib/seo"

const DESCRIPTION = "Technical articles and practical guidance on software engineering, cloud infrastructure, cybersecurity, data and digital transformation."

/** Static metadata; paginated URLs keep the canonical /insights and get "noindex, follow" from next.config.ts. */
export const metadata: Metadata = pageMetadata({ title: "Insights", description: DESCRIPTION, path: "/insights" })

export default async function InsightsPage({ searchParams }: PageProps<"/insights">) {
  // No live articles: the section is not published (404, dropped from navigation and the sitemap).
  const [{ pagination, topics }, featured] = await Promise.all([getArticles(1, 1), getFeaturedArticles(3)])
  if (pagination.total === 0) notFound()
  const activeTopics = topics.filter((t) => t.article_count > 0)

  return (
    <>
      <section aria-labelledby="page-title" className="border-b border-border">
        <Container className="flex max-w-4xl flex-col gap-6 py-12 md:py-16 lg:py-20">
          <Breadcrumbs items={[{ label: "Insights" }]} />
          <div className="flex flex-col gap-4">
            <Eyebrow>Insights</Eyebrow>
            <h1 id="page-title" className="type-h1">Engineering insight, written to be useful.</h1>
          </div>
          <AccentRule />
          <p className="type-lead text-muted-foreground">{DESCRIPTION}</p>
        </Container>
      </section>

      {featured.length > 0 ? (
        <Section aria-labelledby="featured-title">
          <Container className="flex flex-col gap-8">
            <div className="flex flex-col gap-4">
              <Eyebrow>Featured</Eyebrow>
              <h2 id="featured-title" className="type-h2">Selected articles</h2>
            </div>
            <ArticleGrid articles={featured} />
          </Container>
        </Section>
      ) : null}

      <Section surface="warm" aria-labelledby="latest-title">
        <Container className="grid gap-10 lg:grid-cols-12">
          <div className="flex flex-col gap-8 lg:col-span-9">
            <h2 id="latest-title" className="type-h2">Latest articles</h2>
            <Suspense fallback={<LoadingSkeleton lines={6} label="Loading articles" />}>
              <Latest searchParams={searchParams} />
            </Suspense>
          </div>
          {activeTopics.length > 0 ? (
            <nav aria-labelledby="topics-title" className="flex flex-col gap-4 lg:col-span-3">
              <h2 id="topics-title" className="type-h5">Browse by topic</h2>
              <ul className="flex flex-col gap-2 type-small">
                {activeTopics.map((t) => (
                  <li key={t.slug}>
                    <Link href={`/insights/topics/${t.slug}`} className="underline underline-offset-4">{t.title}</Link>
                    <span className="text-muted-foreground"> ({t.article_count})</span>
                  </li>
                ))}
              </ul>
              <p className="type-small"><Link href="/newsletter" className="font-semibold underline underline-offset-4">Get new articles by email</Link></p>
            </nav>
          ) : null}
        </Container>
      </Section>

      <ConversionBand
        id="insights-cta-title"
        title="Have a technical challenge to discuss?"
        body="Tell us what you're planning. We'll respond to discuss it and suggest a sensible first step."
        primary={{ label: "Start an enquiry", href: "/contact" }}
        secondary={{ label: "Explore our services", href: "/services" }}
      />
    </>
  )
}

async function Latest({ searchParams }: { searchParams: PageProps<"/insights">["searchParams"] }) {
  const sp = await searchParams
  const raw = Array.isArray(sp.page) ? sp.page[0] : sp.page
  const page = Math.max(1, Math.min(500, Number(raw) || 1))
  const { items, pagination } = await getArticles(page, 12)
  if (items.length === 0) return <p className="type-body">There are no articles on this page. <Link href="/insights" className="underline underline-offset-4">Back to the first page</Link>.</p>

  return (
    <>
      <ArticleGrid articles={items} />
      <Pager page={pagination.page} last={pagination.last_page} base="/insights" />
    </>
  )
}
