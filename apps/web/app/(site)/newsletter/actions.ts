"use server"

import { headers } from "next/headers"

import { ApiError, apiPost } from "@/lib/api/client"

/*
 * Newsletter server actions (Sprint 6 §20–§21). The API answers subscribe requests the same way
 * whatever happened (no enumeration), so the form always says "check your email".
 */

export interface NewsletterFormState {
  status: "idle" | "error" | "success"
  message?: string
  fieldErrors?: Record<string, string>
}

async function clientIp(): Promise<string | null> {
  const h = await headers()
  const ip = h.get("x-forwarded-for")?.split(",")[0]?.trim() || h.get("x-real-ip") || null
  return ip && /^[0-9a-fA-F:.]{3,45}$/.test(ip) ? ip : null
}

const SOURCES = new Set(["newsletter_page", "article", "footer", "campaign", "insights"])
const SLUG = /^[a-z0-9]+(?:-[a-z0-9]+)*$/

export async function subscribeNewsletter(_prev: NewsletterFormState, formData: FormData): Promise<NewsletterFormState> {
  const source = String(formData.get("source") ?? "newsletter_page")
  const campaign = String(formData.get("campaign") ?? "")
  const payload = {
    email: String(formData.get("email") ?? "").trim(),
    first_name: String(formData.get("first_name") ?? "").trim() || null,
    topics: formData.getAll("topics").map(String).filter((t) => SLUG.test(t)).slice(0, 12),
    consent: formData.get("consent") === "on",
    source: SOURCES.has(source) ? source : "newsletter_page",
    campaign: SLUG.test(campaign) ? campaign : null,
    website: String(formData.get("website") ?? ""),
    form_elapsed_ms: Number(formData.get("form_elapsed_ms") ?? 0) || null,
  }
  try {
    await apiPost("/newsletter/subscribe", payload, await clientIp())
    return { status: "success" }
  } catch (e) {
    if (e instanceof ApiError && e.status === 422 && e.details) {
      return { status: "error", message: "Please correct the highlighted fields.", fieldErrors: Object.fromEntries(Object.entries(e.details).map(([k, v]) => [k, v[0] ?? "Check this field."])) }
    }
    if (e instanceof ApiError && e.status === 429) return { status: "error", message: "Too many attempts from your connection. Please try again later." }
    return { status: "error", message: "We couldn't take your subscription just now. Please try again in a few minutes." }
  }
}

export interface PreferencesState { status: "idle" | "saved" | "error" | "unsubscribed"; message?: string }

const TOKEN = /^[A-Za-z0-9]{48}$/

export async function savePreferences(_prev: PreferencesState, formData: FormData): Promise<PreferencesState> {
  const token = String(formData.get("token") ?? "")
  if (!TOKEN.test(token)) return { status: "error", message: "This link is no longer valid." }
  try {
    await apiPost(`/newsletter/preferences/${token}`, { topics: formData.getAll("topics").map(String).filter((t) => SLUG.test(t)) }, await clientIp())
    return { status: "saved" }
  } catch {
    return { status: "error", message: "This link is no longer valid, or the change couldn't be saved." }
  }
}

export async function unsubscribeNewsletter(_prev: PreferencesState, formData: FormData): Promise<PreferencesState> {
  const token = String(formData.get("token") ?? "")
  if (!/^[A-Za-z0-9]{1,64}$/.test(token)) return { status: "error", message: "This link is no longer valid." }
  try {
    await apiPost(`/newsletter/unsubscribe/${token}`, {}, await clientIp())
    return { status: "unsubscribed" }
  } catch {
    return { status: "error", message: "We couldn't process that just now. Please try again in a few minutes." }
  }
}
