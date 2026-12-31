import "server-only"

/* Server-side clean-up of attribution posted by forms (Sprint 6 §34). */

const TOUCH_KEYS = ["utm_source", "utm_medium", "utm_campaign", "utm_content", "utm_term", "landing_path"] as const

/** Attribution sent by the form (marketing consent only): allowlisted keys, strings, length-limited. The API validates again. */
export function parseAttribution(value: FormDataEntryValue | null): Record<string, Record<string, string>> | null {
  if (typeof value !== "string" || value.length > 2000) return null
  try {
    const parsed = JSON.parse(value) as Record<string, unknown>
    const out: Record<string, Record<string, string>> = {}
    for (const touch of ["first_touch", "last_touch"] as const) {
      const t = parsed[touch]
      if (!t || typeof t !== "object") continue
      const clean: Record<string, string> = {}
      for (const k of TOUCH_KEYS) {
        const v = (t as Record<string, unknown>)[k]
        if (typeof v === "string" && v.length > 0) clean[k] = v.slice(0, k === "landing_path" ? 300 : 100)
      }
      if (Object.keys(clean).length > 0) out[touch] = clean
    }
    return Object.keys(out).length > 0 ? out : null
  } catch {
    return null
  }
}
