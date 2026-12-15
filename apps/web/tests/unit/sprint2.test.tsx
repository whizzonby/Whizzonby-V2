import { render, screen } from "@testing-library/react"
import { beforeEach, describe, expect, it, vi } from "vitest"

import { SectionRenderer } from "@/components/cms/section-renderer"
import { DirectoryList, Prose } from "@/components/editorial"
import { FaqList } from "@/components/editorial/faq-list"
import { SubmitButton } from "@/components/forms"
import { budgetOptions, enquiryCategories, isEnquiryCategory, servicePresentation } from "@/lib/content/site"
import { COUNTRIES } from "@/lib/countries"
import { liveRoutes } from "@/lib/routes"
import type { PageSection } from "@/types/api"

// ---- Server Action with the API client mocked ----
const apiPost = vi.fn()
// Only the network call is mocked; ApiError is the real class from the client module.
vi.mock("@/lib/api/client", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api/client")>()),
  apiPost: (...args: unknown[]) => apiPost(...args),
}))
vi.mock("next/headers", () => ({ headers: async () => new Headers({ "x-forwarded-for": "203.0.113.5, 10.0.0.1" }) }))

// Loaded per test (after the mocks are registered), not at module top level.
const load = async () => ({ ...(await import("@/app/(site)/contact/actions")), ...(await import("@/lib/api/client")) })

function form(values: Record<string, string>) {
  const fd = new FormData()
  for (const [k, v] of Object.entries(values)) fd.set(k, v)
  return fd
}
const valid = { full_name: "Ada", email: "ada@example.test", country: "GB", category: "cloud-devops", description: "A sufficiently detailed description.", privacy_acknowledged: "on", form_elapsed_ms: "9000" }

describe("submitEnquiry server action", () => {
  // Braces matter: a function returned from beforeEach is treated as a teardown hook, and
  // mockReset() returns the mock itself, which would then be called after each test.
  beforeEach(() => {
    apiPost.mockReset()
  })

  it("returns the reference on success and forwards the visitor IP", async () => {
    const { submitEnquiry } = await load()
    apiPost.mockResolvedValue({ reference: "WZ-ABCDEFGH" })
    const state = await submitEnquiry({ status: "idle" }, form(valid))

    expect(state).toEqual({ status: "success", reference: "WZ-ABCDEFGH" })
    const [path, payload, ip] = apiPost.mock.calls[0]
    expect(path).toBe("/enquiries")
    expect(ip).toBe("203.0.113.5")
    expect(payload).toMatchObject({ category: "cloud-devops", privacy_acknowledged: true, form_elapsed_ms: 9000, organisation: null })
  })

  it("maps API validation errors to fields and preserves submitted values", async () => {
    const { submitEnquiry, ApiError } = await load()
    apiPost.mockImplementation(async () => { throw new ApiError(422, "validation_failed", "invalid", null, { email: ["Enter an email address in the correct format."] }) })
    const state = await submitEnquiry({ status: "idle" }, form({ ...valid, email: "bad" }))

    expect(state.status).toBe("error")
    expect(state.fieldErrors).toEqual({ email: "Enter an email address in the correct format." })
    expect(state.values?.full_name).toBe("Ada")
    expect(state.values?.email).toBe("bad")
  })

  it("explains rate limiting without exposing internals", async () => {
    const { submitEnquiry, ApiError } = await load()
    apiPost.mockImplementation(async () => { throw new ApiError(429, "rate_limited", "Too many") })
    const state = await submitEnquiry({ status: "idle" }, form(valid))
    expect(state.message).toMatch(/wait a little while/)
    expect(state.values?.description).toBe(valid.description)
  })

  it("handles API outages gracefully and keeps the user's input", async () => {
    const { submitEnquiry, ApiError } = await load()
    apiPost.mockImplementation(async () => { throw new ApiError(0, "network_error", "API unreachable: TimeoutError") })
    vi.spyOn(console, "error").mockImplementation(() => {})
    const state = await submitEnquiry({ status: "idle" }, form(valid))
    expect(state.status).toBe("error")
    expect(state.message).toBe("Your enquiry couldn't be sent just now. Please try again in a few minutes.")
    expect(state.message).not.toMatch(/API|Timeout|network/)
    expect(state.values?.full_name).toBe("Ada")
  })
})

describe("enquiry form options", () => {
  it("matches the backend enum values", () => {
    expect(enquiryCategories.map((c) => c.value)).toEqual([
      "general", "software-engineering", "mobile-app-development", "cloud-devops", "cybersecurity", "ai-data",
      "digital-transformation", "managed-services", "procurement", "partnership",
    ])
    expect(budgetOptions.map((b) => b.value)).toEqual(["not_determined", "under_5k", "5k_15k", "15k_50k", "50k_100k", "100k_plus", "prefer_to_discuss"])
    expect(COUNTRIES).toHaveLength(249)
  })

  it("validates preselection values", () => {
    expect(isEnquiryCategory("cybersecurity")).toBe(true)
    expect(isEnquiryCategory("<script>")).toBe(false)
    expect(isEnquiryCategory(undefined)).toBe(false)
  })

  it("has a presentation for every approved service", () => {
    expect(Object.keys(servicePresentation)).toHaveLength(7)
  })
})

describe("loading state", () => {
  it("announces the pending state and blocks repeat submission", () => {
    render(<SubmitButton pending pendingLabel="Sending your enquiry…">Send enquiry</SubmitButton>)
    const button = screen.getByRole("button", { name: /Sending your enquiry/ })
    expect(button).toHaveAttribute("aria-busy", "true")
    expect(button).toHaveAttribute("aria-disabled", "true")
  })
})

describe("editorial components", () => {
  it("renders directory rows as links with headings", () => {
    render(<DirectoryList items={[{ title: "Cybersecurity", summary: "Security reviews", href: "/services/cybersecurity" }]} />)
    expect(screen.getByRole("link")).toHaveAttribute("href", "/services/cybersecurity")
    expect(screen.getByRole("heading", { name: "Cybersecurity" })).toBeInTheDocument()
  })

  it("renders FAQs as an accessible accordion with optional structured data", () => {
    const { container } = render(<FaqList items={[{ question: "Do you provide 24/7 support?", answer: "Hours are agreed per engagement." }]} structuredData />)
    expect(screen.getByRole("button", { name: "Do you provide 24/7 support?" })).toHaveAttribute("aria-expanded", "false")
    expect(container.querySelector('script[type="application/ld+json"]')?.textContent).toContain("FAQPage")
  })

  it("renders sanitised HTML from the API in Prose", () => {
    render(<Prose html="<p>Hello <strong>world</strong></p>" />)
    expect(screen.getByText("world").tagName).toBe("STRONG")
  })
})

describe("CMS section renderer", () => {
  it("renders known section types and ignores unknown ones", () => {
    const sections = [
      { type: "feature_list", data: { heading: "Why us", items: [{ title: "Clear", text: "Plain language" }] } },
      { type: "cta", data: { heading: "Talk to us", primary_label: "Contact", primary_href: "/contact" } },
      { type: "raw_html", data: { html: "<script>alert(1)</script>" } },
    ] as unknown as PageSection[]
    const { container } = render(<SectionRenderer sections={sections} />)

    expect(screen.getByRole("heading", { name: "Why us" })).toBeInTheDocument()
    expect(screen.getByRole("link", { name: "Contact" })).toHaveAttribute("href", "/contact")
    expect(container.innerHTML).not.toContain("<script>alert(1)</script>")
  })
})

describe("information architecture", () => {
  it("publishes only Sprint 2 routes", () => {
    const live = liveRoutes().map((r) => r.path)
    expect(live).toEqual(expect.arrayContaining(["/", "/about", "/services", "/our-approach", "/partnerships", "/contact", "/services/cybersecurity"]))
    expect(live).not.toContain("/industries")
    expect(live).not.toContain("/privacy") // legal pages are CMS-gated, not coded-live
  })
})
