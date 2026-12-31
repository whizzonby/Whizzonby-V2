import { act, fireEvent, render, screen } from "@testing-library/react"
import { afterEach, describe, expect, it, vi } from "vitest"

import { PageViewTracker } from "@/components/analytics/track-view"
import { ConsentBanner, CookieSettingsLink } from "@/components/consent/consent-banner"
import { captureAttribution, readAttribution, utmFrom } from "@/lib/attribution"
import { parseAttribution } from "@/lib/attribution-server"
import { CONSENT_COOKIE, CONSENT_VERSION, hasConsent, readConsent, saveConsent } from "@/lib/consent"

/* Sprint 6 §29–§34: consent, consent-gated analytics and campaign attribution. */

vi.mock("next/navigation", () => ({ usePathname: () => "/services/cloud-devops", useSearchParams: () => new URLSearchParams("utm_source=linkedin&utm_medium=social") }))

function clearCookie() {
  document.cookie = `${CONSENT_COOKIE}=; Max-Age=0; Path=/`
  sessionStorage.clear()
}

afterEach(() => {
  clearCookie()
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})

describe("consent record", () => {
  it("has no consent until the visitor chooses, and records a versioned choice", () => {
    expect(readConsent()).toBeNull()
    expect(hasConsent("analytics")).toBe(false)
    saveConsent({ analytics: true, marketing: false })
    expect(readConsent()).toMatchObject({ v: CONSENT_VERSION, analytics: true, marketing: false })
    expect(hasConsent("analytics")).toBe(true)
    expect(hasConsent("marketing")).toBe(false)
  })

  it("asks again when the consent version changes", () => {
    document.cookie = `${CONSENT_COOKIE}=${encodeURIComponent(JSON.stringify({ v: "2020-01-01", analytics: true, marketing: true }))}; Path=/`
    expect(readConsent()).toBeNull()
    expect(hasConsent("analytics")).toBe(false)
  })

  it("ignores a malformed cookie", () => {
    document.cookie = `${CONSENT_COOKIE}=not-json; Path=/`
    expect(readConsent()).toBeNull()
  })
})

describe("consent banner", () => {
  it("shows equal accept and reject choices before any decision, and hides after one click", () => {
    render(<ConsentBanner cookiePolicyHref={null} />)
    const accept = screen.getByRole("button", { name: "Accept optional cookies" })
    const reject = screen.getByRole("button", { name: "Reject optional cookies" })
    expect(accept.className).toBe(reject.className)
    act(() => fireEvent.click(reject))
    expect(screen.queryByRole("region", { name: "Cookies on this website" })).toBeNull()
    expect(readConsent()).toMatchObject({ analytics: false, marketing: false })
  })

  it("reopens from Cookie settings with the categories and saves a granular choice", () => {
    saveConsent({ analytics: false, marketing: false })
    render(<><ConsentBanner cookiePolicyHref="/cookies" /><CookieSettingsLink /></>)
    expect(screen.queryByRole("region", { name: "Cookies on this website" })).toBeNull()
    act(() => fireEvent.click(screen.getByRole("button", { name: "Cookie settings" })))
    act(() => fireEvent.click(screen.getByRole("checkbox", { name: /Analytics/ })))
    act(() => fireEvent.click(screen.getByRole("button", { name: "Save my choices" })))
    expect(readConsent()).toMatchObject({ analytics: true, marketing: false })
  })
})

describe("analytics beacon", () => {
  it("sends nothing without analytics consent", () => {
    const beacon = vi.fn(() => true)
    vi.stubGlobal("navigator", { ...navigator, sendBeacon: beacon })
    render(<PageViewTracker />)
    expect(beacon).not.toHaveBeenCalled()
  })

  it("sends an allowlisted page view to the same-origin relay after consent", async () => {
    saveConsent({ analytics: true, marketing: false })
    const beacon = vi.fn((...args: [string, Blob]) => args.length > 0)
    vi.stubGlobal("navigator", { ...navigator, sendBeacon: beacon })
    render(<PageViewTracker />)
    expect(beacon).toHaveBeenCalledTimes(1)
    const call = beacon.mock.calls[0] as unknown as [string, Blob]
    expect(call[0]).toBe("/api/analytics")
    const body = JSON.parse(await call[1].text()) as Record<string, string>
    expect(body.event).toBe("page_view")
    expect(Object.keys(body).every((k) => ["event", "path", "referrer", "subject", "utm_source", "utm_medium", "utm_campaign", "utm_content", "utm_term"].includes(k))).toBe(true)
  })
})

describe("campaign attribution", () => {
  it("keeps only allowlisted, well-formed UTM values", () => {
    expect(utmFrom("?utm_source=linkedin&utm_medium=social&gclid=abc&utm_campaign=<script>&email=a@b.test")).toEqual({ utm_source: "linkedin", utm_medium: "social" })
  })

  it("records first and last touch only with marketing consent", () => {
    captureAttribution("/campaigns/cloud", "?utm_source=a&utm_medium=email")
    expect(readAttribution()).toEqual({})
    saveConsent({ analytics: false, marketing: true })
    captureAttribution("/campaigns/cloud", "?utm_source=a&utm_medium=email")
    captureAttribution("/insights/x", "?utm_source=b&utm_medium=social")
    expect(readAttribution()).toEqual({
      first_touch: { utm_source: "a", utm_medium: "email", landing_path: "/campaigns/cloud" },
      last_touch: { utm_source: "b", utm_medium: "social", landing_path: "/insights/x" },
    })
    saveConsent({ analytics: false, marketing: false })
    expect(readAttribution()).toEqual({})
    expect(sessionStorage.getItem("wz_attr")).toBeNull()
  })

  it("cleans attribution posted with a form on the server", () => {
    expect(parseAttribution(JSON.stringify({ first_touch: { utm_source: "a", email: "x@y.test" }, other: 1 }))).toEqual({ first_touch: { utm_source: "a" } })
    expect(parseAttribution("{}")).toBeNull()
    expect(parseAttribution("not json")).toBeNull()
    expect(parseAttribution("x".repeat(3000))).toBeNull()
  })
})
