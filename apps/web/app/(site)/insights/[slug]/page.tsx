import type { Metadata } from "next"
import Link from "next/link"
import { notFound } from "next/navigation"

import { TrackView } from "@/components/analytics/track-view"
import { AccentRule, ConversionBand, Eyebrow } from "@/components/editorial"
import { ApiPicture, ArticleBody, ArticleGrid, ArticleMeta, References, TableOfContents } from "@/components/insights"
import { Container, Section } from "@/components/layout"
import { NewsletterSignup } from "@/components/marketing/newsletter-signup"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { env } from "@/lib/env"
import { getArticle, getArticles, getNewsletterTopics, ukDate } from "@/lib/insights-data"
import { jsonLdScript, pageMetadata } from "@/lib/seo"

/** Blocks on params so a revalidated route never serves a fallback shell (Sprint 5 §3.2). */
export const instant = false

export async function generateStaticParams() {
  const { items } = await getArticles(1, 48).catch(() => ({ items: [] }))
  return items.length > 0 ? items.map((a) => ({ slug: a.slug })) : [{ slug: "none" }]
}

export async function generateMetadata({ params }: PageProps<"/insights/[slug]">): Promise<Metadata> {
  const { slug } = await params
  const a = await getArticle(slug)
  if (!a) return { title: "Article not found", robots: { index: false } }
  const og = a.seo.og_image ?? a.image
  return {
    ...pageMetadata({
      title: a.seo.title ?? a.title,
      description: a.seo.description ?? a.summary ?? undefined,
      path: a.href,
      noindex: a.seo.robots?.includes("noindex"),
      ogImage: og && !og.url.endsWith(".svg") ? og.url : `/api/og/article/${a.slug}`,
    }),
    openGraph: {
      type: "article",
      locale: "en_GB",
      url: new URL(a.href, env.siteUrl).toString(),
      title: a.seo.og_title ?? a.seo.title ?? a.title,
      description: a.seo.og_description ?? a.seo.description ?? a.summary ?? undefined,
      publishedTime: a.published_at ?? undefined,
      modifiedTime: a.updated_at ?? undefined,
      images: [{ url: og && !og.url.endsWith(".svg") ? og.url : `/api/og/article/${a.slug}`, width: 1200, height: 630 }],
    },
  }
}

export default async function ArticlePage({ params }: PageProps<"/insights/[slug]">) {
  const { slug } = await params
  const [a, newsletterTopics] = await Promise.all([getArticle(slug), getNewsletterTopics()])
  if (!a) notFound()

  const url = `${env.siteUrl}${a.href}`
  const author = a.author && !a.author.is_organisation
    ? { "@type": "Person", name: a.author.name, url: `${env.siteUrl}/insights/authors/${a.author.slug}`, ...(a.author.title ? { jobTitle: a.author.title } : {}) }
    : { "@type": "Organization", name: a.author?.name ?? "Whizzonby", url: env.siteUrl }
  // Only fields that are true of the published version. No ratings, view counts or invented dates.
  const ld = {
    "@context": "https://schema.org",
    "@type": a.type.schema,
    headline: a.title,
    description: a.summary ?? undefined,
    url,
    mainEntityOfPage: url,
    datePublished: a.published_at ?? undefined,
    dateModified: a.updated_at ?? a.published_at ?? undefined,
    author,
    publisher: { "@type": "Organization", name: "Whizzonby", url: env.siteUrl, logo: { "@type": "ImageObject", url: `${env.siteUrl}/brand/whizzonby-logo-dark-text.png` } },
    ...(a.image ? { image: a.image.url.startsWith("http") ? a.image.url : `${env.siteUrl}${a.image.url}` } : {}),
    ...(a.topics.length ? { about: a.topics.map((t) => ({ "@type": "Thing", name: t.title })) } : {}),
    ...(a.tags.length ? { keywords: a.tags.join(", ") } : {}),
    inLanguage: "en-GB",
  }
  const updated = ukDate(a.updated_at)
  const hasRelatedWork = a.related_services.length + a.related_industries.length + a.related_case_studies.length > 0

  return (
    <>
      <TrackView event="article_view" subject={a.slug} />
      <article aria-labelledby="page-title">
        <header className="border-b border-border">
          <Container className="flex max-w-4xl flex-col gap-6 py-12 md:py-16">
            <Breadcrumbs items={[{ label: "Insights", href: "/insights" }, ...(a.primary_topic ? [{ label: a.primary_topic.title, href: `/insights/topics/${a.primary_topic.slug}` }] : []), { label: a.title }]} />
            <ArticleMeta article={a} />
            <h1 id="page-title" className="type-h1 max-w-[24ch]">{a.title}</h1>
            {a.subtitle ? <p className="type-lead text-muted-foreground">{a.subtitle}</p> : null}
            <AccentRule />
            <p className="type-small text-muted-foreground">
              {a.author ? (
                a.author.is_organisation ? <>By {a.author.name}</> : <>By <Link href={`/insights/authors/${a.author.slug}`} className="font-semibold text-foreground underline underline-offset-4">{a.author.name}</Link>{a.author.title ? `, ${a.author.title}` : ""}</>
              ) : null}
              {updated && a.updated_at ? <> · Updated <time dateTime={a.updated_at}>{updated}</time></> : null}
            </p>
          </Container>
        </header>

        {a.image ? (
          <Container className="max-w-5xl pt-10">
            <figure className="flex flex-col gap-2">
              <ApiPicture image={a.image} sizes="(min-width: 1024px) 960px, 100vw" priority />
              {a.image_caption ? <figcaption className="type-caption">{a.image_caption}</figcaption> : null}
            </figure>
          </Container>
        ) : null}

        <Container className="grid gap-12 py-12 lg:grid-cols-12 lg:py-16">
          <aside className="lg:order-2 lg:col-span-3">
            <div className="lg:sticky lg:top-24"><TableOfContents toc={a.toc} /></div>
          </aside>
          <div className="flex flex-col gap-12 lg:order-1 lg:col-span-9">
            <ArticleBody blocks={a.body} />
            <References references={a.references} />
            {a.topics.length > 0 ? (
              <p className="prose-measure flex flex-wrap gap-2 type-small">
                <span className="font-semibold">Topics:</span>
                {a.topics.map((t, i) => <span key={t.slug}><Link href={`/insights/topics/${t.slug}`} className="underline underline-offset-4">{t.title}</Link>{i < a.topics.length - 1 ? "," : ""}</span>)}
              </p>
            ) : null}
          </div>
        </Container>
      </article>

      {hasRelatedWork ? (
        <Section surface="warm" aria-labelledby="related-work-title">
          <Container className="flex flex-col gap-6">
            <h2 id="related-work-title" className="type-h3">Related services and work</h2>
            <ul className="grid gap-3 type-body md:grid-cols-2">
              {[...a.related_services.map((s) => ({ ...s, kind: "Service" })), ...a.related_industries.map((s) => ({ ...s, kind: "Industry" })), ...a.related_case_studies.map((s) => ({ ...s, kind: "Case study" }))].map((r) => (
                <li key={r.href}><span className="type-caption block">{r.kind}</span><Link href={r.href} className="font-semibold underline underline-offset-4">{r.title}</Link></li>
              ))}
            </ul>
          </Container>
        </Section>
      ) : null}

      {a.related_articles.length > 0 ? (
        <Section aria-labelledby="related-articles-title">
          <Container className="flex flex-col gap-8">
            <div className="flex flex-col gap-4"><Eyebrow>Keep reading</Eyebrow><h2 id="related-articles-title" className="type-h2">Related articles</h2></div>
            <ArticleGrid articles={a.related_articles} />
          </Container>
        </Section>
      ) : null}

      <Section surface="warm" aria-labelledby="newsletter-title">
        <Container size="prose">
          <NewsletterSignup source="article" topics={newsletterTopics} headingId="newsletter-title" compact />
        </Container>
      </Section>

      <ConversionBand
        id="article-cta-title"
        title="Discuss a similar technical challenge"
        body="If this article touches on something you're planning, tell us about it. We'll respond to discuss it and suggest a sensible first step."
        primary={{ label: "Start an enquiry", href: a.related_services[0] ? `/contact?service=${a.related_services[0].slug}` : "/contact" }}
        secondary={{ label: "More insights", href: "/insights" }}
      />
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLdScript(ld) }} />
    </>
  )
}
