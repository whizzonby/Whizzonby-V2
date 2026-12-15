import { getCaseStudy, getIndustry, getProduct, getProject } from "@/lib/portfolio-data"
import { getService } from "@/lib/site-data"

import { EnquiryForm, type EnquiryContextItem } from "./enquiry-form"

type Search = Record<string, string | string[] | undefined>

const first = (v: string | string[] | undefined) => (Array.isArray(v) ? v[0] : v)?.trim() ?? ""

/**
 * Resolves optional page context from the URL (spec §37), for example
 * /contact?service=software-engineering&project=whizziq. Each reference is looked up in
 * published content; anything unknown or unpublished is ignored. The API validates again on
 * submission, so this is a convenience, not the security boundary.
 */
export async function ContextualEnquiryForm({ searchParams, privacyNoticePublished }: { searchParams: Promise<Search>; privacyNoticePublished: boolean }) {
  const params = await searchParams
  const [service, project, caseStudy, product, industry] = await Promise.all([
    first(params.service) ? getService(first(params.service)) : null,
    first(params.project) ? getProject(first(params.project)) : null,
    first(params.case_study) ? getCaseStudy(first(params.case_study)) : null,
    first(params.product) ? getProduct(first(params.product)) : null,
    first(params.industry) ? getIndustry(first(params.industry)) : null,
  ])

  const context: EnquiryContextItem[] = [
    caseStudy ? { key: "case_study", slug: caseStudy.slug, label: `Case study: ${caseStudy.title}` } : null,
    project && !caseStudy ? { key: "project", slug: project.slug, label: `Project: ${project.title}` } : null,
    // Keep the project reference alongside its case study (not shown twice).
    project && caseStudy ? { key: "project", slug: project.slug, label: "", hidden: true } : null,
    product ? { key: "product", slug: product.slug, label: `Product: ${product.name}` } : null,
    industry ? { key: "industry", slug: industry.slug, label: `Industry: ${industry.title}` } : null,
    service ? { key: "service", slug: service.slug, label: `Service: ${service.title}` } : null,
  ].filter((c): c is EnquiryContextItem => c !== null)

  return <EnquiryForm privacyNoticePublished={privacyNoticePublished} context={context} />
}
