# Brand Guidelines (Sprint 1 foundation)

> Positioning and tagline below are **proposed** in the Sprint 1 specification. They are stored as *unverified* development data and are **not published** until an administrator verifies them in **Settings → Branding**.

## Identity

| Item | Value | Status |
|---|---|---|
| Trading name | Whizzonby | In use. Typeset as "Whizzonby" in running text. The logo wordmark reads "WhizzonBy". |
| Proposed positioning | Technology Consulting & Engineering | Proposed, configurable |
| Proposed tagline | Engineering Technology. Delivering Impact. | Proposed, configurable |
| Personality | Professional, technically credible, dependable, international, confident, approachable, modern, enterprise-oriented | Spec |

## Logo

The existing logo, downloaded from the live site on 14 Dec 2026, is used **unchanged**:

| File | Use |
|---|---|
| `brand-assets/source/whizzonby-logo-dark-text.png` (414×100) | Light backgrounds |
| `brand-assets/source/whizzonby-logo-light-text.png` (414×100) | Dark (navy) backgrounds |

- The mark is violet `#7C4DFF`, the wordmark black or white.
- **Decision (product owner, 14 Dec 2026):** keep the logo as-is; the UI uses the navy palette.
- **Sprint 2 refinement:** restrained violet accents that echo the mark (see *Brand Violet* below). The favicon is a crop of the mark, unaltered.
- **Recommendations for a future logo review:** supply an SVG master (the current PNGs are 100 px tall, which is soft on high-density screens and in print); confirm whether the "W" mark contains a gradient (the PNG analysis found a flat `#7C4DFF`); provide a single-colour version for monochrome use.
- Minimum height on screen: 28 px. Clear space: at least the height of the "W" mark on every side.
- Never recolour, stretch or add effects to the logo.

## Colour

| Name | Hex | Role |
|---|---|---|
| Deep Navy | `#10243A` | Primary brand colour, primary buttons, dark sections, footer |
| Corporate Blue | `#235B80` | Secondary buttons, links, focus ring on light surfaces |
| Deep Teal | `#176B60` | Accent: eyebrows, success, numbered markers |
| Warm White | `#F5F5F0` | Alternate section background; text on navy |
| White | `#FFFFFF` | Main background |
| Charcoal | `#202830` | Primary text |

### Brand Violet (Sprint 2)

| Token | Hex | Use | Contrast |
|---|---|---|---|
| `--wz-violet` | `#7C4DFF` | **Decorative only:** accent rules, list markers, numbered stage markers, the active-nav underline. Never body text. | Not used for text |
| `--wz-violet-ink` | `#5B2EE0` | Small accent text (eyebrows) on white or warm white | ≥ 4.5:1 (checked by `scripts/check-contrast.mjs`) |
| `--wz-violet-light` | `#B9A2FF` | Accent text and rules on navy surfaces | 7.24:1 on navy |

`text-accent-ink` switches between the two automatically inside `.surface-dark`. Limit: violet should cover well under 5% of any screen. It is never used for buttons, large fills or backgrounds; primary actions stay navy.

Rules: **solid colours only, no gradients**, no neon or glow, no glassmorphism. Semantic tokens and measured contrast are in [DESIGN_SYSTEM.md](DESIGN_SYSTEM.md).

## Typography

| Family | Use | Weights | Licence |
|---|---|---|---|
| **Manrope** | Display and headings | 600, 700 | SIL Open Font License 1.1 |
| **Inter** | Body, UI, navigation, forms | variable | SIL Open Font License 1.1 |

Rationale: Manrope's geometric, slightly technical forms suit an engineering consultancy's headings without looking like a startup. Inter is a highly legible UI and body face with excellent hinting. IBM Plex Sans and Source Sans 3 were considered. Plex reads more "IBM", and two humanist sans families would lack heading contrast. Both families are self-hosted through `next/font` and served from our origin, never from Google at runtime.

## Photography (Sprint 2 onwards)

- Real, licensed photography only (Unsplash, Pexels, company-owned, approved commercial). Every image goes in [ASSET_REGISTER.md](ASSET_REGISTER.md) (build-time) or the media library (uploaded) before use. Sprint 2 uses 13 Unsplash photographs.
- Subjects: engineers at work, collaborative teams, consultations, infrastructure, real workplaces.
- Stock photography must never be captioned or implied to show Whizzonby staff or offices.
- Prohibited: AI-generated corporate imagery, robots, holograms, glowing globes, abstract "tech" illustrations.
- Self-host optimised copies. Never hotlink (`next.config.ts` `images.remotePatterns` is empty on purpose).

## Voice

British English throughout (organisation, modernise, licence as a noun). Plain, specific and evidence-led. No superlatives without evidence, no invented numbers.
