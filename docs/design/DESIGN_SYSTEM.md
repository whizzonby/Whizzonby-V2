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

### Design decisions worth knowing

- **Cards that would link to unfinished pages render as plain content** (`href` optional). The site never links to a route that isn't live.
- **`CaseStudyCard` requires a `classification`**, so an internal product can never be presented as client work.
- **`DocumentCard` refuses `visibility="internal"`**, so internal documents cannot be rendered publicly by mistake.
- **Default shadcn styles were replaced**, not just themed. For example, the default Tabs used 60%-opacity inactive text, which failed contrast (3.97:1, caught by axe). They are now underline tabs at 6.8:1 or better.
- **Admin (Filament)** uses explicit brand palettes (shade 600 = `#235B80` exactly), a local initials avatar (no ui-avatars.com call) and the existing logo.
