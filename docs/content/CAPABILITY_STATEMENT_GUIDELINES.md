# Capability Statement Guidelines

How capability statements are prepared, approved and maintained (Sprint 4 §22–§24).

## Variants

Seven templates, each with suggested services, sectors and a draft positioning paragraph (all editable per statement):

| Template | Intended audience |
|---|---|
| Corporate Capability Statement | Procurement teams, institutional buyers, prospective clients |
| Public Sector Capability Statement | Public-sector buyers and local authorities |
| International Development Capability Statement | Development programmes, NGOs, international organisations |
| Software Engineering Capability Statement | Organisations commissioning bespoke software |
| Cloud and DevOps Capability Statement | Teams planning cloud adoption or improvement |
| Cybersecurity Capability Statement | Organisations seeking security reviews or hardening |
| Technology Partnership Profile | Prime contractors and technology partners |

## What goes in, and from where

| Section | Source | Rule |
|---|---|---|
| Company overview | Verified, public company description + the statement's positioning paragraph | Description is **required** |
| Corporate information | Verified, public company facts | Each fact appears only if verified |
| Core capabilities | Published services (title, summary, up to 5 capabilities; 3 when more than 4 services are included) | At least one service **required** |
| Sectors we serve | Published industry pages | Shown as a list of titles when more than 4 are selected; always with the note that a sector is not a claim of contracts |
| Delivery methodology | Written on the statement | Optional; omitted if empty |
| Approved engineering experience | **Published** portfolio projects only | Optional; omitted if none |
| Relevant technologies | Technologies of the included projects, otherwise of the included services | Optional |
| Security and quality approach | Written on the statement | Optional; never implies certification |
| Verified certifications | **Verified, current, company-held, public** credentials only | Optional; omitted if none |
| Procurement contact | Verified procurement or general email; telephone; website | Email **required** |

Anything selected that isn't approved (an unpublished project, an unverified credential) is left out of the PDF and listed as a **blocker**: the statement can't be approved until it is removed or approved.

## Workflow

1. **Create** from a template; adjust the content selections and the three written passages.
2. **Preview PDF** at any time. Drafts carry a "DRAFT: NOT APPROVED" watermark and a box listing what still blocks approval. Previews are never stored.
3. **Submit for approval.**
4. **Approve and generate** (capability approval permission): the platform freezes a snapshot of the exact data, renders the final PDF without a watermark, stores it as an immutable version (with checksums) in the Document Library, and records the approver.
5. **Publish to library** (capability publication permission) with the chosen visibility (public, on request or internal).
6. **Revise** to start a new version: the last approved PDF stays in use until the new one is approved and published, which supersedes it.
7. **Withdraw** stops distribution immediately and revokes every access link.

## Automatic protection

If anything a published statement relies on stops being approved (a company fact changes or is unpublished, a project is unpublished, a credential expires or loses verification, a service or industry page is unpublished), the statement is flagged **Needs review** and its PDF is **withdrawn from the library automatically**. The check runs after relevant changes and nightly. Re-approve to publish again.

## Visual standard

A4 portrait, the existing logo, navy and teal only (the logo is the only violet element), Inter for text and Manrope for headings (embedded subsets), fixed header and footer with page numbers, white background, no gradients, decorative images or certification icons. Typical length 2–4 pages; sections keep their heading with their first item.

## Accessibility of the PDF

Text is real, selectable and searchable; fonts are embedded; reading order follows the document order; the title is set in the document metadata. **Limitation:** Dompdf does not produce tagged PDFs, so the statements are **not PDF/UA conformant** and have not been validated as such. Offer an accessible alternative on request.
