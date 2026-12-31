# Asset Register

Every image, illustration, font or video used on the public site **must** be listed here *before* it is published.
Since Sprint 2 the `media_assets` table (Admin → Media library) stores the same fields (`source_url`, `creator`, `licence`, `licence_url`, `alt_text`) and is the system of record for **uploaded** images. This file remains the register for build-time assets (code-referenced images, fonts, icons).

| ID | Asset | Location in repo | Source | Creator / owner | Licence | Intended use | Alternative text |
|---|---|---|---|---|---|---|---|
| A-001 | Logo, dark wordmark (PNG 414×100) | `brand-assets/source/whizzonby-logo-dark-text.png` (copies in `apps/web/public/brand/`, `apps/backend/public/images/brand/`) | Downloaded 14 Dec 2026 from `https://whizzonby.com/uploads/website/2026-01-10-2Ca5opYT.png` | Whizzonby (company-owned) | Company trademark/brand asset. Internal use. | Header (light surfaces), admin panel, Organization JSON-LD logo | "Whizzonby" (in links: "Whizzonby, home") |
| A-002 | Logo, light wordmark (PNG 414×100) | `brand-assets/source/whizzonby-logo-light-text.png` (copies as above) | Downloaded 14 Dec 2026 from `https://whizzonby.com/uploads/website/2026-01-10-H4484K4G.png` | Whizzonby (company-owned) | Company trademark/brand asset. Internal use. | Footer (navy), admin dark mode | "Whizzonby" |
| F-001 | Manrope (600, 700) | Downloaded at build by `next/font/google`, served from our origin | fonts.google.com/specimen/Manrope | Mikhail Sharanda | SIL Open Font License 1.1 | Headings | n/a |
| F-002 | Inter (variable) | Downloaded at build by `next/font/google`, served from our origin | fonts.google.com/specimen/Inter | Rasmus Andersson | SIL Open Font License 1.1 | Body and UI | n/a |
| F-003 | Inter (bundled with Filament) | `apps/backend/public/fonts/filament/...` | Filament package | Rasmus Andersson | SIL Open Font License 1.1 | Admin panel only | n/a |
| I-001 | Lucide icons | npm `lucide-react` | lucide.dev | Lucide contributors | ISC | UI icons (decorative icons are `aria-hidden`) | n/a |

| A-003 | Favicon and Apple touch icon (64×64, 180×180) | `apps/web/app/icon.png`, `apps/web/app/apple-icon.png` | Cropped from A-001 (the violet "W" mark only), 15 Dec 2026 | Whizzonby (company-owned) | Company brand asset | Browser tab and home-screen icon | n/a |

## Photography (Sprint 2)

All 13 are stock photographs under the **Unsplash License** (free commercial use, no attribution required; credits recorded anyway). Licence and "real photograph, not AI-generated" status were checked on each photo page on 14 Dec 2026, and each image was reviewed visually. Files are optimised local copies (no hotlinking); `next/image` serves resized AVIF/WebP. **None show Whizzonby staff, offices or clients**, and alt text never implies otherwise. One candidate was rejected during review.

| ID | File | Location | Source | Creator | Licence | Used via | Alternative text |
|---|---|---|---|---|---|---|---|
| P-001 | consultation-meeting.jpg (2000×1125) | `apps/web/public/images/photos/consultation-meeting.jpg` | https://unsplash.com/photos/Cnsh9WwhVCw | Vitaly Gariev | Unsplash License | Key `consultation` in `lib/images.ts` | "Colleagues in discussion around a meeting table in a bright office" |
| P-002 | code-on-screens.jpg (2000×1302) | `apps/web/public/images/photos/code-on-screens.jpg` | https://unsplash.com/photos/v-jFS1AsHXo | Jakub Żerdzicki | Unsplash License | Key `code` in `lib/images.ts` | "Source code displayed across computer monitors at a developer's desk" |
| P-003 | mobile-app-testing.jpg (1333×2000) | `apps/web/public/images/photos/mobile-app-testing.jpg` | https://unsplash.com/photos/v-FOvoL3onk | Fahim Muntashir | Unsplash License | Key `mobile` in `lib/images.ts` | "A person holding a smartphone in front of a laptop showing code" |
| P-004 | data-centre.jpg (1600×2000) | `apps/web/public/images/photos/data-centre.jpg` | https://unsplash.com/photos/fImCPTZ026U | Tony Marinescu | Unsplash License | Key `dataCentre` in `lib/images.ts` | "Rows of white server cabinets in a data centre" |
| P-005 | security-engineer.jpg (1126×2000) | `apps/web/public/images/photos/security-engineer.jpg` | https://unsplash.com/photos/Nm_hDwuVtcw | Esten Erbol | Unsplash License | Key `security` in `lib/images.ts` | "An engineer at a workstation with several monitors showing terminal output" |
| P-006 | data-analysis-discussion.jpg (2000×1125) | `apps/web/public/images/photos/data-analysis-discussion.jpg` | https://unsplash.com/photos/OZnnv0FCA6Y | Vitaly Gariev | Unsplash License | Key `dataAnalysis` in `lib/images.ts` | "Two colleagues reviewing charts on a laptop" |
| P-007 | transformation-workshop.jpg (2000×1125) | `apps/web/public/images/photos/transformation-workshop.jpg` | https://unsplash.com/photos/TSyD0nGc0Bs | Vitaly Gariev | Unsplash License | Key `transformation` in `lib/images.ts` | "A team arranging sticky notes on a glass wall during a workshop" |
| P-008 | infrastructure-engineer.jpg (1333×2000) | `apps/web/public/images/photos/infrastructure-engineer.jpg` | https://unsplash.com/photos/ufT32_VFS-I | Valentin Lacoste | Unsplash License | Key `infrastructure` in `lib/images.ts` | "An engineer working on server equipment in a rack" |
| P-009 | team-discussion.jpg (2000×1125) | `apps/web/public/images/photos/team-discussion.jpg` | https://unsplash.com/photos/5V6KbvRcnV8 | Vitaly Gariev | Unsplash License | Key `team` in `lib/images.ts` | "A group of professionals in conversation in a modern office" |
| P-010 | planning-workshop.jpg (2000×1125) | `apps/web/public/images/photos/planning-workshop.jpg` | https://unsplash.com/photos/euNzbqwIIUI | Vitaly Gariev | Unsplash License | Key `workshop` in `lib/images.ts` | "Colleagues reviewing ideas on sticky notes during a planning session" |
| P-011 | collaboration-session.jpg (1334×2000) | `apps/web/public/images/photos/collaboration-session.jpg` | https://unsplash.com/photos/T74mVg__F_k | Sable Flow | Unsplash License | Key `collaboration` in `lib/images.ts` | "A small team working together at a table with a presenter at a board" |
| P-012 | video-call-workspace.jpg (2000×1333) | `apps/web/public/images/photos/video-call-workspace.jpg` | https://unsplash.com/photos/eTgMFFzroGc | Compagnons | Unsplash License | Key `videoCall` in `lib/images.ts` | "A laptop showing a video call beside a houseplant" |
| P-013 | remote-collaboration.jpg (1125×2000) | `apps/web/public/images/photos/remote-collaboration.jpg` | https://unsplash.com/photos/s8KDEUHJErQ | Rodrigo Rodrigues | Unsplash License | Key `remote` in `lib/images.ts` | "A laptop screen showing a video conference with several participants" |

**Media library imports (database records, Sprint 2 development data):** `data-centre.jpg` and `consultation-meeting.jpg` were uploaded through Admin → Media library to verify the upload pipeline. Each record carries the same source, creator and Unsplash License metadata as P-001 and P-004.

**Licence notes:** the Unsplash License does not permit selling unmodified copies or compiling photos into a competing service; neither applies here. Recognisable people appear in some photos. Unsplash doesn't guarantee model releases, so these images must not be used in advertising that implies endorsement by the people shown.

**Not carried over from the existing site** (unverified, so excluded under the credibility rules): partner and client logos (FIFA, UEFA, CAF, The FA, EFL), testimonial portraits, hero images of unknown licence (`/uploads/web/*.jpg`).

## Sprint 3

- **No new photography.** Sector-specific photography was intended for the industry pages, but Unsplash now blocks automated access (a browser check), and it was not bypassed. Each industry page uses a licensed photograph already in this register (`industryPresentation` in `apps/web/lib/content/site.ts`), none implying a client. **Outstanding:** licensed sector photography, uploaded via the Media library and selected in each industry's *Hero image* field.
- **Development fixtures:** generated placeholder PNGs ("DEVELOPMENT FIXTURE: NOT A REAL SCREENSHOT") and a labelled SVG diagram, created by `php artisan portfolio:fixtures --images`, stored with `is_fixture = true`. Never publishable; not company assets.
- **Project screenshots, logos and diagrams:** none approved yet. When added, they are recorded in the media library with source, creator and licence, and published only through each project's approval.

## Sprint 6

No new photographs or third-party images. The generated sharing image (`/api/og/...`) is drawn in code with brand colours and the published title; it doesn't reproduce the logo. Article and author images, when added, come from the media library with alternative text and must not be stock photographs presented as real people.
