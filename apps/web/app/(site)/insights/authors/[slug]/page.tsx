import type { Metadata } from "next"
import { notFound } from "next/navigation"

import { AccentRule, Eyebrow } from "@/components/editorial"
import { ApiPicture, ArticleGrid } from "@/components/insights"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { env } from "@/lib/env"
import { getAuthor } from "@/lib/insights-data"
import { jsonLdScript, pageMetadata } from "@/lib/seo"

export const instant = false

export function generateStaticParams() {
  return [{ slug: "none" }]
}

/**
 * Author profiles (spec §11). Only verified authors with live articles exist; the biography and
 * expertise are what the author approved, with no invented qualifications.
 */
export async function generateMetadata({ params }: PageProps<"/insights/authors/[slug]">): Promise<Metadata> {
  const { slug } = await params
  const au = await getAuthor(slug)
  if (!au) return { title: "Author not found", robots: { index: false } }
  return pageMetadata({ title: au.name, description: au.biography?.slice(0, 160) ?? `Articles by ${au.name}.`, path: `/insights/authors/${au.slug}`, noindex: !au.indexable, follow: true })
}

export default async function AuthorPage({ params }: PageProps<"/insights/authors/[slug]">) {
  const { slug } = await params
  const au = await getAuthor(slug)
  if (!au || au.articles.length === 0) notFound()

  const ld = {
    "@context": "https://schema.org",
    "@type": au.is_organisation ? "Organization" : "Person",
    name: au.name,
    url: `${env.siteUrl}/insights/authors/${au.slug}`,
    ...(au.title && !au.is_organisation ? { jobTitle: au.title } : {}),
    ...(au.links.length ? { sameAs: au.links.map((l) => l.url) } : {}),
  }

  return (
    <>
      <section aria-labelledby="page-title" className="border-b border-border">
        <Container className="grid gap-8 py-12 md:py-16 lg:grid-cols-12 lg:items-center">
          <div className="flex flex-col gap-6 lg:col-span-8">
            <Breadcrumbs items={[{ label: "Insights", href: "/insights" }, { label: au.name }]} />
            <div className="flex flex-col gap-4"><Eyebrow>Author</Eyebrow><h1 id="page-title" className="type-h1">{au.name}</h1></div>
            {au.title ? <p className="type-lead">{au.title}</p> : null}
            <AccentRule />
            {au.biography ? <p className="type-body max-w-2xl text-muted-foreground">{au.biography}</p> : null}
            {au.expertise.length > 0 ? <p className="type-small"><span className="font-semibold">Writes about:</span> {au.expertise.join(", ")}</p> : null}
            {au.links.length > 0 ? (
              <ul className="flex flex-wrap gap-4 type-small">
                {au.links.map((l) => <li key={l.url}><a href={l.url} rel="noopener noreferrer me" className="underline underline-offset-4">{l.label}</a></li>)}
              </ul>
            ) : null}
          </div>
          {au.photo ? <div className="max-w-56 lg:col-span-3 lg:col-start-10"><ApiPicture image={au.photo} sizes="224px" /></div> : null}
        </Container>
      </section>
      <Section aria-labelledby="author-articles-title">
        <Container className="flex flex-col gap-8">
          <h2 id="author-articles-title" className="type-h2">Articles</h2>
          <ArticleGrid articles={au.articles} />
        </Container>
      </Section>
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLdScript(ld) }} />
    </>
  )
}
