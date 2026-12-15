# Content Guidelines

For anyone writing or editing website copy: services, CMS pages and coded pages.

## Where content lives

| Content | Edit in | Notes |
|---|---|---|
| Service pages (7) | Admin → Website Management → **Services** | Title, summary, introduction, challenges, capabilities, deliverables, technologies, engagement models, FAQs, related services, image, SEO. Changes appear on the site within about a minute (immediately when frontend revalidation is configured). |
| Standard and legal pages | Admin → Website Management → **Pages** | Typed sections: hero, rich text, image and text, feature list, service overview, process steps, FAQ, CTA. No free-form HTML: text is sanitised. |
| Navigation | Admin → Website Management → **Navigation** | Link to a service, a page or a safe URL. Links to unpublished content are hidden automatically. |
| Images | Admin → Website Management → **Media library** | JPEG, PNG or WebP. Alt text, source and licence are required for public images. |
| Company facts | Admin → **Settings** | Only shown once verified **and** public; editing a value removes its verification. |
| Home, About, Our Approach, Partnerships, Contact | Source code: `apps/web/lib/content/site.ts` and page files | Editorial pages with bespoke layouts. Copy changes need a code change and review. |

## Rules (non-negotiable)

1. **Never invent facts.** No clients, contracts, awards, certifications, accreditations, testimonials, statistics, staff numbers, offices or partnerships unless verified and approved.
2. **Proposed versus verified.** Mission, vision, values, methodology and service descriptions are *proposed commitments and descriptions*, not claims of past results.
3. **Sectors are audiences, not track record.** Write "designed for" or "supporting the technology needs of", never "we have delivered for…", unless there is evidence.
4. **No unapproved promises:** no response times, SLAs, 24/7 cover, guaranteed outcomes, rankings or fixed prices for complex work.
5. **Security wording:** distinguish engineering-led security reviews from accredited penetration testing; never claim certification (ISO 27001, Cyber Essentials, SOC 2) unless held; all testing requires written authorisation and scope.
6. **AI wording:** no guaranteed accuracy or autonomous decision-making; mention data quality, evaluation, privacy and human oversight where relevant.
7. **Photography:** never caption or imply that stock images show Whizzonby staff, offices or clients.

## Style

- **British English** (organisation, modernise, licence as a noun, programme).
- Plain, specific and practical. Write for decision-makers; explain technical terms briefly.
- Avoid generic AI-marketing phrases: *unlock your potential*, *revolutionise*, *in today's rapidly evolving digital landscape*, *seamless*, *cutting-edge*, *empowering innovation*, and similar.
- Don't repeat the same claim on every page; each page has one purpose.
- Use search themes naturally (e.g. "custom software development", "cloud engineering consultancy"); never keyword-stuff.
- Headings in sentence case; one H1 per page; don't skip heading levels.
- Link text describes the destination ("Read about our approach", not "Click here").

## Accessibility checklist for editors

- Every public image has alt text that describes what is visible (decorative images aren't uploaded as content).
- Use headings for structure, not for visual size.
- Keep paragraphs short; use lists for sequences.
- Don't convey meaning by colour alone.
