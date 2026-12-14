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
  contact: Partial<{ general_email: string; phone: string; postal_address: string }>
  legal: Partial<{ legal_name: string; company_number: string; registered_office: string; vat_number: string; ico_registration: string }>
  social: Array<{ platform: string; label: string; url: string }>
}

export interface NavItem {
  label: string
  href: string
  external: boolean
  open_in_new_tab: boolean
  children: NavItem[]
}

export interface PublicNavigation {
  header: NavItem[]
  footer: NavItem[]
}

export interface HealthStatus {
  status: "ok" | "degraded"
}
