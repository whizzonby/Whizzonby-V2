/**
 * Public information architecture. This is the single source of truth for planned routes;
 * it is documented in docs/design/INFORMATION_ARCHITECTURE.md.
 *
 * `status` gates exposure:
 *   - "planned": the route doesn't exist yet. It is never linked, never in the sitemap.
 *   - "preview": it renders, but is incomplete. Never linked from public navigation, never in the sitemap.
 *   - "live": complete and reviewed. Can appear in navigation (via the CMS) and the sitemap.
 *   - "cms": rendered from a CMS page. Public, and in the sitemap, only while that page is published.
 *   - "content": rendered from published API content (Sprint 3 portfolio and industries, Sprint 4 procurement). The route
 *     404s, is dropped from navigation and is left out of the sitemap while it has no published
 *     content; the API sitemap lists it once it does.
 *
 * Changing a route to "live" is a deliberate content decision taken at the end of the sprint that builds it.
 */
export type RouteStatus = "planned" | "preview" | "live" | "cms" | "content"

export interface RouteDef {
  path: string
  title: string
  status: RouteStatus
  sprint: number
  children?: RouteDef[]
}

export const SITE_ROUTES: RouteDef[] = [
  { path: "/", title: "Home", status: "live", sprint: 2 },
  { path: "/about", title: "About", status: "live", sprint: 2 },
  {
    path: "/services", title: "Services", status: "live", sprint: 2,
    children: [
      { path: "/services/software-engineering", title: "Software Engineering", status: "live", sprint: 2 },
      { path: "/services/mobile-app-development", title: "Mobile App Development", status: "live", sprint: 2 },
      { path: "/services/cloud-devops", title: "Cloud & DevOps", status: "live", sprint: 2 },
      { path: "/services/cybersecurity", title: "Cybersecurity", status: "live", sprint: 2 },
      { path: "/services/ai-data", title: "AI & Data", status: "live", sprint: 2 },
      { path: "/services/digital-transformation", title: "Digital Transformation", status: "live", sprint: 2 },
      { path: "/services/managed-services", title: "Managed Services", status: "live", sprint: 2 },
    ],
  },
  {
    path: "/industries", title: "Industries", status: "content", sprint: 3,
    children: [
      { path: "/industries/government-public-sector", title: "Government & Public Sector", status: "content", sprint: 3 },
      { path: "/industries/international-development", title: "International Development", status: "content", sprint: 3 },
      { path: "/industries/financial-services", title: "Financial Services", status: "content", sprint: 3 },
      { path: "/industries/education", title: "Education", status: "content", sprint: 3 },
      { path: "/industries/healthcare", title: "Healthcare", status: "content", sprint: 3 },
      { path: "/industries/retail-commerce", title: "Retail & Commerce", status: "content", sprint: 3 },
      { path: "/industries/transport-logistics", title: "Transport & Logistics", status: "content", sprint: 3 },
    ],
  },
  { path: "/our-work", title: "Our Work", status: "content", sprint: 3 },
  { path: "/case-studies", title: "Case Studies", status: "content", sprint: 3 },
  { path: "/products", title: "Products", status: "content", sprint: 3 },
  {
    path: "/procurement", title: "Procurement", status: "content", sprint: 4,
    children: [
      { path: "/procurement/supplier-profile", title: "Supplier Profile", status: "content", sprint: 4 },
      { path: "/procurement/capabilities", title: "Corporate Capabilities", status: "content", sprint: 4 },
      { path: "/procurement/documents", title: "Document Library", status: "content", sprint: 4 },
      { path: "/procurement/compliance", title: "Compliance & Assurance", status: "content", sprint: 4 },
      { path: "/procurement/tender-collaboration", title: "Tender Collaboration", status: "content", sprint: 4 },
      { path: "/procurement/enquiry", title: "Procurement Enquiry", status: "content", sprint: 4 },
      // Utility routes: never in the sitemap (form confirmation states, secure access links).
      { path: "/procurement/document-request", title: "Request a Document", status: "preview", sprint: 4 },
    ],
  },
  { path: "/our-approach", title: "Our Approach", status: "live", sprint: 2 },
  { path: "/partnerships", title: "Partnerships", status: "live", sprint: 2 },
  { path: "/insights", title: "Insights", status: "content", sprint: 6 },
  { path: "/newsletter", title: "Newsletter", status: "content", sprint: 6 },
  { path: "/contact", title: "Contact", status: "live", sprint: 2 },
  { path: "/privacy", title: "Privacy Notice", status: "cms", sprint: 2 },
  { path: "/cookies", title: "Cookie Policy", status: "cms", sprint: 2 },
  { path: "/terms", title: "Terms of Use", status: "cms", sprint: 2 },
  { path: "/accessibility", title: "Accessibility Statement", status: "cms", sprint: 2 },
]

export function flattenRoutes(routes: RouteDef[] = SITE_ROUTES): RouteDef[] {
  return routes.flatMap((r) => [r, ...flattenRoutes(r.children ?? [])])
}

export const liveRoutes = () => flattenRoutes().filter((r) => r.status === "live")
