import type { Metadata } from "next"
import { notFound } from "next/navigation"

import { ArticleCard, CaseStudyCard, CtaSection, DocumentCard, EmptyState, IndustryCard, ServiceCard, TechnologyLabel } from "@/components/content"
import { CheckboxField, EmailField, FileField, RadioField, SelectField, TextAreaField, TextField } from "@/components/forms"
import { Container, Divider, Grid, Section, SectionHeading, Stack } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { LoadingSkeleton, Message, StatusIndicator } from "@/components/system"
import { Button } from "@/components/ui/button"
import { isShowcaseEnabled } from "@/lib/env"

import { InteractiveDemos } from "./interactive-demos"

/*
 * DEVELOPMENT-ONLY component showcase.
 * Returns 404 when SITE_ENV=production (evaluated at build time), is disallowed in
 * robots.txt, and carries noindex. All sample content is generic, labelled [Sample] where
 * it could be mistaken for real content, and never describes real clients or results.
 */
export const metadata: Metadata = { title: "Component showcase (development)", robots: { index: false, follow: false } }

const swatches = [
  { name: "Deep Navy", token: "navy", hex: "#10243A", cls: "bg-navy text-white" },
  { name: "Corporate Blue", token: "blue", hex: "#235B80", cls: "bg-blue text-white" },
  { name: "Deep Teal", token: "teal", hex: "#176B60", cls: "bg-teal text-white" },
  { name: "Warm White", token: "warm", hex: "#F5F5F0", cls: "bg-warm text-charcoal border border-border" },
  { name: "White", token: "white", hex: "#FFFFFF", cls: "bg-white text-charcoal border border-border" },
  { name: "Charcoal", token: "charcoal", hex: "#202830", cls: "bg-charcoal text-white" },
]

function ShowcaseBlock({ id, title, children }: { id: string; title: string; children: React.ReactNode }) {
  return (
    <section aria-labelledby={id} className="flex flex-col gap-6 py-10">
      <h2 id={id} className="type-h3">{title}</h2>
      {children}
    </section>
  )
}

export default function ComponentShowcase() {
  if (!isShowcaseEnabled()) notFound()

  return (
    <>
      <Section spacing="compact" className="border-b border-border">
        <Container>
          <Stack gap="md">
            <Breadcrumbs items={[{ label: "Development" }, { label: "Component showcase" }]} />
            <SectionHeading as="h1" eyebrow="Design system" title="Component showcase" intro="A development-only reference for checking visual and interaction consistency. Not available in production." />
          </Stack>
        </Container>
      </Section>

      <Container>
        <ShowcaseBlock id="colour" title="Colour">
          <ul className="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-6">
            {swatches.map((s) => (
              <li key={s.token} className="flex flex-col gap-2">
                <div className={`flex h-20 items-end p-3 type-caption ${s.cls}`}>{s.hex}</div>
                <p className="type-small font-semibold">{s.name}</p>
              </li>
            ))}
          </ul>
          <div className="flex flex-wrap gap-6">
            <StatusIndicator tone="success" label="Success" />
            <StatusIndicator tone="warning" label="Warning" />
            <StatusIndicator tone="error" label="Error" />
            <StatusIndicator tone="info" label="Information" />
            <StatusIndicator tone="neutral" label="Disabled / neutral" />
          </div>
        </ShowcaseBlock>
        <Divider />

        <ShowcaseBlock id="type" title="Typography">
          <Stack gap="sm">
            <p className="type-display">Display: Technology that solves complex challenges.</p>
            <p className="type-h1">Heading 1</p>
            <p className="type-h2">Heading 2</p>
            <p className="type-h3">Heading 3</p>
            <p className="type-h4">Heading 4</p>
            <p className="type-h5">Heading 5</p>
            <p className="type-h6">Heading 6</p>
            <p className="type-lead prose-measure">Large body. We design, build, secure and operate digital solutions for organisations.</p>
            <p className="type-body prose-measure">Standard body text is set at 16px with a 1.65 line height and a reading measure of about 70 characters, so long-form procurement and technical content stays comfortable to read.</p>
            <p className="type-small">Small body text for supporting information.</p>
            <p className="type-caption">Caption text for image credits and metadata.</p>
            <p className="type-label">Form label</p>
            <p className="type-eyebrow text-accent-ink">Eyebrow / overline</p>
            <p className="type-nav">Navigation text</p>
            <p className="type-button">Button text</p>
          </Stack>
        </ShowcaseBlock>
        <Divider />

        <ShowcaseBlock id="buttons" title="Buttons and links">
          <div className="flex flex-wrap items-center gap-3">
            <Button>Primary</Button>
            <Button variant="secondary">Secondary</Button>
            <Button variant="outline">Outline</Button>
            <Button variant="ghost">Ghost</Button>
            <Button variant="destructive">Destructive</Button>
            <Button disabled>Disabled</Button>
            <Button variant="link">Text link</Button>
            <a href="#buttons" className="type-body text-blue underline underline-offset-4">Inline text link</a>
          </div>
          <div className="surface-dark flex flex-wrap gap-3 p-6">
            <Button variant="inverse">Inverse primary</Button>
            <Button variant="outline">Outline on navy</Button>
          </div>
        </ShowcaseBlock>
        <Divider />

        <ShowcaseBlock id="interactive" title="Interactive components">
          <InteractiveDemos />
        </ShowcaseBlock>
        <Divider />

        <ShowcaseBlock id="content" title="Content components">
          <Grid cols={3}>
            <ServiceCard index={1} title="[Sample] Service card" summary="Concise summary of a service area. Cards without a live destination render without a link." />
            <ServiceCard index={2} title="[Sample] Linked service card" summary="When the destination is live, the whole card becomes a single link." href="#content" />
            <IndustryCard title="[Sample] Industry card" summary="A short description of a sector." href="#content" />
          </Grid>
          <Grid cols={3}>
            <CaseStudyCard title="[Sample] Project card" summary="Every project card shows its classification, so internal products are never presented as client work." href="#content" classification="Internal product" technologies={["TypeScript", "PostgreSQL"]} />
            <ArticleCard title="[Sample] Article card" excerpt="Article excerpt text for the insights listing." href="#content" category="Engineering" publishedAt="2026-01-15T00:00:00Z" />
            <div className="flex flex-col gap-3">
              <DocumentCard title="[Sample] Public document" description="Visible to everyone." visibility="public" format="PDF" size="240 KB" href="#content" />
              <DocumentCard title="[Sample] On-request document" visibility="on-request" format="PDF" href="#content" />
            </div>
          </Grid>
          <div className="flex flex-wrap gap-2">
            <TechnologyLabel>Laravel</TechnologyLabel><TechnologyLabel>Next.js</TechnologyLabel><TechnologyLabel>AWS</TechnologyLabel>
          </div>
          <EmptyState title="No case studies published yet" description="Empty states say plainly that content isn't available yet, instead of filling the space with placeholders." />
        </ShowcaseBlock>
      </Container>

      <CtaSection id="cta-demo" title="[Sample] Call-to-action section" body="Solid navy band used to close a page." primary={{ label: "Primary action", href: "#cta-demo" }} secondary={{ label: "Secondary action", href: "#cta-demo" }} />

      <Container>
        <ShowcaseBlock id="forms" title="Form components">
          <form className="grid max-w-2xl gap-6" action="#" aria-label="Sample form (does not submit)">
            <TextField label="Full name" name="name" required autoComplete="name" />
            <EmailField label="Email address" name="email" required hint="We'll only use this to reply to you." />
            <TextField label="Organisation" name="org" error="Enter your organisation name." />
            <SelectField label="Area of interest" name="topic" options={[{ value: "software", label: "Software engineering" }, { value: "cloud", label: "Cloud & DevOps" }]} />
            <TextAreaField label="Message" name="message" required maxLength={2000} />
            <RadioField label="Preferred contact method" name="method" options={[{ value: "email", label: "Email" }, { value: "phone", label: "Telephone" }]} />
            <FileField label="Supporting document" name="file" accept=".pdf,.docx" maxSizeMb={10} />
            <CheckboxField label="I agree to be contacted about this enquiry." name="consent" required />
          </form>
        </ShowcaseBlock>
        <Divider />

        <ShowcaseBlock id="system" title="Messages and loading">
          <div className="grid gap-4 md:grid-cols-2">
            <Message tone="success" title="Enquiry sent">We&apos;ll reply as soon as possible.</Message>
            <Message tone="warning" title="Check your details">Some fields need attention.</Message>
            <Message tone="error" title="Something went wrong">Please try again.</Message>
            <Message tone="info" title="Information">Informational notice.</Message>
          </div>
          <div className="max-w-md"><LoadingSkeleton /></div>
        </ShowcaseBlock>
      </Container>
    </>
  )
}
