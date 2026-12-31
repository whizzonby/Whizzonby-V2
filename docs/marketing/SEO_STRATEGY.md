# SEO Strategy

**Status:** Proposed (Sprint 6). No rankings, traffic or search volumes are claimed. Measurement starts when Google Search Console and Bing Webmaster Tools are verified after launch (owner actions).

## Principles

- Write for a real reader with a real question; search visibility follows usefulness.
- One page per intent. Service pages answer "can you do X for us?"; articles answer "how should we approach X?"; campaign pages serve a specific audience and are usually **noindex** so they don't compete with service pages.
- Accurate technical SEO over tricks: real HTTP statuses (ADR-046), clean canonicals, a sitemap of published, indexable pages only, structured data that is true of the page.
- No keyword stuffing, doorway pages, thin tag pages or automatically generated content.

## Site structure

| Section | Purpose | Indexing |
|---|---|---|
| `/services/*` | Commercial intent per capability | Indexed |
| `/industries/*` | Sector context | Indexed when published |
| `/our-work`, `/case-studies/*`, `/products/*` | Evidence | Indexed when published and approved |
| `/insights`, `/insights/*` | Informational intent; topical authority | Indexed when live |
| `/insights/topics/*` | Hubs | Indexed only with at least 3 live articles (configurable) |
| `/insights/authors/*` | Author profiles | Indexed only with at least 2 live articles |
| `/procurement/*` | Buyer due diligence | Indexed (except utility pages) |
| `/campaigns/*` | Specific audiences | Noindex unless marked indexable |
| Paginated and filtered listings | Navigation | `noindex, follow` |
| Previews, secure links, newsletter token pages | Private | `noindex, nofollow`, no-store |

## Internal linking

Articles link to the most relevant service and case study, and service, industry, case study and procurement pages show related articles (selected by editors, not guessed). The SEO centre reports broken internal links.

## Technical checklist (built in Sprint 6)

- Real 404, 410 and redirect statuses before rendering (route manifest).
- Redirect manager with loop, chain and conflict checks; legacy redirects inactive until reviewed.
- Per-record title, description, canonical, robots, sitemap inclusion, sharing title, description and image, and a content review date.
- Structured data: Organization (verified facts only), WebSite, BreadcrumbList, Service, FAQPage where FAQs exist, Article/BlogPosting for articles, Person or Organization for authors.
- Sitemap: published, indexable records only; noindex or excluded records removed centrally.
- Generated sharing images for articles and campaign pages without their own.
- SEO overview with issue list (no invented score).

## Measurement after launch

Search Console (impressions, clicks, queries, indexing) and Bing Webmaster Tools are the sources of truth for search performance; these figures are not stored in the platform in Sprint 6. Core Web Vitals come from Search Console's field data once traffic exists.
