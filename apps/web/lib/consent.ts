/*
 * Cookie consent (Sprint 6 §31–§33). Browser-only helpers: the choice lives in one first-party,
 * essential cookie, so the server-rendered (cached) pages never vary by visitor.
 *
 *   essential  always on: this consent cookie and security cookies set by forms.
 *   analytics  first-party page and content view counts, no identifiers, no third parties.
 *   marketing  remembering which campaign link brought you here (UTM parameters) for this browser
 *              session only, so an enquiry can be attributed. No advertising or tracking pixels.
 *
 * Nothing in either optional category runs until the visitor opts in. The record is versioned:
 * when the wording or categories change, CONSENT_VERSION changes and visitors are asked again.
 * Without an explicit opt-in nothing optional runs, so a Global Privacy Control signal is respected
 * by default (the banner doesn't read the signal itself yet).
 */

export const CONSENT_VERSION = "2026-12-31"
export const CONSENT_COOKIE = "wz_consent"
const MAX_AGE_DAYS = 180
export const OPEN_EVENT = "wz:open-consent"
export const CHANGE_EVENT = "wz:consent-changed"

export interface ConsentChoice {
  v: string
  analytics: boolean
  marketing: boolean
  at: string
}

export function readConsent(): ConsentChoice | null {
  if (typeof document === "undefined") return null
  const raw = document.cookie.split("; ").find((c) => c.startsWith(`${CONSENT_COOKIE}=`))?.slice(CONSENT_COOKIE.length + 1)
  if (!raw) return null
  try {
    const parsed = JSON.parse(decodeURIComponent(raw)) as Partial<ConsentChoice>
    if (parsed.v !== CONSENT_VERSION || typeof parsed.analytics !== "boolean" || typeof parsed.marketing !== "boolean") return null
    return { v: parsed.v, analytics: parsed.analytics, marketing: parsed.marketing, at: String(parsed.at ?? "") }
  } catch {
    return null
  }
}

export function saveConsent(choice: { analytics: boolean; marketing: boolean }): ConsentChoice {
  const record: ConsentChoice = { v: CONSENT_VERSION, ...choice, at: new Date().toISOString() }
  const secure = window.location.protocol === "https:" ? "; Secure" : ""
  document.cookie = `${CONSENT_COOKIE}=${encodeURIComponent(JSON.stringify(record))}; Max-Age=${MAX_AGE_DAYS * 86400}; Path=/; SameSite=Lax${secure}`
  if (!choice.marketing) {
    try { window.sessionStorage.removeItem("wz_attr") } catch { /* storage unavailable */ }
  }
  window.dispatchEvent(new CustomEvent(CHANGE_EVENT, { detail: record }))
  return record
}

/** True only after an explicit opt-in for the category, for the current consent version. */
export function hasConsent(category: "analytics" | "marketing"): boolean {
  const c = readConsent()
  return c !== null && c[category] === true
}

export function openConsentSettings(): void {
  window.dispatchEvent(new Event(OPEN_EVENT))
}
