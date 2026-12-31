import type { Metadata } from "next"

import { ConversionBand, Eyebrow, PageHero, PrincipleList, StageTimeline } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { ProcurementNav } from "@/components/procurement"
import { photos } from "@/lib/images"
import { getProcurementOverview } from "@/lib/procurement-data"
import { pageMetadata } from "@/lib/seo"

export const metadata: Metadata = pageMetadata({
  title: "Tender collaboration",
  description: "How Whizzonby can contribute specialist software, cloud and security engineering to joint bids, subcontracts and consortium proposals.",
  path: "/procurement/tender-collaboration",
})

const models = [
  { title: "Technology subcontracting", text: "A defined engineering workstream delivered under the prime contractor's governance." },
  { title: "Joint tender preparation", text: "Technical solution design, approach and method statements for the parts we would deliver." },
  { title: "Consortium participation", text: "A named role in a consortium bid, where the opportunity and terms suit both parties." },
  { title: "Specialist software engineering", text: "Applications, platforms, APIs and integrations as a component of a larger programme." },
  { title: "Cloud infrastructure delivery", text: "Designing, building and operating the environments that partner-delivered systems run on." },
  { title: "Cybersecurity engineering", text: "Security reviews, hardening and secure development support within a wider delivery." },
  { title: "Mobile application development", text: "Cross-platform mobile applications and the backend services they depend on." },
  { title: "Systems integration", text: "Connecting new and existing systems through well-documented, testable interfaces." },
  { title: "Technical discovery", text: "Short discovery work to clarify requirements, risks and options before a bid or a build." },
  { title: "Ongoing application support", text: "Maintenance and improvement once a jointly delivered system is live." },
]

const steps = [
  { title: "Share the opportunity", text: "Send the notice or a summary: buyer, scope, deadlines and the capability you are looking for." },
  { title: "Fit check", text: "We confirm quickly whether the work matches our capabilities and capacity, and say so if it doesn't." },
  { title: "Agree roles", text: "Scope, responsibilities, interfaces and commercial terms are agreed in writing, including confidentiality." },
  { title: "Prepare together", text: "We contribute technical content, evidence and pricing for our part, to your timetable." },
]

/** Tender collaboration (Sprint 4 §25). No partnership, consortium or framework membership is implied. */
export default async function TenderCollaborationPage() {
  const overview = await getProcurementOverview()

  return (
    <>
      <PageHero
        eyebrow="Tender collaboration"
        title="Engineering partnerships for complex technology opportunities."
        intro={
          <p>
            We work with prime contractors, consultancies, systems integrators and development organisations that need specialist engineering for a
            bid or a programme, as a subcontractor, a consortium member or a delivery partner.
          </p>
        }
        photo={photos.collaboration}
        breadcrumbs={<Breadcrumbs items={[{ label: "Procurement", href: "/procurement" }, { label: "Tender collaboration" }]} />}
      />
      <ProcurementNav current="/procurement/tender-collaboration" sections={overview.sections} />

      <Section aria-labelledby="models-title">
        <Container className="flex flex-col gap-10">
          <div className="flex max-w-2xl flex-col gap-4">
            <Eyebrow>Collaboration models</Eyebrow>
            <h2 id="models-title" className="type-h2">How we can contribute</h2>
            <p className="type-body text-muted-foreground">
              Each arrangement is agreed for the specific opportunity. We don&apos;t list partners, consortia or frameworks unless an arrangement has been
              formally agreed and can be verified.
            </p>
          </div>
          <PrincipleList items={models} />
        </Container>
      </Section>

      <Section surface="warm" aria-labelledby="steps-title">
        <Container className="flex flex-col gap-10">
          <div className="flex max-w-2xl flex-col gap-4">
            <Eyebrow>Starting a conversation</Eyebrow>
            <h2 id="steps-title" className="type-h2">From opportunity to agreed roles</h2>
          </div>
          <StageTimeline stages={steps} />
        </Container>
      </Section>

      <Section aria-labelledby="expect-title">
        <Container className="grid gap-10 lg:grid-cols-12">
          <div className="flex flex-col gap-4 lg:col-span-4">
            <Eyebrow>What partners can expect</Eyebrow>
            <h2 id="expect-title" className="type-h2">Straightforward to work with</h2>
          </div>
          <ul className="flex flex-col gap-4 type-body lg:col-span-8 [&>li]:border-l-2 [&>li]:border-navy [&>li]:pl-4">
            <li>An early, honest view of whether the opportunity fits, including when it doesn&apos;t.</li>
            <li>Technical content written for evaluators, with claims we can evidence.</li>
            <li>Confidential handling of tender documents and pricing, on request under a non-disclosure agreement.</li>
            <li>Work within your bid governance, timetable and quality review.</li>
          </ul>
        </Container>
      </Section>

      <ConversionBand
        title="Discuss a tender collaboration."
        body="Tell us about the opportunity, the deadline and the capability you need."
        primary={{ label: "Discuss a tender collaboration", href: "/procurement/enquiry?type=subcontracting" }}
        secondary={{ label: "Explore our capabilities", href: "/procurement/capabilities" }}
      />
    </>
  )
}
