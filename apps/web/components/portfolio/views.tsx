import Link from "next/link"
import * as React from "react"

import { SectionRenderer } from "@/components/cms/section-renderer"
import { AccentRule, ConversionBand, DirectoryList, Eyebrow, Prose, RuleList } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { cn } from "@/lib/utils"
import type { CaseStudyDetail, PortfolioImage, ProductDetail, ProjectDetail, ProjectSummary } from "@/types/portfolio"

import { ClassificationEyebrow, FactsList, PortfolioPicture, ProjectRow, StatusLabel, TechnologyList } from "./index"
import { DiagramFigure } from "./diagram"
import { Gallery } from "./gallery"

/*
 * Page bodies for projects, case studies and products. The public routes and the secure draft
 * preview both render these, so a preview shows exactly what would be published.
 */

function split(media: PortfolioImage[]) {
  return {
    cover: media.find((m) => m.is_cover) ?? media.find((m) => m.kind !== "diagram" && m.kind !== "logo") ?? null,
    screenshots: media.filter((m) => m.kind === "desktop_screenshot" || m.kind === "mobile_screenshot" || m.kind === "photo"),
    diagrams: media.filter((m) => m.kind === "diagram"),
  }
}

/** Builds a validated contact link that carries the page context into the enquiry form. */
export function contextHref(context: { project?: string; case_study?: string; product?: string; industry?: string; service?: string }): string {
  const params = new URLSearchParams()
  for (const [k, v] of Object.entries(context)) if (v) params.set(k, v)
  const q = params.toString()
  return q ? `/contact?${q}` : "/contact"
}

function Hero({
  crumbs, eyebrow, title, summary, status, cover, preview, children,
}: {
  crumbs: Array<{ label: string; href?: string }>
  eyebrow: React.ReactNode
  title: string
  summary: string | null
  status?: React.ReactNode
  cover: PortfolioImage | null
  preview?: boolean
  children?: React.ReactNode
}) {
  return (
    <section aria-labelledby="page-title" className="border-b border-border">
      <Container className={cn("grid gap-10 py-12 md:py-16", cover && "lg:grid-cols-12 lg:items-center lg:gap-14 lg:py-20")}>
        <div className={cn("flex flex-col gap-6", cover ? "lg:col-span-5" : "max-w-3xl")}>
          <Breadcrumbs items={crumbs} />
          <div className="flex flex-col gap-4">
            {eyebrow}
            <h1 id="page-title" className="type-h1 max-w-[20ch]">{title}</h1>
          </div>
          <AccentRule />
          {summary ? <p className="type-lead text-muted-foreground">{summary}</p> : null}
          {status}
          {children}
        </div>
        {cover ? (
          <PortfolioPicture image={cover} preview={preview} priority sizes="(min-width: 1024px) 55vw, 100vw" className="lg:col-span-7" />
        ) : null}
      </Container>
    </section>
  )
}

function Screenshots({ images, id = "screenshots-title" }: { images: PortfolioImage[]; id?: string }) {
  if (images.length === 0) return null
  return (
    <Section surface="warm" aria-labelledby={id}>
      <Container className="flex flex-col gap-8">
        <div className="flex flex-col gap-4">
          <Eyebrow>Product visuals</Eyebrow>
          <h2 id={id} className="type-h2">Screenshots</h2>
        </div>
        <Gallery images={images} />
      </Container>
    </Section>
  )
}

function Diagrams({ diagrams }: { diagrams: PortfolioImage[] }) {
  if (diagrams.length === 0) return null
  return (
    <div className="flex flex-col gap-10">
      {diagrams.map((d, i) => <DiagramFigure key={d.url} diagram={d} index={i} />)}
    </div>
  )
}

function RelatedProjects({ projects, title = "Related work" }: { projects?: ProjectSummary[]; title?: string }) {
  if (!projects || projects.length === 0) return null
  return (
    <Section aria-labelledby="related-work-title">
      <Container className="flex flex-col gap-6">
        <h2 id="related-work-title" className="type-h3">{title}</h2>
        <ul className="border-t border-foreground/15">{projects.map((p) => <ProjectRow key={p.slug} project={p} />)}</ul>
      </Container>
    </Section>
  )
}

function RelatedServices({ services }: { services: Array<{ title: string; slug: string }> }) {
  if (services.length === 0) return null
  return (
    <Section aria-labelledby="related-services-title">
      <Container className="flex flex-col gap-6">
        <h2 id="related-services-title" className="type-h3">Related services</h2>
        <DirectoryList items={services.map((s) => ({ href: `/services/${s.slug}`, title: s.title, summary: `How we approach ${s.title.toLowerCase()}.` }))} />
      </Container>
    </Section>
  )
}

/* ------------------------------------------------------------------------------------------ */

export function ProjectView({ project, preview = false }: { project: ProjectDetail; preview?: boolean }) {
  const { cover, screenshots, diagrams } = split(project.media)
  const service = project.services[0]?.slug
  return (
    <>
      <Hero
        crumbs={[{ label: "Our work", href: "/our-work" }, { label: project.title }]}
        eyebrow={<ClassificationEyebrow classification={project.classification} />}
        title={project.title}
        summary={project.summary}
        status={<div><StatusLabel status={project.implementation_status} /></div>}
        cover={cover}
        preview={preview}
      />

      <Section aria-labelledby="overview-title">
        <Container className="grid gap-12 lg:grid-cols-12 lg:gap-16">
          <div className="flex flex-col gap-6 lg:col-span-8">
            <Eyebrow>Overview</Eyebrow>
            <h2 id="overview-title" className="type-h2">About the project</h2>
            {project.overview ? <Prose html={project.overview} className="type-lead" /> : null}
            {project.status_note ? (
              <div className="flex flex-col gap-2 border-l-4 border-navy pl-5">
                <h3 className="type-h6">Implementation status</h3>
                <p className="type-body">{project.status_note}</p>
              </div>
            ) : null}
            {project.capabilities.length > 0 ? (
              <div className="flex flex-col gap-4 pt-4">
                <h3 className="type-h4">Demonstrated capabilities</h3>
                <RuleList items={project.capabilities} />
              </div>
            ) : null}
          </div>
          <aside aria-label="Project facts" className="lg:col-span-4">
            <FactsList facts={[
              { label: "Project type", value: project.classification.label },
              { label: "Status", value: project.implementation_status.label },
              { label: "Whizzonby's role", value: project.role_summary },
              { label: "Client", value: project.client },
              { label: "Duration", value: project.duration },
              { label: "Industries", value: project.industries.map((i) => i.title).join(", ") },
              { label: "Technologies", value: project.technologies.length ? <TechnologyList technologies={project.technologies} /> : null },
              { label: "Third-party components", value: project.attribution_note },
            ]} />
          </aside>
        </Container>
      </Section>

      <Screenshots images={screenshots} />

      {diagrams.length > 0 ? (
        <Section aria-labelledby="architecture-title">
          <Container className="flex flex-col gap-8">
            <h2 id="architecture-title" className="type-h2">Architecture</h2>
            <Diagrams diagrams={diagrams} />
          </Container>
        </Section>
      ) : null}

      {project.products && project.products.length > 0 ? (
        <Section aria-labelledby="products-title">
          <Container className="flex flex-col gap-4">
            <h2 id="products-title" className="type-h3">Related product</h2>
            <ul className="flex flex-col gap-2">{project.products.map((p) => <li key={p.slug}><Link href={p.href} className="type-body font-semibold underline underline-offset-4">{p.name}</Link></li>)}</ul>
          </Container>
        </Section>
      ) : null}

      <RelatedServices services={project.services} />
      <RelatedProjects projects={project.related} />

      <ConversionBand
        id="project-cta-title"
        title="Have a similar technology challenge?"
        body="Tell us what you're working on. We'll respond to discuss it and suggest a sensible first step."
        primary={{ label: "Discuss a similar project", href: contextHref({ project: project.slug, service }) }}
        secondary={{ label: "More of our work", href: "/our-work" }}
      />
    </>
  )
}

/* ------------------------------------------------------------------------------------------ */

export function CaseStudyView({ caseStudy: cs, preview = false }: { caseStudy: CaseStudyDetail; preview?: boolean }) {
  const { cover, screenshots, diagrams } = split(cs.media)
  const service = cs.facts.services[0]?.slug
  const proposed = cs.considerations.filter((c) => c.status === "proposed")
  const implemented = cs.considerations.filter((c) => c.status !== "proposed")

  return (
    <>
      {/* 1. Hero */}
      <Hero
        crumbs={[{ label: "Case studies", href: "/case-studies" }, { label: cs.title }]}
        eyebrow={<ClassificationEyebrow classification={cs.facts.classification} />}
        title={cs.title}
        summary={cs.summary}
        status={(
          <div className="flex flex-wrap items-center gap-3">
            <StatusLabel status={cs.facts.implementation_status} />
            {cs.facts.services.slice(0, 2).map((s) => <Link key={s.slug} href={`/services/${s.slug}`} className="type-small underline underline-offset-4">{s.title}</Link>)}
          </div>
        )}
        cover={cover}
        preview={preview}
      />

      {/* 2–3. Facts + overview */}
      <Section aria-labelledby="overview-title">
        <Container className="grid gap-12 lg:grid-cols-12 lg:gap-16">
          <aside aria-label="Project facts" className="order-2 lg:order-1 lg:col-span-4">
            <FactsList facts={[
              { label: "Project", value: cs.project.title },
              { label: "Project type", value: cs.facts.classification.label },
              { label: "Industry", value: cs.facts.industries.map((i) => i.title).join(", ") },
              { label: "Whizzonby's role", value: cs.facts.role_summary },
              { label: "Client", value: cs.facts.client },
              { label: "Delivery status", value: cs.facts.implementation_status.label },
              { label: "Duration", value: cs.facts.duration },
              { label: "Technologies", value: cs.facts.technologies.length ? <TechnologyList technologies={cs.facts.technologies} /> : null },
              { label: "Third-party components", value: cs.facts.attribution_note },
            ]} />
          </aside>
          <div className="order-1 flex flex-col gap-6 lg:order-2 lg:col-span-8">
            <Eyebrow>Project overview</Eyebrow>
            <h2 id="overview-title" className="type-h2">Purpose and context</h2>
            {cs.overview ? <Prose html={cs.overview} className="type-lead" /> : null}
          </div>
        </Container>
      </Section>

      {/* 4–5. Challenge and objectives */}
      {cs.challenge || cs.objectives.length > 0 ? (
        <Section surface="warm" aria-labelledby="challenge-title">
          <Container className="grid gap-12 lg:grid-cols-12 lg:gap-16">
            <div className="flex flex-col gap-5 lg:col-span-7">
              <Eyebrow>The challenge</Eyebrow>
              <h2 id="challenge-title" className="type-h2">The problem to solve</h2>
              {cs.challenge ? <Prose html={cs.challenge} /> : null}
            </div>
            {cs.objectives.length > 0 ? (
              <div className="flex flex-col gap-5 lg:col-span-5">
                <h2 className="type-h4">Engineering objectives</h2>
                <p className="type-small text-muted-foreground">What the work set out to achieve. Results are described under outcomes.</p>
                <RuleList items={cs.objectives} />
              </div>
            ) : null}
          </Container>
        </Section>
      ) : null}

      {/* 6. Technical solution */}
      {cs.solution ? (
        <Section aria-labelledby="solution-title">
          <Container>
            <div className="flex max-w-4xl flex-col gap-5">
              <Eyebrow>Technical solution</Eyebrow>
              <h2 id="solution-title" className="type-h2">What was built</h2>
              <Prose html={cs.solution} />
            </div>
          </Container>
        </Section>
      ) : null}

      {/* 7. Architecture and implementation */}
      {cs.architecture.length > 0 || diagrams.length > 0 ? (
        <Section surface="navy" aria-labelledby="architecture-title">
          <Container className="flex flex-col gap-10">
            <div className="flex flex-col gap-4">
              <Eyebrow>Architecture and implementation</Eyebrow>
              <h2 id="architecture-title" className="type-h2">How it fits together</h2>
            </div>
            {cs.architecture.length > 0 ? (
              <dl className="grid gap-x-10 md:grid-cols-2">
                {cs.architecture.map((a) => (
                  <div key={a.area} className="flex flex-col gap-2 border-t border-white/20 py-5">
                    <dt className="type-h5">{a.area}</dt>
                    <dd className="type-body text-muted-foreground">{a.text}</dd>
                  </div>
                ))}
              </dl>
            ) : null}
          </Container>
        </Section>
      ) : null}
      {diagrams.length > 0 ? (
        <Section aria-label="Architecture diagrams">
          <Container><Diagrams diagrams={diagrams} /></Container>
        </Section>
      ) : null}

      {/* 8. Technologies and why */}
      {cs.technology_rationale.length > 0 ? (
        <Section aria-labelledby="tech-title">
          <Container className="grid gap-12 lg:grid-cols-12">
            <div className="flex flex-col gap-4 lg:col-span-4">
              <Eyebrow>Technologies</Eyebrow>
              <h2 id="tech-title" className="type-h3">Why these technologies</h2>
              <AccentRule />
            </div>
            <dl className="flex flex-col lg:col-span-8">
              {cs.technology_rationale.map((t) => (
                <div key={t.technology} className="grid gap-2 border-t border-foreground/15 py-5 md:grid-cols-[12rem_1fr] md:gap-8">
                  <dt className="type-h6">{t.technology}</dt>
                  <dd className="type-body text-muted-foreground">{t.reason}</dd>
                </div>
              ))}
            </dl>
          </Container>
        </Section>
      ) : null}

      {/* 9. Engineering considerations: implemented and proposed are labelled separately */}
      {cs.considerations.length > 0 ? (
        <Section surface="warm" aria-labelledby="considerations-title">
          <Container className="flex flex-col gap-8">
            <div className="flex flex-col gap-4">
              <Eyebrow>Engineering considerations</Eyebrow>
              <h2 id="considerations-title" className="type-h2">Decisions and trade-offs</h2>
            </div>
            <dl className="grid gap-x-10 gap-y-2 md:grid-cols-2">
              {[...implemented, ...proposed].map((c) => (
                <div key={c.title} className="flex flex-col gap-2 border-t-2 border-navy py-5">
                  <dt className="flex flex-wrap items-center gap-3 type-h5">
                    {c.title}
                    {c.status === "proposed" ? <span className="border border-foreground/30 px-2 py-0.5 type-small font-medium">Proposed, not yet implemented</span> : null}
                  </dt>
                  <dd className="type-body text-muted-foreground">{c.text}</dd>
                </div>
              ))}
            </dl>
          </Container>
        </Section>
      ) : null}

      {/* 10. Screenshots */}
      <Screenshots images={screenshots} />

      {/* Optional extra sections (typed CMS sections) */}
      {cs.sections.length > 0 ? <SectionRenderer sections={cs.sections} /> : null}

      {/* 11–12. Status and outcomes */}
      {cs.implementation_status_detail || cs.outcomes.length > 0 ? (
        <Section aria-labelledby="status-title">
          <Container className="grid gap-12 lg:grid-cols-12 lg:gap-16">
            {cs.implementation_status_detail ? (
              <div className="flex flex-col gap-5 lg:col-span-6">
                <Eyebrow>Implementation status</Eyebrow>
                <h2 id="status-title" className="type-h3">Built, operational and in progress</h2>
                <Prose html={cs.implementation_status_detail} />
              </div>
            ) : null}
            {cs.outcomes.length > 0 ? (
              <div className="flex flex-col gap-5 lg:col-span-6">
                <Eyebrow>Outcomes</Eyebrow>
                <h2 className="type-h3">Demonstrated capabilities</h2>
                <RuleList items={cs.outcomes} />
              </div>
            ) : null}
          </Container>
        </Section>
      ) : null}

      {/* 13–14. Related services and projects */}
      <RelatedServices services={cs.facts.services} />
      <RelatedProjects projects={cs.related} />

      {/* 15. Conversion */}
      <ConversionBand
        id="case-study-cta-title"
        title="Have a similar technology challenge?"
        body="Tell us what you need to achieve. We'll respond to discuss it and suggest a sensible first step."
        primary={{ label: "Discuss your project", href: contextHref({ case_study: cs.slug, project: cs.project.slug, service }) }}
        secondary={{ label: "More case studies", href: "/case-studies" }}
      />
    </>
  )
}

/* ------------------------------------------------------------------------------------------ */

export function ProductView({ product, preview = false }: { product: ProductDetail; preview?: boolean }) {
  const { screenshots } = split(product.media)
  return (
    <>
      <section aria-labelledby="page-title" className="border-b border-border">
        <Container className="grid gap-10 py-12 md:py-16 lg:grid-cols-12 lg:items-center lg:gap-14 lg:py-20">
          <div className="flex flex-col gap-6 lg:col-span-7">
            <Breadcrumbs items={[{ label: "Products", href: "/products" }, { label: product.name }]} />
            <div className="flex items-center gap-4">
              {product.logo ? <PortfolioPicture image={product.logo} preview={preview} sizes="64px" aspect="size-16 shrink-0" /> : null}
              <div className="flex flex-col gap-2">
                {product.category ? <Eyebrow>{product.category}</Eyebrow> : null}
                <h1 id="page-title" className="type-h1">{product.name}</h1>
              </div>
            </div>
            <AccentRule />
            {product.summary ? <p className="type-lead text-muted-foreground">{product.summary}</p> : null}
            <p className="flex flex-wrap items-center gap-3 type-body">
              <span className="border border-foreground/25 px-2.5 py-1 type-small font-medium"><span className="sr-only">Availability: </span>{product.availability.label}</span>
              {product.availability_note ? <span className="type-small text-muted-foreground">{product.availability_note}</span> : null}
            </p>
            {product.links.length > 0 ? (
              <div className="flex flex-wrap gap-3">
                {product.links.map((l) => (
                  <a key={l.type} href={l.url} rel="noopener noreferrer" target="_blank" className="inline-flex h-11 items-center border border-foreground px-5 type-button hover:bg-foreground/5">
                    {l.label}<span className="sr-only"> (opens in a new tab)</span>
                  </a>
                ))}
              </div>
            ) : null}
          </div>
          <aside aria-label="Product facts" className="lg:col-span-5">
            <FactsList facts={[
              { label: "Intended audience", value: product.audience },
              { label: "Platforms", value: product.platforms.map((p) => p.label).join(", ") },
              { label: "Availability", value: product.availability.label },
              { label: "Technologies", value: product.technologies.length ? <TechnologyList technologies={product.technologies} /> : null },
            ]} />
          </aside>
        </Container>
      </section>

      <Section aria-labelledby="product-overview-title">
        <Container className="grid gap-12 lg:grid-cols-12 lg:gap-16">
          <div className="flex flex-col gap-5 lg:col-span-7">
            <Eyebrow>Overview</Eyebrow>
            <h2 id="product-overview-title" className="type-h2">What it does</h2>
            {product.description ? <Prose html={product.description} className="type-lead" /> : null}
          </div>
          {product.problem ? (
            <div className="flex flex-col gap-5 lg:col-span-5">
              <h2 className="type-h4">The problem it addresses</h2>
              <Prose html={product.problem} />
            </div>
          ) : null}
        </Container>
      </Section>

      {product.features.length > 0 ? (
        <Section surface="warm" aria-labelledby="features-title">
          <Container className="flex flex-col gap-8">
            <div className="flex flex-col gap-4"><Eyebrow>Features</Eyebrow><h2 id="features-title" className="type-h2">Verified features</h2></div>
            <dl className="grid gap-x-10 md:grid-cols-2">
              {product.features.map((f) => (
                <div key={f.title} className="flex flex-col gap-1.5 border-t border-foreground/15 py-5">
                  <dt className="type-h6">{f.title}</dt>
                  {f.text ? <dd className="type-small text-muted-foreground">{f.text}</dd> : null}
                </div>
              ))}
            </dl>
          </Container>
        </Section>
      ) : null}

      <Screenshots images={screenshots} />

      {product.highlights.length > 0 || product.case_study ? (
        <Section aria-labelledby="engineering-title">
          <Container className="grid gap-10 lg:grid-cols-12">
            <div className="flex flex-col gap-4 lg:col-span-5">
              <Eyebrow>Engineering</Eyebrow>
              <h2 id="engineering-title" className="type-h3">Engineering highlights</h2>
              {product.case_study ? (
                <Link href={product.case_study.href} className="type-body font-semibold underline underline-offset-4">Read how it was engineered: {product.case_study.title}</Link>
              ) : null}
            </div>
            {product.highlights.length > 0 ? <div className="lg:col-span-7"><RuleList items={product.highlights} /></div> : null}
          </Container>
        </Section>
      ) : null}

      <ConversionBand
        id="product-cta-title"
        title={`Interested in ${product.name}?`}
        body="Tell us about your organisation and what you need. We'll respond to discuss it."
        primary={{ label: "Enquire about this product", href: contextHref({ product: product.slug }) }}
        secondary={{ label: "All products", href: "/products" }}
      />
    </>
  )
}
