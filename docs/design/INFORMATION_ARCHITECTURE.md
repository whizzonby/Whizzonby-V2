# Information Architecture

Source of truth: `apps/web/lib/routes.ts` (each route has a `status`: `planned`, `preview` or `live`, plus its owning sprint).
**Exposure rule:** only `live` routes may appear in navigation or the sitemap. Navigation itself is managed in the CMS and only shows published pages and safe URLs. **In Sprint 1, no route is live.**

| Path | Title | Status | Sprint |
|---|---|---|---|
| `/` | Home | **preview** (noindex, development banner) | 2 |
| `/about` | About | planned | 2 |
| `/services` | Services | planned | 2 |
| `/services/software-engineering` | Software Engineering | planned | 2 |
| `/services/mobile-app-development` | Mobile App Development | planned | 2 |
| `/services/cloud-devops` | Cloud & DevOps | planned | 2 |
| `/services/cybersecurity` | Cybersecurity | planned | 2 |
| `/services/ai-data` | AI & Data | planned | 2 |
| `/services/digital-transformation` | Digital Transformation | planned | 2 |
| `/services/managed-services` | Managed Services | planned | 2 |
| `/industries` | Industries | planned | 2 |
| `/industries/government-public-sector` | Government & Public Sector | planned | 2 |
| `/industries/international-development` | International Development | planned | 2 |
| `/industries/financial-services` | Financial Services | planned | 2 |
| `/industries/education` | Education | planned | 2 |
| `/industries/healthcare` | Healthcare | planned | 2 |
| `/industries/retail-commerce` | Retail & Commerce | planned | 2 |
| `/industries/transport-logistics` | Transport & Logistics | planned | 2 |
| `/our-work` | Our Work | planned | 3 |
| `/case-studies` | Case Studies | planned | 3 |
| `/products` | Products | planned | 3 |
| `/procurement` | Procurement | planned | 4 |
| `/partnerships` | Partnerships | planned | 4 |
| `/insights` | Insights | planned | 5 |
| `/contact` | Contact | planned | 2 |
| `/privacy` | Privacy Notice | planned | 2 (needs legal review) |
| `/cookies` | Cookie Policy | planned | 2 (needs legal review) |
| `/terms` | Terms of Use | planned | 2 (needs legal review) |
| `/accessibility` | Accessibility Statement | planned | 2 |

Utility routes: `/dev/components` (development and staging only), `/robots.txt`, `/sitemap.xml` (empty until routes go live).

## Future homepage structure (Sprint 2)

1. Corporate navigation · 2. Editorial hero · 3. Capability introduction · 4. Core services · 5. Featured engineering projects · 6. Industries · 7. Procurement and supplier capabilities · 8. Delivery methodology · 9. Insights · 10. Partnership invitation · 11. Project enquiry CTA · 12. Footer.
The design system already supplies the building blocks: `Section` surfaces, `SectionHeading`, `ServiceCard`, `CaseStudyCard`, `IndustryCard`, `ArticleCard`, `ImageTextSection`, `CtaSection` and `DocumentCard`.

## Existing site routes: preservation and redirects

The live site (a Laravel "Digital Agency & Creative Portfolio" template, Apache) currently serves the routes below. **Nothing has been changed on the live site.** When the new site launches, the following 301s are recommended (to be implemented in the SEO redirects module):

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
