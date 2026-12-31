/**
 * Option lists for the procurement forms. Values mirror the backend enums
 * (app/Modules/Procurement/Enums); the API rejects anything else.
 */
type Option = { value: string; label: string }

export const ORGANISATION_TYPES: Option[] = [
  { value: "government_department", label: "Government department" },
  { value: "local_authority", label: "Local authority" },
  { value: "ngo", label: "NGO" },
  { value: "international_development", label: "International development organisation" },
  { value: "education", label: "Educational institution" },
  { value: "healthcare", label: "Healthcare organisation" },
  { value: "private_sector", label: "Private-sector organisation" },
  { value: "technology_contractor", label: "Technology contractor" },
  { value: "other", label: "Other" },
]

export const REQUIREMENT_TYPES: Option[] = [
  { value: "tender_opportunity", label: "A live tender or quotation" },
  { value: "pre_market_engagement", label: "Pre-market engagement or market research" },
  { value: "direct_requirement", label: "A direct requirement (no formal tender yet)" },
  { value: "subcontracting", label: "Subcontracting or teaming" },
  { value: "supplier_information", label: "Supplier information request" },
  { value: "other", label: "Other" },
]

export const PROCUREMENT_STAGES: Option[] = [
  { value: "planning", label: "Planning or budgeting" },
  { value: "market_engagement", label: "Market engagement" },
  { value: "tender_open", label: "Tender open" },
  { value: "evaluation", label: "Evaluation" },
  { value: "awarded", label: "Contract awarded" },
  { value: "not_sure", label: "Not sure" },
]

export const ENGAGEMENT_MODELS: Option[] = [
  { value: "fixed_scope", label: "Fixed-scope project" },
  { value: "discovery", label: "Discovery and technical consultancy" },
  { value: "dedicated_capacity", label: "Dedicated engineering capacity" },
  { value: "implementation", label: "Technology implementation" },
  { value: "subcontracting", label: "Subcontracting" },
  { value: "systems_integration", label: "Systems integration" },
  { value: "modernisation", label: "Application modernisation" },
  { value: "support", label: "Ongoing technical support" },
  { value: "not_sure", label: "Not sure yet" },
]

export const CURRENCIES = ["GBP", "EUR", "USD", "GHS", "NGN", "KES", "ZAR", "XOF", "XAF", "CAD", "AUD", "CHF"] as const
