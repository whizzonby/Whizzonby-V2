# Design System

Implementation: `apps/web/app/globals.css` (tokens and type scale) and `apps/web/components/**`.
Live reference: **`/dev/components`** (development and staging only; returns 404 in production builds).

![Component showcase](../screenshots/06-component-showcase.png)

## Principles

Editorial, not template. Clear hierarchy, generous whitespace, restrained borders, alternating section surfaces (white, warm white, navy). Cards are separated by a top rule rather than boxed with rounded corners and shadows. Motion is minimal and fully disabled under `prefers-reduced-motion`.

**Prohibited** (spec §19): gradients, glassmorphism, excessive rounding, floating shapes, neon or glow, heavy shadows, particle backgrounds, AI illustrations, fake dashboards, decorative badges, repetitive card grids, generic SaaS layouts.

## Tokens

### Colour and measured contrast

Checked by `pnpm check:contrast` (runs in CI). Text pairs need at least 4.5:1, UI boundaries and focus indicators at least 3:1.

| Token | Value | Pair | Ratio | Result |
|---|---|---|---|---|
| `--foreground` | `#202830` | on white / warm white | 14.92 / 13.64 | AA ✔ |
| `--primary` (navy) | `#10243A` | white text on navy | 15.72 | AA ✔ |
| blue (links, secondary) | `#235B80` | on white / on warm white | 7.29 / 6.67 | AA ✔ |
| teal (eyebrows) | `#176B60` | on white / on warm white | 6.35 / 5.80 | AA ✔ |
| light teal (eyebrows on navy) | `#8FD3C6` | on navy | 9.21 | AA ✔ |
| `--muted-foreground` | `#4B5663` | on white / on warm white | 7.47 / 6.83 | AA ✔ |
| muted on navy | `#B8C4D1` | on navy | 8.88 | AA ✔ |
| `--input` (control borders) | `#7B8794` | on white / on warm white | 3.66 / 3.35 | 1.4.11 ✔ |
| `--ring` focus (light) | `#235B80` | on white | 7.29 | 2.4.11 ✔ |
| `--ring` focus (dark) | `#F2C14E` | on navy | 9.37 | 2.4.11 ✔ |
| success | `#146152` on `#E7F3F0` | | 6.46 | AA ✔ |
| warning | `#7A4B00` on `#FDF3DC` | | 6.72 | AA ✔ |
| error | `#B3261E` on white / on `#FCEBEA` | | 6.54 / 5.67 | AA ✔ |
| info | `#1D4E6E` on `#E8F0F6` | | 7.70 | AA ✔ |
| disabled | `#6B7580` on `#EEF0F2` | | 4.10 | exempt (1.4.3) |
| `--border` (decorative dividers) | `#DDE1E5` | | n/a | decorative only |
| `--wz-violet` (Sprint 2) | `#7C4DFF` | accent rule on white / warm white | 4.81 / 4.40 | 1.4.11 ✔ (non-text only) |
| `--wz-violet-ink` (Sprint 2) | `#5B2EE0` | small accent text on white / warm white | 7.21 / 6.59 | AA ✔ |
| `--wz-violet-light` (Sprint 2) | `#B9A2FF` | accent text on navy | 7.24 | AA ✔ |

Dark surfaces (`.surface-dark`) re-map `--background`, `--foreground`, `--muted-foreground`, `--border` and `--ring` locally, so every component works on navy without variants.

### Typography scale (`type-*` utilities)

| Class | Font | Size (clamp, mobile → desktop) | Line height |
|---|---|---|---|
| `type-display` | Manrope 700 | 36 → 56 px | 1.08 |
| `type-h1` | Manrope 700 | 32 → 46 px | 1.12 |
| `type-h2` | Manrope 700 | 26 → 36 px | 1.18 |
| `type-h3` | Manrope 600 | 21 → 26 px | 1.25 |
| `type-h4` / `h5` / `h6` | Manrope 600 | 20 / 17 / 15 px | 1.3–1.4 |
| `type-lead` | Inter | 18 → 21 px | 1.6 |
| `type-body` | Inter | 16 px | 1.65 |
| `type-small` | Inter | 14 px | 1.55 |
| `type-caption` | Inter, muted | 13 px | 1.5 |
| `type-label` | Inter 600 | 14 px | 1.4 |
| `type-eyebrow` | Manrope 700, uppercase, 0.08em | 13 px | 1.4 |
| `type-nav` / `type-button` | Inter 500 / 600 | 15 px | — |

The display size tops out at 56 px, deliberately modest (spec: avoid oversized startup headings). The reading measure is `--container-prose` (42rem ≈ 70ch).

### Spacing, radius, layout

- Container: `max-w 76rem`, gutters 20 / 32 / 40 px.
- Section rhythm: compact 40–56 px, default 64–96 px, spacious 80–128 px.
- Radius: 2 / 4 / 6 / 8 px (buttons and inputs use 4 px).
- Touch targets: at least 44 px for all primary controls (`h-11`).

## Components

| Group | Components | Location |
|---|---|---|
| Layout | `Container`, `Section` (surface white/warm/navy), `Stack`, `Grid`, `SectionHeading`, `Divider`, `PageWrapper` | `components/layout` |
| Navigation | `SiteHeader`, `DesktopNav` (Radix NavigationMenu + mega-menu panel), `MobileNav` (Radix Dialog sheet + accordion), `Breadcrumbs` (+ JSON-LD), `SiteFooter`, `SkipLink`, `NavLink` | `components/navigation` |
| Interactive | `Button` (primary, secondary, outline, inverse, ghost, destructive, link; sizes sm/md/lg/icon), text link, Dropdown, Accordion, Tabs (underline), Dialog, Tooltip | `components/ui` (shadcn on Radix, restyled) |
| Content | `ServiceCard`, `CaseStudyCard` (classification mandatory), `IndustryCard`, `ArticleCard`, `ImageTextSection`, `CtaSection`, `DocumentCard` (won't render `internal`), `TechnologyLabel`, `EmptyState` | `components/content` |
| Forms | `TextField`, `EmailField`, `TextAreaField`, `SelectField`, `CheckboxField`, `RadioField`, `FileField` (foundation), `ValidationMessage`, `SubmitButton` (loading) | `components/forms` |
| System | `Message` (success, warning, error, info with live-region roles), `StatusIndicator` (text + colour), `LoadingSkeleton`, `ErrorBoundary`, notification system (`Toaster`), `not-found`, `error`, `global-error` | `components/system`, `app/` |

| Editorial (Sprint 2) | `Eyebrow`, `AccentRule`, `Photograph` (next/image, focal point, LCP preload), `PageHero`, `DirectoryList` (numbered service rows), `StageTimeline`, `SplitFeature`, `PrincipleList`, `RuleList`, `ConversionBand`, `Prose`, `FaqList` | `components/editorial` |
| CMS (Sprint 2) | `SectionRenderer`: renders the eight typed page sections (hero, rich text, image and text, feature list, service overview, process steps, FAQ, CTA) | `components/cms` |

| Portfolio (Sprint 3) | `ProjectFeature` (large alternating editorial feature), `ProjectRow` (ruled directory row), `StatusLabel` (icon + text), `ClassificationEyebrow`, `TechnologyList`, `FactsList`, `PortfolioPicture`, `PortfolioFilters` (GET form), `Gallery` (accessible lightbox), `DiagramFigure`, `PreviewBanner`; page bodies `ProjectView`, `CaseStudyView`, `ProductView` | `components/portfolio` |

| Procurement (Sprint 4) | `ProcurementNav` (in-page section navigation, only sections with content), `FactTable` (captioned key–value table; rows without a value are dropped), `DocumentRow` (ruled directory row: title, description, category, version, dates, type, size, access label and action), `CentreLink`, `ExternalLink` (official verification links, `rel="noopener noreferrer"`), `VerificationNote`; form parts `Field`, `ErrorSummary`, `PrivacyAcknowledgement`, `AntiSpam`, `useFormBehaviour` | `components/procurement` |

### Sprint 4 patterns

- **Institutional, not promotional:** procurement pages use structured tables and ruled directories rather than card grids, with no counters, badges or logos. Facts appear only when verified; missing facts are omitted, never shown as "pending".
- **Access in text and icon:** every document states "Public download" (download icon) or "Available on request" (lock icon). Colour is never the only signal.
- **No misleading download buttons:** restricted documents link to the request form; only Public documents get a download action, and only when an approved version exists.
- **Basis labels on compliance statements:** each statement names its basis, so a policy is never read as a certification.
- **Forms:** the enquiry and request forms share the Sprint 2 behaviour (server action, error summary that takes focus, inline errors via `aria-describedby`, confirmation with a reference) through shared `form-parts`.
- **Secure access page:** a plain document summary, the masked recipient for verification, and a reminder that the link is personal. No marketing chrome.
- **Capability statement PDFs** follow the same identity: navy headings and teal accent rules (owner decision: the logo stays the only violet element, overriding spec §23's "restrained violet accents"), Inter (embedded), A4 with a running header and footer and page numbers, a draft watermark on unapproved versions, no cover page or gradients. See [../content/CAPABILITY_STATEMENT_GUIDELINES.md](../content/CAPABILITY_STATEMENT_GUIDELINES.md).

### Sprint 3 patterns

- **Status is never colour-only:** every implementation status has its own icon shape plus text, with a screen-reader prefix.
- **No placeholders in public:** a project without an approved image gets a full-width typographic layout, not a grey box. Empty sections and pages don't render.
- **Editorial, not a card grid:** featured work alternates image side at large size; the directory is ruled rows with metadata.
- **Filters are a plain GET form:** works without JavaScript, shareable URLs, native controls; filters that couldn't narrow the list are hidden.
- **Gallery:** real buttons, visible captions, Radix dialog (focus trap, Escape, focus return), Previous/Next plus arrow keys with a live position.
- **Diagrams:** `<img>` with a title, version and an expandable text description linked via `aria-describedby`.
- **Previews:** a high-contrast banner on every draft preview.

### Sprint 2 patterns

- **Editorial over templated:** service lists are ruled, numbered directory rows, not three-column card grids; process is a timeline. Service pages use three compositions (split, full-bleed band, editorial sidebar) so the seven pages don't look identical.
- **Violet is an accent, never a surface:** rules, markers and eyebrow text only. `text-accent-ink` switches shade automatically on navy.
- **Only the hero image is preloaded** (`preload` + `fetchPriority="high"`); the logo loads eagerly without a preload so it never competes with the LCP image.
- **Buttons wrap** (`whitespace-normal`, `min-h-12`) rather than overflow at 320 px.
- **Enquiry form:** works without JavaScript (server action), an error summary that takes focus and links to each field, inline messages tied with `aria-describedby`, and a confirmation that shows the reference.

### Design decisions worth knowing

- **Cards that would link to unfinished pages render as plain content** (`href` optional). The site never links to a route that isn't live.
- **`CaseStudyCard` requires a `classification`**, so an internal product can never be presented as client work.
- **`DocumentCard` refuses `visibility="internal"`**, so internal documents cannot be rendered publicly by mistake.
- **Default shadcn styles were replaced**, not just themed. For example, the default Tabs used 60%-opacity inactive text, which failed contrast (3.97:1, caught by axe). They are now underline tabs at 6.8:1 or better.
- **Admin (Filament)** uses explicit brand palettes (shade 600 = `#235B80` exactly), a local initials avatar (no ui-avatars.com call) and the existing logo.

## Administration patterns (Sprint 5)

The admin panel uses Filament 5's components with the platform's navy primary and teal accent. The logo is the only violet element. Page-level structure is in [ADMIN_INFORMATION_ARCHITECTURE.md](ADMIN_INFORMATION_ARCHITECTURE.md).

- **Status badges** always carry text; colour is secondary. The status enums hold one mapping: success (won, active, approved, accepted, executed, cleared), warning (in review, quarantined, negotiation, due soon), danger (lost, overdue, rejected, terminated), info (submitted, discovery), gray (draft, archived, on hold).
- **Money** is shown as `GBP 1,234.56` (ISO code, never a symbol alone), right-aligned, one line per currency, and only to users with financial access. Estimates and probabilities are labelled "estimate" and "assumed".
- **Dates** use UK format (`31 Dec 2026`). Times with a timezone show its name (`09:00 (Europe/London)`). Overdue dates are red **and** labelled "Overdue".
- **Workflow modals** ask only for what the step needs, explain consequences in one sentence ("Approval freezes this content into an immutable version"), and use red only for destructive or negative outcomes.
- **Empty states** say what the list is for and what creates records ("Approved proposal PDFs are filed here automatically").
- **Custom pages** (dashboard values, Kanban, calendar, reports, preferences) are plain Blade with Filament section and button components. Data tables use `<caption>`, `scope` headers and visually hidden labels for icon-only controls.
- **Commercial PDFs** share `resources/views/pdf/partials/styles.blade.php` with the capability statements: A4, 18 mm margins, Inter and Manrope embedded, a running header (logo, reference, title truncated to 70 characters, version) and footer (legal name, website, "Commercial in confidence", "Page n of N"). Headings stay with the text that follows (`page-break-after: avoid`). Draft previews carry a diagonal "DRAFT: NOT FOR RELEASE" watermark and a banner. The contact panel is two compact lines, so it never strands on its own page.

## Sprint 6 components

- **Insights** (`components/insights`): article meta line, list item and grid, related-insights band, table of contents, article body renderer (heading, paragraph, list, focusable scrollable table with caption, code block with language label, quotation, image with caption, note/warning/limitation callouts, internal CTA), references list, pager.
- **Newsletter sign-up** (`components/marketing/newsletter-signup`): unticked consent box, honeypot, focus moved to the result, compact variant for article footers.
- **Consent banner** (`components/consent`): non-modal bottom region, equal Accept/Reject buttons, per-category settings, reopened by "Cookie settings" in the footer.
- Colours stay navy, teal and warm neutrals; the generated sharing image uses navy and teal only. Violet remains the logo's colour.
