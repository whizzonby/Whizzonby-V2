import type { Metadata } from "next"

import { ServiceCard } from "@/components/content"
import { Container, Grid, Section, SectionHeading, Stack } from "@/components/layout"
import { Message } from "@/components/system"
import { Button } from "@/components/ui/button"
import { pageMetadata } from "@/lib/seo"

/*
 * DEVELOPMENT HOMEPAGE PREVIEW (Sprint 1).
 *
 * This exercises the design system with the hero copy proposed in the specification. The full
 * homepage (12 sections, photography, verified content) is Sprint 2. It deliberately contains:
 *   - no client names, logos, statistics, testimonials, certifications or awards
 *   - no links to routes that don't exist yet (CTAs point to anchors on this page)
 * It is always noindex until Sprint 2 marks the route "live".
 */
export const metadata: Metadata = pageMetadata({
  title: "Technology Consulting & Engineering",
  description: "We design, build, secure and operate digital solutions that help organisations modernise their operations, improve service delivery and achieve sustainable growth.",
  path: "/",
  noindex: true,
})

const capabilities = [
  { title: "Software Engineering", summary: "Custom applications, platforms and APIs designed for maintainability and long-term ownership." },
  { title: "Web & Mobile Applications", summary: "Accessible, performant web and mobile products built around the needs of their users." },
  { title: "Cloud & DevOps", summary: "Cloud infrastructure, automation and delivery pipelines that make releases routine." },
  { title: "Cybersecurity", summary: "Secure-by-design engineering, security reviews and practical hardening of existing systems." },
  { title: "AI & Data", summary: "Data engineering and applied AI, grounded in clear use cases and responsible practice." },
  { title: "Digital Transformation", summary: "Modernising services and operations, from discovery through to delivery and support." },
]

export default function HomePreviewPage() {
  return (
    <>
      <div className="border-b border-warning bg-warning-surface">
        <Container className="py-3">
          <p className="type-small text-warning">
            <strong>Development preview.</strong> This page shows the Sprint 1 design system. The homepage content is still to be written and reviewed (Sprint 2), and this page isn&apos;t indexed by search engines.
          </p>
        </Container>
      </div>

      {/* Editorial hero: a measured headline, not a viewport-filling one. */}
      <Section spacing="spacious" aria-labelledby="hero-title">
        <Container className="grid gap-12 lg:grid-cols-12">
          <Stack gap="lg" className="lg:col-span-8">
            <p className="type-eyebrow text-teal">Technology Consulting &amp; Engineering</p>
            <h1 id="hero-title" className="type-display max-w-[18ch]">Technology that solves complex challenges.</h1>
            <p className="type-lead max-w-2xl text-muted-foreground">
              We design, build, secure and operate digital solutions that help organisations modernise their operations, improve service delivery and achieve sustainable growth.
            </p>
            <div className="flex flex-wrap gap-3">
              <Button asChild size="lg"><a href="#enquiry">Discuss Your Project</a></Button>
              <Button asChild size="lg" variant="outline"><a href="#capabilities">Explore Our Capabilities</a></Button>
            </div>
          </Stack>
        </Container>
      </Section>

      <Section surface="warm" id="capabilities" aria-labelledby="capabilities-title">
        <Container>
          <Stack gap="xl">
            <SectionHeading
              id="capabilities-title"
              eyebrow="Capabilities"
              title="Engineering across the full delivery lifecycle"
              intro="An overview of our service areas. Each will have its own detailed page in Sprint 2."
            />
            <Grid cols={3}>
              {capabilities.map((c, i) => <ServiceCard key={c.title} index={i + 1} title={c.title} summary={c.summary} />)}
            </Grid>
          </Stack>
        </Container>
      </Section>

      <Section surface="navy" id="enquiry" aria-labelledby="enquiry-title">
        <Container className="grid gap-8 md:grid-cols-12 md:items-end">
          <Stack gap="sm" className="md:col-span-8">
            <h2 id="enquiry-title" className="type-h2">Discuss your project</h2>
            <p className="type-lead text-muted-foreground">
              The project enquiry form and verified contact details will be added when the contact journey is built. Until then, this band shows the closing call-to-action pattern.
            </p>
          </Stack>
        </Container>
      </Section>

      <Section spacing="compact">
        <Container>
          <Message tone="info" title="Design system reference">
            In development, the component library is at <code>/dev/components</code>. It is not available in production builds.
          </Message>
        </Container>
      </Section>
    </>
  )
}
