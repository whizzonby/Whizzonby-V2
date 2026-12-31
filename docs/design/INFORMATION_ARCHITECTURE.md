# Information Architecture

Source of truth: `apps/web/lib/routes.ts`. Each route has a `status` (`live`, `cms`, `preview`, `planned`) and its owning sprint.
**Exposure rule:** only `live` routes, and `cms` routes whose page is published, appear in navigation and the sitemap. Navigation is managed in the CMS, links to services by ID, and hides anything unpublished.

## Sprint 2 status

| Path | Title | Status | Sprint |
|---|---|---|---|
| `/` | Home | **live** | 2 |
| `/about` | About | **live** | 2 |
| `/services` | Services | **live** | 2 |
| `/services/software-engineering` | Software Engineering | **live** | 2 |
| `/services/mobile-app-development` | Mobile App Development | **live** | 2 |
| `/services/cloud-devops` | Cloud & DevOps | **live** | 2 |
| `/services/cybersecurity` | Cybersecurity | **live** | 2 |
| `/services/ai-data` | AI & Data | **live** | 2 |
| `/services/digital-transformation` | Digital Transformation | **live** | 2 |
| `/services/managed-services` | Managed Services | **live** | 2 |
| `/our-approach` | Our Approach | **live** | 2 |
| `/partnerships` | Partnerships | **live** | 2 |
| `/contact` | Contact | **live** | 2 |
| `/privacy` | Privacy Notice | cms (draft; legal review) | 2 |
| `/cookies` | Cookie Policy | cms (draft; legal review) | 2 |
| `/terms` | Terms of Use | cms (draft; legal review) | 2 |
| `/accessibility` | Accessibility Statement | cms (draft) | 2 |
| `/industries + 7 sector pages` | Industries | planned | 3 |
| `/our-work, /case-studies` | Our Work / Case Studies | planned | 3 |
| `/products` | Products | planned | 3 |
| `/procurement` | Procurement | content (Sprint 4, see below) | 4 |
| `/insights` | Insights | planned | 5 |

Utility routes: `/dev/components` (development and staging only), `/robots.txt`, `/sitemap.xml` (13 coded live URLs plus published CMS pages), `/.well-known/security.txt` (404 until a verified, public security contact exists), `/media/*` (public media library files, served by Laravel), `/api/revalidate` (internal webhook).

**Industries** was moved from Sprint 2 to Sprint 3. Sector pages would need sector-specific evidence that doesn't exist yet; the homepage and About instead describe sectors as audiences ("designed for").

## Header navigation (seeded, editable)

Services (mega menu: the 7 services with descriptions, plus "All services") · Company (About, Our Approach, Partnerships) · **Contact us** (button style). Hidden until their sprints: Industries, Our Work, Procurement, Insights.

## Homepage structure (as built; numbering follows spec §12)

1. Hero (headline, two actions, photograph) · 2. Corporate introduction · 3. Core capabilities (seven numbered service rows) · 5. Industries (as target audiences, "designed for") · 6. Delivery methodology (stage timeline) · 7. Security and engineering quality · 8. Procurement and partnerships · 10. Final conversion band · 11. Footer.
**Omitted until there is approved content:** §4 Engineering experience (no verified projects; Sprint 3) and §9 Insights (no approved articles; Sprint 5). Showing them empty or with placeholder projects would break the no-fabrication rule.

## Existing site routes: preservation and redirects

The live site (a Laravel "Digital Agency & Creative Portfolio" template, Apache) currently serves the routes below. **Nothing has been changed on the live site.** When the new site launches, the redirects in [../deployment/LEGACY_REDIRECT_MAP.md](../deployment/LEGACY_REDIRECT_MAP.md) apply (that file supersedes this summary):

| Existing URL | Recommended target |
|---|---|
| `/about` | `/about` (same) |
| `/services` | `/services` |
| `/services/performance-analysis-system` | `/services` (or a new page if the offering continues; needs confirmation) |
| `/services/systems-and-decision-assessment` | `/services/digital-transformation` (needs confirmation) |
| `/services/smart-scouting-solutions` | `/services` (needs confirmation) |
| `/services/simulation-and-predictive-modeling` | `/services/ai-data` (needs confirmation) |
| `/services/cyber-security-and-digital-resilience` | `/services/cybersecurity` |
| `/blog`, `/blog/{slug}` | `/insights`, `/insights/{slug}` (migrate posts that are verified and still relevant) |
| `/contact` | `/contact` |
| `/privacy-policy` | `/privacy` |
| `/terms-of-service`, `/terms-and-conditions` | `/terms` |
| `/login`, `/register`, `/forgot-password` | **retire** (410). The new admin is `/admin`, and public registration is not offered. |
| `/blog-grid-2-col-light.html` | **retire** (template leftover) |

## Sprint 3 status

| Path | Status | Behaviour |
|---|---|---|
| `/industries`, `/industries/{7 sectors}` | **content** (published) | Capability-oriented sector pages; related projects appear when published |
| `/our-work` | **content** (empty: 404) | Featured editorial layouts, filterable directory (service, industry, type, technology, status, search). Filtered URLs: `noindex, follow`, canonical `/our-work` |
| `/our-work/{slug}` | content | Project overview; **308 to the case study** when one is published |
| `/case-studies`, `/case-studies/{slug}` | content (empty: 404) | 15-section technical template; canonical page for the work |
| `/products`, `/products/{slug}` | content (empty: 404) | What a product does; verified links only |
| `/preview/{token}` | utility | Draft previews: `noindex`, `no-store`, robots Disallow |
| `/contact?service=&project=&case_study=&product=&industry=` | live | Context shown on the form, validated server-side |

`content` routes are dropped from navigation and the sitemap while they have nothing published (Our Work, Case Studies and Products are hidden today, because every portfolio candidate is still a private draft).

**Header:** Services (mega menu) · Industries (7) · Our Work (Our work, Case studies, Products; appears automatically once something is published) · Company · Contact us.
**Homepage §4 "Technology in practice"**: up to three featured published projects; not rendered while none exist.

## Sprint 4 status: procurement centre

| Path | Status | Behaviour |
|---|---|---|
| `/procurement` | **content** (always available) | Landing: editorial hero, introduction, core capabilities, supplier information, target sectors, approved experience (only when published), capability statement (only when an approved one is published), compliance, tender collaboration, enquiry CTA. Sections without approved content are left out |
| `/procurement/supplier-profile` | content (404 until the legal name is verified and published) | Verified company facts from Company Settings, verified registrations, company credentials and disclosed insurance, procurement contact, official verification links |
| `/procurement/capabilities` | content | The seven services from a procurement angle: technical services, potential deliverables, engagement models, technologies, related industries, approved experience, link to the full service page |
| `/procurement/documents` | content (404 while the library is empty) | Server-rendered directory grouped by category with jump links (no client-side filtering). Public documents download; Available-on-Request documents link to the request form |
| `/procurement/documents/{slug}/download` | utility | Public documents only; `attachment`, `nosniff`, `noindex` |
| `/procurement/compliance` | content (404 until a statement, credential, registration or insurance record is approved) | Approved statements, each labelled with its basis (implemented control, internal commitment, approved policy, independent credential); verified credentials and insurance |
| `/procurement/tender-collaboration` | content | Collaboration models and how to start a discussion; no claims of existing partnerships or frameworks |
| `/procurement/enquiry` | content | Procurement enquiry form (no attachments) |
| `/procurement/document-request` | **preview** (utility) | Request form for a restricted document; never in navigation or the sitemap; robots Disallow |
| `/procurement/access/{token}` (+ `/download`) | utility | Secure access link: validated by `proxy.ts` before rendering (invalid links get a real 404), `private, no-store`, `noindex, noarchive`, `Referrer-Policy: no-referrer`, no social metadata, robots Disallow |

**Header:** Services · Industries · Company · **Procurement** (Procurement overview, Supplier profile, Corporate capabilities, Document library, Compliance & assurance, Tender collaboration, Procurement enquiry; sub-pages without content drop out automatically) · Contact us.
**Footer:** a Procurement link.
**Homepage §8** "Procurement and partnerships" links to the procurement centre and tender collaboration.
**Industry pages:** Government & Public Sector, International Development, Education, Healthcare and Financial Services carry a "Buying through a procurement process?" block linking to the centre.
**Sitemap:** procurement pages appear only while they have content. Utility, access and download routes, and request confirmations, are never listed.
**In-page navigation:** every procurement page carries `ProcurementNav`, listing only the sections that currently have content.

## Sprint 6 routes

| Route | Status | Notes |
|---|---|---|
| `/insights` | content | 404 until an article is live; paginated pages `noindex, follow` |
| `/insights/{slug}` | content | Live articles only |
| `/insights/topics/{slug}` | content | Indexed with ≥ 3 live articles |
| `/insights/authors/{slug}` | content | Verified authors with live articles; indexed with ≥ 2 |
| `/newsletter` | content | Exists once an article is live |
| `/newsletter/confirm`, `/preferences`, `/unsubscribe` | utility | `noindex`, no-store, no-referrer; actions need a button press |
| `/campaigns/{slug}` | content | Published landing pages; `noindex` unless marked indexable |
| `/api/og/{article|campaign}/{slug}` | utility | Generated sharing image for published records only |

The homepage, service, industry, case study and procurement pages show related Insights once articles are live. Cookie settings are a footer control, not a page (`/cookies` stays the CMS cookie policy).
