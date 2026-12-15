# Legacy Redirect Map

**Status: prepared, NOT active.** No redirects are configured on the live site or in the new platform in Sprint 2 (§29). Activate at launch through the SEO redirects module (planned) or as Next.js `redirects()` entries, after the owner confirms each row marked *confirm*.

Source: public route inventory of the existing whizzonby.com, taken on 14 Dec 2026 (see `SPRINT_1_REPORT.md`, existing system assessment).

| Legacy URL | Target | Code | Notes |
|---|---|---|---|
| `/` | `/` | — | Same |
| `/about` | `/about` | — | Same path |
| `/services` | `/services` | — | Same path |
| `/services/cyber-security-and-digital-resilience` | `/services/cybersecurity` | 301 | Equivalent service |
| `/services/systems-and-decision-assessment` | `/services/digital-transformation` | 301 | *Confirm*: closest equivalent |
| `/services/simulation-and-predictive-modeling` | `/services/ai-data` | 301 | *Confirm*: closest equivalent |
| `/services/performance-analysis-system` | `/services/ai-data` | 301 | *Confirm*: sport analytics offering; decide whether it continues |
| `/services/smart-scouting-solutions` | `/services` | 301 | *Confirm*: no direct equivalent |
| `/contact` | `/contact` | — | Same path |
| `/blog` | `/insights` | 302, then 301 when Insights launches | Insights is planned for Sprint 6; until then point to `/` |
| `/blog/{slug}` | `/insights/{slug}` | 301 | Only for posts migrated after review; others 410 |
| `/blog?category=…`, `/blog?tag=…`, `/blog?author=…` | `/insights` | 301 | Query-string archives collapse to the listing |
| `/privacy-policy` | `/privacy` | 301 | Target only once the notice is approved and published |
| `/terms-of-service`, `/terms-and-conditions` | `/terms` | 301 | As above |
| `/login`, `/register`, `/forgot-password` | — | 410 Gone | Public registration is retired; staff use `/admin` |
| `/blog-grid-2-col-light.html` | `/` | 301 | Template leftover |

**Implementation notes**
- Preserve query strings only where they carry meaning (none of the above).
- Avoid redirect chains: each legacy URL goes straight to its final target.
- After launch, monitor 404s for two to four weeks and add rows for any legacy URLs that are still requested.
