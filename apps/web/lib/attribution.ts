import { hasConsent } from "@/lib/consent"

/*
 * Campaign attribution (Sprint 6 §34). With marketing consent only, the UTM parameters of the
 * link that brought the visitor are kept in sessionStorage (this tab's session, never a cookie)
 * as a first touch and a last touch, and sent with an enquiry. Values are allowlisted and
 * length-limited here and validated again by the API. Nothing else from the URL is kept.
 */

const KEY = "wz_attr"
const UTM = ["utm_source", "utm_medium", "utm_campaign", "utm_content", "utm_term"] as const
const VALUE = /^[A-Za-z0-9 ._+\-:/]{1,100}$/

export type Touch = Partial<Record<(typeof UTM)[number] | "landing_path", string>>
export interface Attribution { first_touch?: Touch; last_touch?: Touch }

export function utmFrom(search: string): Touch {
  const params = new URLSearchParams(search)
  const out: Touch = {}
  for (const k of UTM) {
    const v = params.get(k)?.trim()
    if (v && VALUE.test(v)) out[k] = v
  }
  return out
}

export function captureAttribution(pathname: string, search: string): void {
  if (!hasConsent("marketing")) return
  const utm = utmFrom(search)
  if (Object.keys(utm).length === 0) return
  const touch: Touch = { ...utm, landing_path: /^\/[A-Za-z0-9/_\-.]{0,299}$/.test(pathname) ? pathname : "/" }
  try {
    const current = readAttribution()
    window.sessionStorage.setItem(KEY, JSON.stringify({ first_touch: current.first_touch ?? touch, last_touch: touch }))
  } catch { /* storage unavailable: nothing is recorded */ }
}

export function readAttribution(): Attribution {
  if (!hasConsent("marketing")) return {}
  try {
    const raw = window.sessionStorage.getItem(KEY)
    if (!raw) return {}
    const parsed = JSON.parse(raw) as Attribution
    return { first_touch: parsed.first_touch, last_touch: parsed.last_touch }
  } catch {
    return {}
  }
}
