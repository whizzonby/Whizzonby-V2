# Design Research (Sprint 2)

**Date:** 14 December 2026. **Method:** public homepages, one services page and one case-study page per site, fetched and reviewed for structure (navigation, storytelling order, service and case-study presentation, conversion paths, imagery, footer). No text, layouts, illustrations or logos were copied; only general principles were taken.

## Availability and ownership changes (limitations)

| Reference | Status on 14 Dec 2026 | Analysed |
|---|---|---|
| thoughtworks.com | Reachable, unchanged | Homepage, legacy-modernisation service, a client story. The extract did not include navigation or footer. |
| bjss.com | **301 redirect to cgi.com/uk**: the brand now resolves to CGI UK | CGI UK used as a proxy for navigation and footer only. BJSS's own pages could not be analysed. |
| endava.com | Reachable, unchanged | Homepage, capabilities, case studies, one case study |
| softwire.com | Reachable, unchanged | Homepage, one service page, one case study |
| version1.com | Reachable, unchanged | Homepage, services, one case study |
| capgemini.com | Reachable, unchanged | Homepage, services, one client story |
| kinandcarta.com | **301 redirect to valtech.com**: the brand now resolves to Valtech | Valtech homepage used as a proxy. Kin + Carta's own site could not be analysed. |

## Observations

| Area | What the references do |
|---|---|
| Navigation | Five to seven top-level items (Services, Industries, Insights, About, Careers) plus a distinct "Contact" button. Large portfolios use mega menus with a short description per entry and a featured item. On mobile they use drill-down menus. |
| Homepage story | Outcome-led hero with one primary CTA → capabilities → proof (client work or outcomes) → industries → insights → careers → closing contact band. |
| Services | Image or icon cards with one line each and "Learn more". Deep service pages use "you should talk to us if…" problem lists, capability lists and related case studies. |
| Case studies | One consistent template: a sector tag and title on the card; on the detail page a short meta block, then Challenge, Approach and Outcome, often with a pull quote. |
| Conversion | A short CTA vocabulary repeated consistently ("Get in touch", "Contact us", "Learn more"), plus a closing contact band at the end of most pages. |
| Imagery | Photography for people and client work; abstract art mostly for AI topics. Little or no illustration on the more conservative consultancies. |
| Footer | Works as a sitemap: grouped link columns, a separate legal and policy row, social links, and a copyright line. Offices are linked rather than listed. |
| Credibility signals | Client logos, metrics, partner and certification badges. **Whizzonby cannot use these yet** (none are verified), so credibility has to come from clarity, specificity and transparency instead. |

## Principles adopted for Whizzonby (original implementation)

1. **One idea per section, one primary action.** Each section has a single heading and at most two actions (see `ConversionBand`).
2. **Two entry axes:** services and sectors. Sectors are phrased as *designed for*, not past experience, because no engagements are verified.
3. **Directory rows instead of card grids** for services. A numbered, ruled list (`DirectoryList`) avoids the repetitive three-column card pattern the brief prohibits.
4. **Process as a timeline**, not six identical icon cards (`StageTimeline`).
5. **Editorial hero:** a left-aligned headline of modest size beside a substantial photograph. Not viewport-filling.
6. **Proof without fabrication:** no logo walls, metrics or testimonials. Instead, explicit engineering principles, an honest delivery methodology and plain statements of limits (e.g. accredited penetration testing is referred to specialists).
7. **Mega menu with descriptions** for Services; simpler dropdown for Company; a persistent "Contact us" button.
8. **Footer as sitemap**, with legal links that appear only once the notices are approved.
9. **Restrained colour:** navy and warm white carry the layout; Brand Violet appears only as short accent rules, markers and eyebrow text (see [BRAND_GUIDELINES.md](BRAND_GUIDELINES.md)).
10. **Varied composition across service pages** (split, full-bleed band and editorial sidebar) within one design system.

## Deliberately not adopted

Region and language switchers (no multi-region operations), careers sections (no verified hiring), news feeds (no approved articles yet; the Insights section is omitted until Sprint 6), partner and certification badges (none verified), and illustration-led AI imagery (prohibited by the brief).
