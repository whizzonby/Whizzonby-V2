import Image from "next/image"

import { ConversionBand, DirectoryList, Eyebrow, PrincipleList, Prose, StageTimeline } from "@/components/editorial"
import { FaqList } from "@/components/editorial/faq-list"
import { Container, Section } from "@/components/layout"
import type { ApiImage, PageSection } from "@/types/api"

/**
 * Renders typed CMS sections with trusted components. The API has already validated each
 * section against its schema and sanitised all HTML; unknown section types are ignored here
 * as a second line of defence.
 */
export function SectionRenderer({ sections }: { sections: PageSection[] }) {
  return <>{sections.map((s, i) => <RenderSection key={i} section={s} index={i} />)}</>
}

function CmsImage({ image, sizes }: { image: ApiImage; sizes: string }) {
  if (!image.width || !image.height) return null
  return <Image src={image.url} alt={image.alt} width={image.width} height={image.height} sizes={sizes} className="h-auto w-full" />
}

function RenderSection({ section, index }: { section: PageSection; index: number }) {
  const surface = index % 2 === 1 ? "warm" : "white"
  const headingId = `section-${index}`

  switch (section.type) {
    case "hero":
      return (
        <Section surface={surface} aria-labelledby={headingId}>
          <Container className="grid gap-10 lg:grid-cols-12 lg:items-center">
            <div className="flex flex-col gap-4 lg:col-span-7">
              <h2 id={headingId} className="type-h2">{section.data.heading}</h2>
              {section.data.text ? <p className="type-lead text-muted-foreground">{section.data.text}</p> : null}
            </div>
            {section.data.image ? <div className="lg:col-span-5"><CmsImage image={section.data.image} sizes="(min-width: 1024px) 40vw, 100vw" /></div> : null}
          </Container>
        </Section>
      )
    case "rich_text":
      return (
        <Section surface="white" spacing="compact" aria-labelledby={section.data.heading ? headingId : undefined}>
          <Container size="prose" className="flex flex-col gap-4">
            {section.data.heading ? <h2 id={headingId} className="type-h3">{section.data.heading}</h2> : null}
            <Prose html={section.data.html} />
          </Container>
        </Section>
      )
    case "image_text":
      return (
        <Section surface={surface}>
          <Container className="grid items-center gap-10 lg:grid-cols-2 lg:gap-16">
            {section.data.image ? (
              <div className={section.data.image_position === "end" ? "lg:order-2" : undefined}>
                <CmsImage image={section.data.image} sizes="(min-width: 1024px) 45vw, 100vw" />
              </div>
            ) : null}
            <div className="flex flex-col gap-4">
              {section.data.heading ? <h2 className="type-h3">{section.data.heading}</h2> : null}
              <Prose html={section.data.html} />
            </div>
          </Container>
        </Section>
      )
    case "feature_list":
      return (
        <Section surface={surface}>
          <Container className="flex flex-col gap-8">
            {section.data.heading ? <h2 className="type-h3">{section.data.heading}</h2> : null}
            {section.data.intro ? <p className="type-body max-w-2xl text-muted-foreground">{section.data.intro}</p> : null}
            <PrincipleList items={section.data.items.map((i) => ({ title: i.title, text: i.text ?? undefined }))} />
          </Container>
        </Section>
      )
    case "service_overview":
      return (
        <Section surface={surface}>
          <Container className="flex flex-col gap-8">
            {section.data.heading ? <h2 className="type-h3">{section.data.heading}</h2> : null}
            {section.data.intro ? <p className="type-body max-w-2xl text-muted-foreground">{section.data.intro}</p> : null}
            <DirectoryList items={section.data.services.map((s) => ({ href: `/services/${s.slug}`, title: s.title, summary: s.summary }))} />
          </Container>
        </Section>
      )
    case "process_steps":
      return (
        <Section surface={surface}>
          <Container className="flex flex-col gap-8">
            {section.data.heading ? <h2 className="type-h3">{section.data.heading}</h2> : null}
            <StageTimeline stages={section.data.steps.map((s) => ({ title: s.title, text: s.text ?? "" }))} />
          </Container>
        </Section>
      )
    case "faq":
      return (
        <Section surface={surface}>
          <Container className="grid gap-8 lg:grid-cols-12">
            <div className="lg:col-span-4">{section.data.heading ? <h2 className="type-h3">{section.data.heading}</h2> : <Eyebrow>Questions</Eyebrow>}</div>
            <div className="lg:col-span-8"><FaqList items={section.data.items} /></div>
          </Container>
        </Section>
      )
    case "cta":
      return (
        <ConversionBand
          id={headingId}
          title={section.data.heading}
          body={section.data.text ?? undefined}
          primary={{ label: section.data.primary_label, href: section.data.primary_href }}
          secondary={section.data.secondary_label && section.data.secondary_href ? { label: section.data.secondary_label, href: section.data.secondary_href } : undefined}
        />
      )
    default:
      return null
  }
}

