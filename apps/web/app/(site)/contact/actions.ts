"use server"

import { headers } from "next/headers"

import { ApiError, apiPost } from "@/lib/api/client"
import { parseAttribution } from "@/lib/attribution-server"
import { isEnquiryCategory } from "@/lib/content/site"

export interface EnquiryFormState {
  status: "idle" | "error" | "success"
  message?: string
  reference?: string
  fieldErrors?: Record<string, string>
  /** Submitted values, returned so the form can be re-filled after a validation error. */
  values?: Record<string, string>
}

const FIELDS = ["full_name", "organisation", "email", "phone", "country", "category", "budget", "expected_start", "description"] as const
const CONTEXT_FIELDS = ["context_service", "context_project", "context_case_study", "context_product", "context_industry"] as const

function contextSlug(value: FormDataEntryValue | null): string | null {
  const v = typeof value === "string" ? value.trim() : ""
  return /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(v) && v.length <= 80 ? v : null
}

/** The visitor's IP as seen by this server (first X-Forwarded-For hop, set by the reverse proxy). */
async function clientIp(): Promise<string | null> {
  const h = await headers()
  const forwarded = h.get("x-forwarded-for")?.split(",")[0]?.trim()
  const ip = forwarded || h.get("x-real-ip") || null
  return ip && /^[0-9a-fA-F:.]{3,45}$/.test(ip) ? ip : null
}

/**
 * Submits an enquiry to the Laravel API. Validation is authoritative on the API: its field errors
 * are mapped back onto the form. Messages are generic. Internal details are never shown.
 */
export async function submitEnquiry(_prev: EnquiryFormState, formData: FormData): Promise<EnquiryFormState> {
  const values: Record<string, string> = {}
  for (const f of FIELDS) values[f] = String(formData.get(f) ?? "").trim()

  const payload = {
    ...Object.fromEntries(FIELDS.map((f) => [f, values[f] === "" ? null : values[f]])),
    category: isEnquiryCategory(values.category) ? values.category : values.category || null,
    privacy_acknowledged: formData.get("privacy_acknowledged") === "on",
    source: String(formData.get("source") ?? "website_contact"),
    website: String(formData.get("website") ?? ""),
    form_elapsed_ms: Number(formData.get("form_elapsed_ms") ?? 0) || null,
    campaign: contextSlug(formData.get("campaign")),
    attribution: parseAttribution(formData.get("attribution")),
    // Optional page context (Sprint 3 §37). Slugs only; the API drops anything unpublished.
    ...Object.fromEntries(
      CONTEXT_FIELDS.map((f) => [f, contextSlug(formData.get(f))]).filter(([, v]) => v !== null),
    ),
  }

  try {
    const data = await apiPost<{ reference: string }>("/enquiries", payload, await clientIp())
    return { status: "success", reference: data.reference }
  } catch (e) {
    if (e instanceof ApiError && e.status === 422 && e.details) {
      const fieldErrors = Object.fromEntries(Object.entries(e.details).map(([k, v]) => [k, v[0] ?? "Check this field."]))
      return { status: "error", message: "Please correct the highlighted fields.", fieldErrors, values }
    }
    if (e instanceof ApiError && e.status === 429) {
      return { status: "error", message: "We've received several enquiries from your connection recently. Please wait a little while and try again.", values }
    }
    console.error("[enquiry] submission failed", e instanceof ApiError ? `${e.status} ${e.code} ${e.requestId ?? ""}` : (e as Error).name)
    return { status: "error", message: "Your enquiry couldn't be sent just now. Please try again in a few minutes.", values }
  }
}
