/**
 * Types for the Laravel /api/v1 contract. Keep in sync with docs/api/OPENAPI.yaml.
 * Every public field is optional: the API leaves out anything that hasn't been verified and published.
 */

export interface ApiMeta {
  request_id: string | null
  pagination?: { current_page: number; per_page: number; total: number; last_page: number }
}

export interface ApiSuccess<T> {
  data: T
  meta: ApiMeta
}

export interface ApiErrorBody {
  error: { code: string; message: string; details?: Record<string, string[]> }
  meta: ApiMeta
}

export interface PublicSettings {
  branding: Partial<{ brand_name: string; positioning: string; tagline: string; logo_alt_text: string }>
  company: Partial<{ description: string; country_of_incorporation: string }>
  contact: Partial<{ general_email: string; procurement_email: string; security_email: string; phone: string; postal_address: string }>
  legal: Partial<{ legal_name: string; company_number: string; registered_office: string; vat_number: string; ico_registration: string }>
  social: Array<{ platform: string; label: string; url: string }>
}

export interface NavItem {
  label: string
  href: string
  external: boolean
  open_in_new_tab: boolean
  /** "cta" renders as the header's call-to-action button. */
  style?: "link" | "cta"
  children: NavItem[]
}

export interface PublicNavigation {
  header: NavItem[]
  footer: NavItem[]
}

export interface HealthStatus {
  status: "ok" | "degraded"
}

// ---------- Sprint 2: content ----------

export interface ApiImage {
  url: string
  alt: string
  width: number | null
  height: number | null
  caption: string | null
  credit: string | null
}

export interface ServiceSummary {
  title: string
  slug: string
  eyebrow: string | null
  summary: string
  image: ApiImage | null
}

export interface SeoOverrides {
  title?: string
  description?: string
  canonical?: string
  robots?: string
}

export interface ServiceDetail extends ServiceSummary {
  headline: string | null
  /** Sanitised HTML (allowlist) from the API. */
  description: string | null
  challenges: string[]
  capabilities: Array<{ title: string; text?: string | null }>
  deliverables: string[]
  technologies: string[]
  engagement_models: Array<{ title: string; text?: string | null }>
  faqs: Array<{ question: string; answer: string }>
  related: Array<{ title: string; slug: string; summary: string }>
  seo: SeoOverrides | null
  updated_at: string | null
}

export type PageSection =
  | { type: "hero"; data: { heading: string; text?: string | null; image?: ApiImage | null } }
  | { type: "rich_text"; data: { heading?: string | null; html: string } }
  | { type: "image_text"; data: { heading?: string | null; html: string; image: ApiImage | null; image_position: "start" | "end" } }
  | { type: "feature_list"; data: { heading?: string | null; intro?: string | null; items: Array<{ title: string; text?: string | null }> } }
  | { type: "service_overview"; data: { heading?: string | null; intro?: string | null; services: ServiceSummary[] } }
  | { type: "process_steps"; data: { heading?: string | null; steps: Array<{ title: string; text?: string | null }> } }
  | { type: "faq"; data: { heading?: string | null; items: Array<{ question: string; answer: string }> } }
  | { type: "cta"; data: { heading: string; text?: string | null; primary_label: string; primary_href: string; secondary_label?: string | null; secondary_href?: string | null } }

export interface PageDetail {
  title: string
  slug: string
  type: "standard" | "legal"
  summary: string | null
  introduction: string | null
  body: string | null
  sections: PageSection[]
  image: ApiImage | null
  seo: SeoOverrides | null
  published_at: string | null
  updated_at: string | null
}

export interface SitemapEntry {
  path: string
  updated_at: string | null
}
