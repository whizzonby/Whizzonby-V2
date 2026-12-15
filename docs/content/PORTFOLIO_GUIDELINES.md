# Portfolio Guidelines

For anyone preparing, reviewing or publishing projects, case studies and products (Admin → **Portfolio**). These rules override marketing and design considerations (Sprint 3 §5).

## What goes where

| Record | Purpose | Public page |
|---|---|---|
| **Project** | The verified facts about a piece of work: classification, status, role, technologies, images, plus a private verification record and evidence | `/our-work/{slug}`, unless it has a published case study (the project page then redirects there) |
| **Case study** | How the project was engineered: challenge, objectives, solution, architecture, considerations, outcomes. Facts come from the project | `/case-studies/{slug}` (canonical for that work) |
| **Product** | What a product does for its users: features, platforms, availability, verified links | `/products/{slug}` |
| **Technology** | A reusable label used by projects. No landing pages | none |

One canonical page per piece of work: never publish the same story as a project page, a case study and a product page.

## Classification (always shown publicly)

| Classification | Use for |
|---|---|
| Internal Product | Products Whizzonby owns and operates |
| Client Engagement | Work done for a client. Name the client only with written permission |
| Engineering Project | Infrastructure, tooling or delivery work that is not a product |
| Research & Development | Exploratory work. Never implies commercial availability |
| Technology Prototype | A working prototype built to test an idea |
| Technology Adaptation | Work based on purchased or third-party source code. **Must** state what came from the third party and what Whizzonby built or changed |

**Implementation status** is separate from publication: a prototype can be published *as a prototype*. A production-deployed project may stay private. Deployment never implies commercial success.

## Never publish (unless evidenced and approved)

Clients, contracts, government awards, partnerships, budgets, revenue, user counts, transaction volumes, performance improvements, accuracy figures, certifications (PCI DSS, ISO 27001, NHS, HIPAA…), completion dates, testimonials, technologies that weren't used, or architecture details that don't match the real system.

Never describe a purchased or adapted codebase as an original implementation. Never publish confidential information, private repository addresses, infrastructure identifiers, or third-party intellectual property without permission.

## The workflow

`Draft → In Review → Approved → Published` (and `Archived`). Each step needs its own permission (see `docs/security/ACCESS_CONTROL.md`).

1. **Prepare** (Content Manager): write the claims, link services, industries and technologies, attach images.
2. **Evidence** (Administrator / Business Development): add evidence and mark it verified. Evidence stays private.
3. **Submit** for review.
4. **Approve** (Administrator): the system lists anything missing. Approval records your name, the date and a fingerprint of the claims.
5. **Publish.**

**Changing an approved claim** (text, classification, status, technologies, services, industries, permitted images) automatically returns the record to Draft and takes it off the website until it is approved again. Internal notes and the verification record can change without re-approval.

## Images

- Upload real screenshots in Admin → Media library (they stay private), then attach them to the project. An image appears publicly only when marked **Permitted for publication** *and* the project is published.
- Before permitting: check for personal data, customer names, email addresses, credentials, API keys, internal URLs, financial records and operational data. Redact or exclude.
- Never use mock-ups or stock photography to represent an existing product, or a "fake dashboard".
- Development fixtures ("DEVELOPMENT FIXTURE: NOT A REAL SCREENSHOT") are for layout review only and can never be published.
- Diagrams: see [CASE_STUDY_GUIDELINES.md](CASE_STUDY_GUIDELINES.md#architecture-diagrams).

## Previews

Use **Preview** on any record (or **Preview portfolio layout** on the projects list). The link works for 30 minutes, isn't indexed or cached, and carries a visible draft banner. Don't share preview links outside the team.

## Procurement reuse (Sprint 4)

Approved projects and case studies already hold the structured fields that capability statements and tender responses will reuse: classification, approved summary, capabilities, technologies, implementation status, approved outcomes and permitted images. Only approved, current content will be reused; the PDF generator is out of scope until Sprint 4.
