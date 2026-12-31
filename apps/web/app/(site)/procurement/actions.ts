"use server"

import { cookies, headers } from "next/headers"

import { ApiError, apiPost } from "@/lib/api/client"
import { parseAttribution } from "@/lib/attribution-server"
import { isAccessToken, postAccess } from "@/lib/procurement-data"

export interface FormState {
  status: "idle" | "error" | "success"
  message?: string
  reference?: string
  fieldErrors?: Record<string, string>
  values?: Record<string, string>
}

async function clientIp(): Promise<string | null> {
  const h = await headers()
  const forwarded = h.get("x-forwarded-for")?.split(",")[0]?.trim()
  const ip = forwarded || h.get("x-real-ip") || null
  return ip && /^[0-9a-fA-F:.]{3,45}$/.test(ip) ? ip : null
}

function failure(e: unknown, values: Record<string, string>, what: string): FormState {
  if (e instanceof ApiError && e.status === 422 && e.details) {
    // Nested API keys (services.0) are reported against their field.
    const fieldErrors: Record<string, string> = {}
    for (const [k, v] of Object.entries(e.details)) fieldErrors[k.split(".")[0]] ??= v[0] ?? "Check this field."
    return { status: "error", message: "Please correct the highlighted fields.", fieldErrors, values }
  }
  if (e instanceof ApiError && e.status === 429) {
    return { status: "error", message: `We've received several ${what}s from your connection recently. Please wait a little while and try again.`, values }
  }
  console.error(`[procurement] ${what} failed`, e instanceof ApiError ? `${e.status} ${e.code} ${e.requestId ?? ""}` : (e as Error).name)
  return { status: "error", message: `Your ${what} couldn't be sent just now. Please try again in a few minutes.`, values }
}

const ENQUIRY_FIELDS = ["full_name", "email", "organisation", "organisation_type", "job_title", "country", "requirement_type", "opportunity_title",
  "tender_reference", "estimated_value", "currency", "submission_deadline", "procurement_stage", "engagement_model", "description"] as const

/** Procurement enquiry (Sprint 4 §26). The API validates and stores it in the enquiries module. */
export async function submitProcurementEnquiry(_prev: FormState, formData: FormData): Promise<FormState> {
  const values: Record<string, string> = {}
  for (const f of ENQUIRY_FIELDS) values[f] = String(formData.get(f) ?? "").trim()
  const services = formData.getAll("services").map(String).filter((s) => /^[a-z0-9-]{1,80}$/.test(s)).slice(0, 7)
  values.services = services.join(",")

  const payload = {
    ...Object.fromEntries(ENQUIRY_FIELDS.map((f) => [f, values[f] === "" ? null : values[f]])),
    services,
    privacy_acknowledged: formData.get("privacy_acknowledged") === "on",
    website: String(formData.get("website") ?? ""),
    form_elapsed_ms: Number(formData.get("form_elapsed_ms") ?? 0) || null,
    attribution: parseAttribution(formData.get("attribution")),
  }
  try {
    const data = await apiPost<{ reference: string }>("/procurement/enquiries", payload, await clientIp())
    return { status: "success", reference: data.reference }
  } catch (e) {
    return failure(e, values, "enquiry")
  }
}

const REQUEST_FIELDS = ["document", "full_name", "email", "organisation", "job_title", "country", "procurement_reference", "purpose"] as const

/** Restricted document request (Sprint 4 §15). Nothing is approved automatically. */
export async function submitDocumentRequest(_prev: FormState, formData: FormData): Promise<FormState> {
  const values: Record<string, string> = {}
  for (const f of REQUEST_FIELDS) values[f] = String(formData.get(f) ?? "").trim()
  const payload = {
    ...Object.fromEntries(REQUEST_FIELDS.map((f) => [f, values[f] === "" ? null : values[f]])),
    privacy_acknowledged: formData.get("privacy_acknowledged") === "on",
    website: String(formData.get("website") ?? ""),
    form_elapsed_ms: Number(formData.get("form_elapsed_ms") ?? 0) || null,
  }
  try {
    const data = await apiPost<{ reference: string }>("/procurement/document-requests", payload, await clientIp())
    return { status: "success", reference: data.reference }
  } catch (e) {
    return failure(e, values, "request")
  }
}

// ── Secure access: one-time email verification ─────────────────────────────────────────

export interface AccessState {
  status: "idle" | "code-sent" | "verified" | "error"
  message?: string
}

/** Cookie holding the verified download session. Scoped to the link's own path, HttpOnly, never readable by scripts. */
function sessionCookie(token: string) {
  return { name: "wz_access", path: `/procurement/access/${token}` }
}

export async function requestAccessCode(token: string): Promise<AccessState> {
  if (!isAccessToken(token)) return { status: "error", message: "This link is not valid." }
  const res = await postAccess(token, "code")
  if (res.status === 200) return { status: "code-sent", message: "We've sent a 6-digit code to the approved email address. It expires in 10 minutes." }
  if (res.status === 429) return { status: "error", message: "No more codes can be sent for this link. Please contact us for a new link." }
  return { status: "error", message: "We couldn't send a code. The link may have expired." }
}

export async function verifyAccessCode(token: string, _prev: AccessState, formData: FormData): Promise<AccessState> {
  if (!isAccessToken(token)) return { status: "error", message: "This link is not valid." }
  const code = String(formData.get("code") ?? "").replace(/\s+/g, "")
  if (!/^\d{6}$/.test(code)) return { status: "code-sent", message: "Enter the 6-digit code from the email." }
  const res = await postAccess(token, "verify", { code })
  const data = (res.body as { data?: { session?: string; expires_in?: number } } | null)?.data
  if (res.status !== 200 || !data?.session) {
    return { status: "code-sent", message: "That code is not valid or has expired. Check the latest email, or request a new code." }
  }
  const c = sessionCookie(token)
  ;(await cookies()).set(c.name, data.session, {
    path: c.path, httpOnly: true, sameSite: "strict", secure: process.env.NODE_ENV === "production", maxAge: data.expires_in ?? 1800,
  })
  return { status: "verified" }
}
