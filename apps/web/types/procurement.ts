/** Public procurement payloads (Sprint 4). Mirrors the allowlisted API responses in PublicProcurement.php. */

export interface ProcurementDocumentSummary {
  title: string
  slug: string
  description: string | null
  category: { value: "corporate" | "technical" | "policy" | "assurance"; label: string }
  access: "download" | "request"
  version: string
  issue_date: string | null
  review_date: string | null
  expiry_date: string | null
  file_type: string
  size_bytes: number
  page_count: number | null
  download_path: string | null
  is_capability_statement: boolean
}

export interface ProjectRef {
  title: string
  href: string
  summary: string | null
}

export interface ProcurementOverview {
  sections: { supplier_profile: boolean; capabilities: boolean; documents: boolean; compliance: boolean; document_request: boolean }
  capability_statement: ProcurementDocumentSummary | null
  services: Array<{ title: string; slug: string; summary: string }>
  industries: Array<{ title: string; slug: string }>
  projects: ProjectRef[]
  procurement_contact: string | null
}

export interface Registration {
  platform: string
  jurisdiction?: string
  registration_type?: string
  identifier?: string
  registered_on?: string
  official_url?: string
}

export interface Credential {
  name: string
  issuer: string
  type: string
  scope?: string
  issued_on?: string
  expires_on?: string
  verification_url?: string
}

export interface Insurance {
  type: string
  provider?: string
  coverage?: string
  territorial_scope?: string
  valid_until?: string
}

export interface SupplierProfile {
  available: boolean
  corporate: Partial<{
    legal_name: string; trading_name: string; company_type: string; company_number: string; company_number_url: string
    country_of_incorporation: string; registered_office: string; vat_number: string; ico_registration: string; website: string
  }>
  contact: Partial<{ procurement_contact: string; procurement_email: string; general_email: string; phone: string }>
  description: string | null
  intended_markets: string | null
  capabilities: Array<{ title: string; slug: string; summary: string }>
  engagement_models: Array<{ value: string; label: string }>
  registrations: Registration[]
  credentials: Credential[]
  insurance: Insurance[]
  projects: ProjectRef[]
}

export interface Capability {
  title: string
  slug: string
  href: string
  summary: string
  capabilities: string[]
  deliverables: string[]
  technologies: string[]
  engagement_models: string[]
  industries: Array<{ title: string; slug: string }>
  projects: ProjectRef[]
}

export interface ComplianceTopic {
  key: string
  title: string
  basis: { value: string; label: string }
  summary: string
  body: string | null
  document: ProcurementDocumentSummary | null
}

export interface ComplianceCentre {
  available: boolean
  topics: ComplianceTopic[]
  credentials: Credential[]
  insurance: Insurance[]
  registrations: Registration[]
  policies: ProcurementDocumentSummary[]
}

export interface AccessDescription {
  document: { title: string; description: string | null; version: string; issue_date: string | null; file_type: string; size_bytes: number; page_count: number | null }
  reference: string
  expires_at: string
  downloads_remaining: number | null
  requires_verification: boolean
  verified: boolean
  recipient_hint: string
}
