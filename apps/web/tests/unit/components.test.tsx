import { render, screen } from "@testing-library/react"
import userEvent from "@testing-library/user-event"
import { describe, expect, it } from "vitest"

import { DocumentCard, ServiceCard } from "@/components/content"
import { EmailField, TextField } from "@/components/forms"
import { Message, StatusIndicator } from "@/components/system"
import { Button } from "@/components/ui/button"

describe("Button", () => {
  it("renders the primary variant by default with a 44px touch target", () => {
    render(<Button>Discuss your project</Button>)
    const btn = screen.getByRole("button", { name: "Discuss your project" })
    expect(btn.className).toContain("bg-navy")
    expect(btn.className).toContain("h-11")
  })

  it("renders as its child element when asChild is set", () => {
    render(<Button asChild><a href="https://example.org/x">Go</a></Button>)
    expect(screen.getByRole("link", { name: "Go" })).toHaveAttribute("href", "https://example.org/x")
  })
})

describe("form fields", () => {
  it("links the label, hint and error text to the control", () => {
    render(<TextField label="Organisation" name="org" hint="Your employer" error="Enter your organisation name." required />)
    const input = screen.getByLabelText(/Organisation/)
    expect(input).toHaveAttribute("aria-invalid", "true")
    expect(input).toBeRequired()
    expect(input).toHaveAccessibleDescription(/Your employer.*Enter your organisation name/)
    expect(screen.getByText(/\(required\)/)).toBeInTheDocument()
  })

  it("uses the email input type and autocomplete", () => {
    render(<EmailField label="Email" name="email" />)
    const input = screen.getByLabelText(/Email/)
    expect(input).toHaveAttribute("type", "email")
    expect(input).toHaveAttribute("autocomplete", "email")
  })

  it("is keyboard operable", async () => {
    render(<TextField label="Name" name="name" />)
    await userEvent.tab()
    expect(screen.getByLabelText(/Name/)).toHaveFocus()
  })
})

describe("content components", () => {
  it("renders a service card without a link while its page is not live", () => {
    render(<ServiceCard title="Cloud" summary="Summary" />)
    expect(screen.queryByRole("link")).not.toBeInTheDocument()
    expect(screen.getByRole("heading", { name: "Cloud" })).toBeInTheDocument()
  })

  it("refuses to render internal documents on the public site", () => {
    const { container } = render(<DocumentCard title="Internal policy" visibility="internal" />)
    expect(container).toBeEmptyDOMElement()
  })

  it("labels on-request documents", () => {
    render(<DocumentCard title="Insurance certificate" visibility="on-request" format="PDF" />)
    expect(screen.getByText(/Available on request/)).toBeInTheDocument()
  })
})

describe("system components", () => {
  it("announces errors with role=alert and other messages with role=status", () => {
    render(<><Message tone="error" title="Failed" /><Message tone="success" title="Sent" /></>)
    expect(screen.getByRole("alert")).toHaveTextContent("Failed")
    expect(screen.getByRole("status")).toHaveTextContent("Sent")
  })

  it("never conveys status by colour alone", () => {
    render(<StatusIndicator tone="success" label="Operational" />)
    expect(screen.getByText("Operational")).toBeVisible()
  })
})
