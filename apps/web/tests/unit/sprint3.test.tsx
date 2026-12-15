import { fireEvent, render, screen, within } from "@testing-library/react"
import { beforeEach, describe, expect, it, vi } from "vitest"

import { ProjectFeature, ProjectRow, StatusLabel } from "@/components/portfolio"
import { DiagramFigure } from "@/components/portfolio/diagram"
import { PortfolioFilters } from "@/components/portfolio/filters"
import { Gallery } from "@/components/portfolio/gallery"
import { contextHref } from "@/components/portfolio/views"
import type { PortfolioImage, ProjectFacets, ProjectSummary } from "@/types/portfolio"

vi.mock("server-only", () => ({}))
vi.mock("next/cache", () => ({ cacheLife: () => {}, cacheTag: () => {} }))

const apiPost = vi.fn()
vi.mock("@/lib/api/client", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/api/client")>()),
  apiPost: (...args: unknown[]) => apiPost(...args),
}))
vi.mock("next/headers", () => ({ headers: async () => new Headers({ "x-forwarded-for": "203.0.113.5" }) }))

const project: ProjectSummary = {
  title: "Example Platform",
  slug: "example-platform",
  href: "/case-studies/example-platform-case-study",
  classification: { value: "internal_product", label: "Internal Product" },
  implementation_status: { value: "prototype", label: "Prototype" },
  summary: "An approved summary.",
  capabilities: ["API development", "Data modelling"],
  is_featured: true,
  services: [{ title: "Software Engineering", slug: "software-engineering" }],
  industries: [],
  technologies: [{ name: "Laravel", slug: "laravel", category: { value: "backend", label: "Backend Frameworks" } }],
  cover: null,
  case_study: { title: "Case study", slug: "example-platform-case-study", href: "/case-studies/example-platform-case-study" },
}

const image = (n: number, extra: Partial<PortfolioImage> = {}): PortfolioImage => ({
  url: `/media/0000000${n}-0000-0000-0000-000000000000.png`, alt: `Screenshot ${n}`, width: 1600, height: 1000, caption: `Caption ${n}`,
  credit: null, kind: "desktop_screenshot", is_cover: false, title: null, description: null, version: null, ...extra,
})

describe("project presentation", () => {
  it("conveys status with text and an icon, not colour alone", () => {
    render(<StatusLabel status={{ value: "prototype", label: "Prototype" }} />)
    expect(screen.getByText("Prototype")).toBeInTheDocument()
    expect(screen.getByText("Status:", { exact: false })).toHaveClass("sr-only")
  })

  it("links to the canonical case study with a meaningful accessible name", () => {
    render(<ProjectFeature project={project} index={0} />)
    const link = screen.getByRole("link", { name: /read the case study: example platform/i })
    expect(link).toHaveAttribute("href", "/case-studies/example-platform-case-study")
    expect(screen.getByRole("heading", { name: "Example Platform" })).toBeInTheDocument()
    expect(screen.getByText("Internal Product")).toBeInTheDocument()
  })

  it("renders no placeholder image when a project has no approved image", () => {
    render(<ProjectFeature project={{ ...project, cover: null }} index={0} />)
    expect(screen.queryByRole("img")).toBeNull()
  })

  it("renders directory rows with classification, status and technologies", () => {
    render(<ul><ProjectRow project={project} note="Publication status: Draft" /></ul>)
    const row = screen.getAllByRole("listitem")[0]
    expect(within(row).getByText("Publication status: Draft")).toBeInTheDocument()
    expect(within(row).getByText("Laravel")).toBeInTheDocument()
  })
})

describe("portfolio filters", () => {
  const facets: ProjectFacets = {
    service: [{ value: "software-engineering", label: "Software Engineering", count: 2 }, { value: "ai-data", label: "AI & Data", count: 1 }],
    industry: [{ value: "education", label: "Education", count: 1 }],
    classification: [{ value: "internal_product", label: "Internal Product", count: 2 }, { value: "research_development", label: "Research & Development", count: 1 }],
    technology: [],
    status: [{ value: "prototype", label: "Prototype", count: 3 }],
  }

  it("is a labelled GET search form that keeps the active filters", () => {
    render(<PortfolioFilters action="/our-work" facets={facets} active={{ service: "ai-data", q: "platform" }} total={1} />)
    const form = screen.getByRole("search", { name: /filter and search projects/i })
    expect(form).toHaveAttribute("method", "get")
    expect(screen.getByLabelText("Search projects")).toHaveValue("platform")
    expect(screen.getByLabelText("Service")).toHaveValue("ai-data")
    expect(screen.getByRole("link", { name: "Clear filters" })).toHaveAttribute("href", "/our-work")
    expect(screen.getByText("1 project match your filters")).toBeInTheDocument()
  })

  it("hides filters that couldn't narrow the list", () => {
    render(<PortfolioFilters action="/our-work" facets={facets} active={{}} total={3} />)
    expect(screen.queryByLabelText("Industry")).toBeNull()
    expect(screen.queryByLabelText("Technology")).toBeNull()
    expect(screen.queryByLabelText("Status")).toBeNull()
    expect(screen.getByLabelText("Project type")).toBeInTheDocument()
    expect(screen.queryByRole("link", { name: "Clear filters" })).toBeNull()
  })
})

describe("screenshot gallery", () => {
  it("opens an accessible dialog and moves between images with buttons and arrow keys", () => {
    render(<Gallery images={[image(1), image(2), image(3)]} />)
    fireEvent.click(screen.getByRole("button", { name: /enlarge image 2 of 3/i }))

    const dialog = screen.getByRole("dialog")
    expect(within(dialog).getByRole("img", { name: "Screenshot 2" })).toBeInTheDocument()
    expect(within(dialog).getByText("2 of 3")).toBeInTheDocument()

    fireEvent.click(within(dialog).getByRole("button", { name: /next/i }))
    expect(within(dialog).getByText("3 of 3")).toBeInTheDocument()
    fireEvent.keyDown(dialog, { key: "ArrowRight" })
    expect(within(dialog).getByText("1 of 3")).toBeInTheDocument()
    fireEvent.keyDown(dialog, { key: "ArrowLeft" })
    expect(within(dialog).getByText("3 of 3")).toBeInTheDocument()
  })

  it("shows captions visibly under each thumbnail", () => {
    render(<Gallery images={[image(1)]} />)
    expect(screen.getByText("Caption 1")).toBeInTheDocument()
  })
})

describe("architecture diagrams", () => {
  it("renders through an image with a title, version and a text description", () => {
    render(<DiagramFigure index={0} diagram={image(9, { kind: "diagram", url: "/media/x.svg", title: "System context", version: "v2", description: "The web app calls the API, which stores data in PostgreSQL." })} />)
    const img = screen.getByRole("img", { name: "Architecture diagram: System context" })
    expect(img.tagName).toBe("IMG")
    expect(img).toHaveAttribute("aria-describedby", "diagram-desc-0")
    expect(screen.getByText("(v2)")).toBeInTheDocument()
    expect(screen.getByText(/the web app calls the api/i)).toBeInTheDocument()
  })
})

describe("contextual enquiries", () => {
  beforeEach(() => {
    apiPost.mockReset()
  })

  it("builds contact links that carry page context", () => {
    expect(contextHref({ project: "whizziq", service: "software-engineering" })).toBe("/contact?project=whizziq&service=software-engineering")
    expect(contextHref({})).toBe("/contact")
  })

  it("forwards only well-formed context slugs to the API", async () => {
    apiPost.mockResolvedValue({ reference: "WZ-ABCDEFGH" })
    const { submitEnquiry } = await import("@/app/(site)/contact/actions")
    const fd = new FormData()
    for (const [k, v] of Object.entries({
      full_name: "Ada", email: "ada@example.test", country: "GB", category: "general",
      description: "A sufficiently detailed description.", privacy_acknowledged: "on", form_elapsed_ms: "9000",
      context_project: "whizziq", context_case_study: "<script>", context_industry: "education",
    })) fd.set(k, v)

    await submitEnquiry({ status: "idle" }, fd)
    const payload = apiPost.mock.calls[0][1] as Record<string, unknown>
    expect(payload.context_project).toBe("whizziq")
    expect(payload.context_industry).toBe("education")
    expect(payload).not.toHaveProperty("context_case_study")
  })
})
