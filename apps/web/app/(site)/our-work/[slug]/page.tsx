import type { Metadata } from "next"
import { notFound, permanentRedirect } from "next/navigation"

import { ProjectView } from "@/components/portfolio/views"
import { env } from "@/lib/env"
import { getProject, getProjects } from "@/lib/portfolio-data"
import { jsonLdScript, pageMetadata } from "@/lib/seo"

/**
 * Project overview. A project with a published case study has no page of its own: it redirects
 * (308) to the case study, the single canonical page for that work (spec §9).
 *
 * Cache Components require at least one prerendered param, so a placeholder slug is used when
 * nothing is published yet; it resolves to a 404 like any unknown slug.
 */
/**
 * Lets this route block on params. Without it, after a revalidation Next.js regenerated a
 * fallback shell with unknown params and every request to the route returned 500 (Sprint 5
 * §3.2). Concrete paths still prerender, so redirects and 404s keep their status codes.
 */
export const instant = false

export async function generateStaticParams() {
  // An unreachable API at build time must not fail the build; pages then render on request.
  const { projects } = await getProjects({}, 48).catch(() => ({ projects: [] as Awaited<ReturnType<typeof getProjects>>["projects"] }))
  const own = projects.filter((p) => !p.case_study).map((p) => ({ slug: p.slug }))
  return own.length > 0 ? own : [{ slug: "none" }]
}

export async function generateMetadata({ params }: PageProps<"/our-work/[slug]">): Promise<Metadata> {
  const { slug } = await params
  const p = await getProject(slug)
  if (!p) return { title: "Project not found", robots: { index: false } }
  return pageMetadata({
    title: p.seo?.title ?? p.title,
    description: p.seo?.description ?? p.summary ?? undefined,
    path: p.href,
    ogImage: p.cover && !p.cover.url.endsWith(".svg") ? p.cover.url : undefined,
  })
}

export default async function ProjectPage({ params }: PageProps<"/our-work/[slug]">) {
  const { slug } = await params
  const project = await getProject(slug)
  if (!project) notFound()
  if (project.case_study) permanentRedirect(project.case_study.href)

  const ld = {
    "@context": "https://schema.org",
    "@type": "CreativeWork",
    name: project.title,
    description: project.summary ?? undefined,
    url: `${env.siteUrl}${project.href}`,
    creator: { "@type": "Organization", name: "Whizzonby", url: env.siteUrl },
    keywords: project.technologies.map((t) => t.name).join(", ") || undefined,
  }

  return (
    <>
      <ProjectView project={project} />
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLdScript(ld) }} />
    </>
  )
}
