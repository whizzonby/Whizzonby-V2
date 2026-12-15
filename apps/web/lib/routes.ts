/**
 * Public information architecture. This is the single source of truth for planned routes;
 * it is documented in docs/design/INFORMATION_ARCHITECTURE.md.
 *
 * `status` gates exposure:
 *   - "planned": the route doesn't exist yet. It is never linked, never in the sitemap.
 *   - "preview": it renders, but is incomplete. Never linked from public navigation, never in the sitemap.
 *   - "live": complete and reviewed. Can appear in navigation (via the CMS) and the sitemap.
 *   - "cms": rendered from a CMS page. Public, and in the sitemap, only while that page is published.
 *
 * Changing a route to "live" is a deliberate content decision taken at the end of the sprint that builds it.
 */
export type RouteStatus = "planned" | "preview" | "live" | "cms"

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
    path: "/industries", title: "Industries", status: "planned", sprint: 2,
    children: [
      { path: "/industries/government-public-sector", title: "Government & Public Sector", status: "planned", sprint: 2 },
      { path: "/industries/international-development", title: "International Development", status: "planned", sprint: 2 },
      { path: "/industries/financial-services", title: "Financial Services", status: "planned", sprint: 2 },
      { path: "/industries/education", title: "Education", status: "planned", sprint: 2 },
      { path: "/industries/healthcare", title: "Healthcare", status: "planned", sprint: 2 },
      { path: "/industries/retail-commerce", title: "Retail & Commerce", status: "planned", sprint: 2 },
      { path: "/industries/transport-logistics", title: "Transport & Logistics", status: "planned", sprint: 2 },
    ],
  },
  { path: "/our-work", title: "Our Work", status: "planned", sprint: 3 },
  { path: "/case-studies", title: "Case Studies", status: "planned", sprint: 3 },
  { path: "/products", title: "Products", status: "planned", sprint: 3 },
  { path: "/procurement", title: "Procurement", status: "planned", sprint: 4 },
  { path: "/our-approach", title: "Our Approach", status: "live", sprint: 2 },
  { path: "/partnerships", title: "Partnerships", status: "live", sprint: 2 },
  { path: "/insights", title: "Insights", status: "planned", sprint: 5 },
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
