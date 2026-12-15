import type { Metadata } from "next"
import Link from "next/link"
import { notFound } from "next/navigation"
import { Suspense } from "react"

import { AccentRule, ConversionBand, Eyebrow } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { ProjectFeature, ProjectRow } from "@/components/portfolio"
import { PortfolioFilters } from "@/components/portfolio/filters"
import { LoadingSkeleton } from "@/components/system"
import { cleanFilters, getFeaturedProjects, getProjects } from "@/lib/portfolio-data"
import { pageMetadata } from "@/lib/seo"

const DESCRIPTION = "Explore the products, engineering initiatives and technical solutions that demonstrate our approach to software development, cloud infrastructure and digital innovation."

/**
 * Static metadata, so it is always in <head>. (Metadata that reads searchParams is streamed into
 * the body by Next.js, where crawlers may ignore it; found in Sprint 3 Lighthouse testing.)
 * Every filtered or paginated URL keeps the canonical /our-work, and next.config.ts adds an
 * "X-Robots-Tag: noindex, follow" header to them, so only one version is indexable (spec §40).
 */
export const metadata: Metadata = pageMetadata({ title: "Our work", description: DESCRIPTION, path: "/our-work" })

export default async function OurWorkPage({ searchParams }: PageProps<"/our-work">) {
  // An empty portfolio is not published: the route 404s and is dropped from navigation and the sitemap.
  const [{ pagination }, featured] = await Promise.all([getProjects({}, 1), getFeaturedProjects(3)])
  if (pagination.total === 0) notFound()

  return (
    <>
      <section aria-labelledby="page-title" className="border-b border-border">
        <Container className="flex max-w-4xl flex-col gap-6 py-12 md:py-16 lg:py-20">
          <Breadcrumbs items={[{ label: "Our work" }]} />
          <div className="flex flex-col gap-4">
            <Eyebrow>Our work</Eyebrow>
            <h1 id="page-title" className="type-h1">Engineering technology in practice.</h1>
          </div>
          <AccentRule />
          <p className="type-lead text-muted-foreground">{DESCRIPTION}</p>
          <p className="type-small text-muted-foreground">
            Each project is labelled with its type (for example internal product, research or client engagement) and its current status, so you can see exactly what has been built.
          </p>
        </Container>
      </section>

      {featured.length > 0 ? (
        <Section aria-labelledby="featured-title">
          <Container className="flex flex-col gap-10">
            <div className="flex flex-col gap-4">
              <Eyebrow>Featured</Eyebrow>
              <h2 id="featured-title" className="type-h2">Selected work</h2>
            </div>
            <div>{featured.map((p, i) => <ProjectFeature key={p.slug} project={p} index={i} />)}</div>
          </Container>
        </Section>
      ) : null}

      <Section surface="warm" aria-labelledby="directory-title">
        <Container className="flex flex-col gap-8">
          <div className="flex flex-col gap-4">
            <Eyebrow>Portfolio</Eyebrow>
            <h2 id="directory-title" className="type-h2">All projects</h2>
          </div>
          <Suspense fallback={<LoadingSkeleton lines={6} label="Loading projects" />}>
            <Directory searchParams={searchParams} />
          </Suspense>
        </Container>
      </Section>

      <ConversionBand
        id="work-cta-title"
        title="Discuss a similar engineering requirement"
        body="Tell us what you're planning. We'll respond to discuss it and suggest a sensible first step."
        primary={{ label: "Start an enquiry", href: "/contact" }}
        secondary={{ label: "Read our case studies", href: "/case-studies" }}
      />
    </>
  )
}

async function Directory({ searchParams }: { searchParams: PageProps<"/our-work">["searchParams"] }) {
  const filters = cleanFilters(await searchParams)
  const { projects, pagination, facets } = await getProjects(filters, 12)
  const pageHref = (page: number) => {
    const p = new URLSearchParams(Object.entries({ ...filters, page }).filter(([, v]) => v !== undefined && v !== "").map(([k, v]) => [k, String(v)]))
    if (page === 1) p.delete("page")
    const q = p.toString()
    return q ? `/our-work?${q}` : "/our-work"
  }

  return (
    <div className="flex flex-col gap-8">
      <PortfolioFilters action="/our-work" facets={facets} active={filters} total={pagination.total} />
      {projects.length > 0 ? (
        <ul className="border-t border-foreground/15">{projects.map((p) => <ProjectRow key={p.slug} project={p} />)}</ul>
      ) : (
        <div className="flex flex-col gap-3 border-l-4 border-navy bg-background p-6">
          <p className="type-h5">No projects match these filters.</p>
          <p className="type-body"><Link href="/our-work" className="underline underline-offset-4">Clear the filters</Link> to see all projects.</p>
        </div>
      )}
      {pagination.last_page > 1 ? (
        <nav aria-label="Project pages" className="flex items-center justify-between gap-4">
          {pagination.page > 1 ? <Link href={pageHref(pagination.page - 1)} className="type-body font-semibold underline underline-offset-4">Previous page</Link> : <span />}
          <span className="type-small text-muted-foreground">Page {pagination.page} of {pagination.last_page}</span>
          {pagination.page < pagination.last_page ? <Link href={pageHref(pagination.page + 1)} className="type-body font-semibold underline underline-offset-4">Next page</Link> : <span />}
        </nav>
      ) : null}
    </div>
  )
}
