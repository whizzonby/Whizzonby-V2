import type { Metadata } from "next"
import { notFound } from "next/navigation"
import { connection } from "next/server"
import { Suspense } from "react"

import { AccentRule, Eyebrow } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { PreviewBanner, ProjectFeature, ProjectRow } from "@/components/portfolio"
import { CaseStudyView, ProductView, ProjectView } from "@/components/portfolio/views"
import { ArticleBody, ArticleMeta, References, TableOfContents } from "@/components/insights"
import { LoadingSkeleton } from "@/components/system"
import { getPreview } from "@/lib/portfolio-data"

/**
 * Secure draft preview (spec §33). The token comes from an authenticated administrator's
 * "Preview" action in the admin panel and expires after 30 minutes.
 *
 * - Never prerendered or cached: rendered per request (connection()), no "use cache".
 * - noindex/nofollow here, plus X-Robots-Tag and Cache-Control: no-store headers (next.config)
 *   and a robots.txt Disallow.
 * - No social metadata: titles are generic, so nothing about a draft leaks into link previews.
 * - The API redeems tokens only for this server (internal token), never for browsers.
 */
export const metadata: Metadata = {
  title: "Draft preview",
  robots: { index: false, follow: false, nocache: true },
  openGraph: null,
  twitter: null,
}

/**
 * Cache Components need one known param to prerender the route shell (header, footer). The
 * placeholder renders only a loading state at build time: the preview itself is behind
 * connection() and is always rendered per request. "placeholder" is not a valid token.
 */
export async function generateStaticParams() {
  return [{ token: "placeholder" }]
}

export default function PreviewPage({ params }: PageProps<"/preview/[token]">) {
  return (
    <Suspense fallback={<Container className="py-16"><LoadingSkeleton lines={8} label="Loading preview" /></Container>}>
      <Preview params={params} />
    </Suspense>
  )
}

async function Preview({ params }: { params: PageProps<"/preview/[token]">["params"] }) {
  await connection()
  const { token } = await params
  const result = await getPreview(token)
  if (!result) notFound()
  const { payload, expiresAt } = result

  switch (payload.type) {
    case "project":
      return (
        <>
          <PreviewBanner status={payload.data.preview?.publication_status ?? "Draft"} approvalCurrent={payload.data.preview?.approval_current} expiresAt={expiresAt} />
          <ProjectView project={payload.data} preview />
        </>
      )
    case "case_study":
      return (
        <>
          <PreviewBanner status={payload.data.preview?.publication_status ?? "Draft"} approvalCurrent={payload.data.preview?.approval_current} expiresAt={expiresAt} />
          <CaseStudyView caseStudy={payload.data} preview />
        </>
      )
    case "product":
      return (
        <>
          <PreviewBanner status={payload.data.preview?.publication_status ?? "Draft"} approvalCurrent={payload.data.preview?.approval_current} expiresAt={expiresAt} />
          <ProductView product={payload.data} preview />
        </>
      )
    case "article": {
      const a = { ...payload.data, is_featured: false }
      return (
        <>
          <PreviewBanner status={a.publication_status} expiresAt={expiresAt} />
          <article aria-labelledby="page-title">
            <header className="border-b border-border">
              <Container className="flex max-w-4xl flex-col gap-6 py-12 md:py-16">
                <ArticleMeta article={a} />
                <h1 id="page-title" className="type-h1 max-w-[24ch]">{a.title}</h1>
                {a.subtitle ? <p className="type-lead text-muted-foreground">{a.subtitle}</p> : null}
                <AccentRule />
                {a.author ? <p className="type-small text-muted-foreground">By {a.author.name}</p> : null}
              </Container>
            </header>
            <Container className="grid gap-12 py-12 lg:grid-cols-12 lg:py-16">
              <aside className="lg:order-2 lg:col-span-3"><TableOfContents toc={a.toc} /></aside>
              <div className="flex flex-col gap-12 lg:order-1 lg:col-span-9">
                <ArticleBody blocks={a.body} />
                <References references={a.references} />
              </div>
            </Container>
          </article>
        </>
      )
    }
    case "portfolio": {
      // Links are inert in the layout preview: draft records have no public page yet.
      const projects = payload.data.projects.map((p) => ({ ...p, href: "#" }))
      const featured = projects.filter((p) => p.is_featured).slice(0, 3)
      const lead = featured.length > 0 ? featured : projects.slice(0, 3)
      return (
        <>
          <PreviewBanner status="Layout preview of all non-archived projects (drafts included)" expiresAt={expiresAt} />
          <section aria-labelledby="page-title" className="border-b border-border">
            <Container className="flex max-w-4xl flex-col gap-6 py-12 md:py-16">
              <div className="flex flex-col gap-4">
                <Eyebrow>Our work</Eyebrow>
                <h1 id="page-title" className="type-h1">Engineering technology in practice.</h1>
              </div>
              <AccentRule />
            </Container>
          </section>
          <Section aria-labelledby="featured-title">
            <Container className="flex flex-col gap-10">
              <h2 id="featured-title" className="type-h2">Selected work</h2>
              <div>{lead.map((p, i) => <ProjectFeature key={p.slug} project={p} index={i} preview />)}</div>
            </Container>
          </Section>
          <Section surface="warm" aria-labelledby="directory-title">
            <Container className="flex flex-col gap-6">
              <h2 id="directory-title" className="type-h2">All projects ({projects.length})</h2>
              <ul className="border-t border-foreground/15">
                {projects.map((p) => <ProjectRow key={p.slug} project={p} note={`Publication status: ${p.publication_status}`} />)}
              </ul>
            </Container>
          </Section>
        </>
      )
    }
  }
}
