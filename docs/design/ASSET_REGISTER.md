# Asset Register

Every image, illustration, font or video used on the public site **must** be listed here *before* it is published.
From Sprint 3 the `media_assets` table stores the same fields (`source_url`, `creator`, `licence`, `licence_url`, `alt_text`) and becomes the system of record. This file remains the register for build-time assets.

| ID | Asset | Location in repo | Source | Creator / owner | Licence | Intended use | Alternative text |
|---|---|---|---|---|---|---|---|
| A-001 | Logo, dark wordmark (PNG 414×100) | `brand-assets/source/whizzonby-logo-dark-text.png` (copies in `apps/web/public/brand/`, `apps/backend/public/images/brand/`) | Downloaded 14 Dec 2026 from `https://whizzonby.com/uploads/website/2026-01-10-2Ca5opYT.png` | Whizzonby (company-owned) | Company trademark/brand asset. Internal use. | Header (light surfaces), admin panel, Organization JSON-LD logo | "Whizzonby" (in links: "Whizzonby, home") |
| A-002 | Logo, light wordmark (PNG 414×100) | `brand-assets/source/whizzonby-logo-light-text.png` (copies as above) | Downloaded 14 Dec 2026 from `https://whizzonby.com/uploads/website/2026-01-10-H4484K4G.png` | Whizzonby (company-owned) | Company trademark/brand asset. Internal use. | Footer (navy), admin dark mode | "Whizzonby" |
| F-001 | Manrope (600, 700) | Downloaded at build by `next/font/google`, served from our origin | fonts.google.com/specimen/Manrope | Mikhail Sharanda | SIL Open Font License 1.1 | Headings | n/a |
| F-002 | Inter (variable) | Downloaded at build by `next/font/google`, served from our origin | fonts.google.com/specimen/Inter | Rasmus Andersson | SIL Open Font License 1.1 | Body and UI | n/a |
| F-003 | Inter (bundled with Filament) | `apps/backend/public/fonts/filament/...` | Filament package | Rasmus Andersson | SIL Open Font License 1.1 | Admin panel only | n/a |
| I-001 | Lucide icons | npm `lucide-react` | lucide.dev | Lucide contributors | ISC | UI icons (decorative icons are `aria-hidden`) | n/a |

**Photography: none in Sprint 1.** Photography is selected in Sprint 2 with each licence checked first (see [BRAND_GUIDELINES.md](BRAND_GUIDELINES.md#photography-sprint-2-onwards)).

**Not carried over from the existing site** (unverified, so excluded under the credibility rules): partner and client logos (FIFA, UEFA, CAF, The FA, EFL), testimonial portraits, hero images of unknown licence (`/uploads/web/*.jpg`).
