import type { ApiImage, PageSection, SeoOverrides } from "@/types/api"
import type { ArticleDetail } from "@/types/insights"

/** Shapes returned by the Sprint 3 portfolio endpoints (allowlisted by PortfolioPresenter). */

export interface Labelled<V extends string = string> {
  value: V
  label: string
}

export type ProjectClassificationValue =
  | "internal_product" | "client_engagement" | "engineering_project" | "research_development" | "technology_prototype" | "technology_adaptation"

export type ImplementationStatusValue =
  | "concept" | "research" | "prototype" | "in_development" | "beta" | "implemented" | "production_deployed" | "archived"

export interface TechnologyRef {
  name: string
  slug: string
  category: Labelled
}

export interface PortfolioImage extends ApiImage {
  kind: "desktop_screenshot" | "mobile_screenshot" | "diagram" | "logo" | "photo"
  is_cover: boolean
  title: string | null
  description: string | null
  version: string | null
  /** Preview only. */
  publish_permitted?: boolean
  is_fixture?: boolean
}

export interface ProjectSummary {
  title: string
  slug: string
  /** Canonical page: the case study when one is published, otherwise /our-work/{slug}. */
  href: string
  classification: Labelled<ProjectClassificationValue>
  implementation_status: Labelled<ImplementationStatusValue>
  summary: string | null
  capabilities: string[]
  is_featured: boolean
  services: Array<{ title: string; slug: string }>
  industries: Array<{ title: string; slug: string }>
  technologies: TechnologyRef[]
  cover: PortfolioImage | null
  case_study?: { title: string; slug: string; href: string } | null
}

export interface ProjectDetail extends ProjectSummary {
  overview: string | null
  role_summary: string | null
  attribution_note: string | null
  duration: string | null
  client: string | null
  status_note: string | null
  media: PortfolioImage[]
  products?: Array<{ name: string; slug: string; href: string }>
  related?: ProjectSummary[]
  seo: SeoOverrides | null
  updated_at: string | null
  preview?: PreviewMeta
}

export interface FacetOption {
  value: string
  label: string
  count: number
}

export interface ProjectFacets {
  service: FacetOption[]
  industry: FacetOption[]
  classification: FacetOption[]
  technology: FacetOption[]
  status: FacetOption[]
}

export interface Pagination {
  total: number
  page: number
  per_page: number
  last_page: number
}

export interface CaseStudySummary {
  title: string
  slug: string
  href: string
  summary: string | null
  challenge_excerpt: string | null
  approach_excerpt: string | null
  is_featured: boolean
  project: Pick<ProjectSummary, "title" | "slug" | "classification" | "implementation_status" | "capabilities" | "services" | "industries" | "technologies" | "cover">
}

export interface CaseStudyDetail extends CaseStudySummary {
  overview: string | null
  challenge: string | null
  objectives: string[]
  solution: string | null
  architecture: Array<{ area: string; text: string }>
  technology_rationale: Array<{ technology: string; reason: string }>
  considerations: Array<{ title: string; text: string; status?: "implemented" | "proposed" }>
  implementation_status_detail: string | null
  outcomes: string[]
  sections: PageSection[]
  facts: Pick<ProjectDetail, "classification" | "implementation_status" | "role_summary" | "duration" | "client" | "attribution_note" | "technologies" | "industries" | "services" | "status_note">
  media: PortfolioImage[]
  products?: Array<{ name: string; slug: string; href: string }>
  related?: ProjectSummary[]
  seo: SeoOverrides | null
  updated_at: string | null
  preview?: PreviewMeta
}

export interface ProductSummary {
  name: string
  slug: string
  href: string
  category: string | null
  summary: string | null
  audience: string | null
  availability: Labelled
  platforms: Labelled[]
  logo: ApiImage | null
  case_study?: { title: string; slug: string; href: string } | null
}

export interface ProductDetail extends ProductSummary {
  description: string | null
  problem: string | null
  features: Array<{ title: string; text?: string | null }>
  availability_note: string | null
  highlights: string[]
  links: Array<{ type: "website" | "app_store" | "play_store"; label: string; url: string }>
  project?: { title: string; href: string } | null
  technologies: TechnologyRef[]
  media: PortfolioImage[]
  seo: SeoOverrides | null
  updated_at: string | null
  preview?: PreviewMeta
}

export interface IndustrySummary {
  title: string
  slug: string
  href: string
  eyebrow: string | null
  summary: string
  image: ApiImage | null
}

export interface IndustryDetail extends IndustrySummary {
  headline: string | null
  introduction: string | null
  challenges: string[]
  opportunities: Array<{ title: string; text?: string | null }>
  solutions: Array<{ title: string; text?: string | null }>
  considerations: Array<{ title: string; text?: string | null }>
  delivery_note: string | null
  faqs: Array<{ question: string; answer: string }>
  cta_heading: string | null
  cta_text: string | null
  services: Array<{ title: string; slug: string; summary: string }>
  projects: ProjectSummary[]
  seo: SeoOverrides | null
  updated_at: string | null
}

export interface PreviewMeta {
  publication_status: string
  approval_current: boolean
}

export type PreviewPayload =
  | { type: "project"; data: ProjectDetail }
  | { type: "case_study"; data: CaseStudyDetail }
  | { type: "product"; data: ProductDetail }
  | { type: "portfolio"; data: { projects: Array<ProjectSummary & { publication_status: string }> } }
  // Sprint 6: an article's current (unreviewed) content.
  | { type: "article"; data: Omit<ArticleDetail, "seo" | "is_featured"> & { is_featured?: boolean; publication_status: string } }

export interface ProjectFilters {
  service?: string
  industry?: string
  classification?: string
  technology?: string
  status?: string
  q?: string
  page?: number
}
