# Case Study Guidelines

A case study explains **how** a project was engineered. It is the single canonical page for that work: once published, the project's own page redirects to it.

## Before you start

- The project's claims must be **approved** before the case study can be approved, and **published** before the case study can be published.
- Facts (classification, role, technologies, industries, status, client, images, diagrams) come from the project. Don't repeat them in the text.

## Template (15 sections, rendered automatically)

1. Hero: title, classification, summary, service, status, cover image.
2. Project facts: from the project. Missing facts are omitted, never guessed.
3. **Project overview**: purpose and context.
4. **The challenge**: the real business or technical problem.
5. **Engineering objectives**: what the work set out to achieve. *Intentions, not results.*
6. **Technical solution**: what was actually implemented: features, decisions, integrations.
7. **Architecture and implementation**: frontend, backend, data, integrations, infrastructure, security, deployment, operations (only areas that apply) and diagrams.
8. **Why these technologies**: the reasoning, not a logo wall.
9. **Engineering considerations**: scalability, maintainability, security, accessibility, reliability, data, integration, deployment, support. Mark each **Implemented** or **Proposed**; proposed items are labelled publicly.
10. Screenshots: the project's permitted images, with captions and an accessible lightbox.
11. **Implementation status**: what is built, what is operational, what remains in development.
12. **Outcomes and demonstrated capabilities**: qualitative unless a number is backed by approved evidence.
13. Related services: from the project.
14. Related work: other published projects sharing services or industries.
15. Call to action: "Have a similar technology challenge?", linked to the enquiry form with context.

Optional *Additional sections* use the same typed blocks as CMS pages. No HTML or scripts.

## Writing outcomes

| Acceptable | Not acceptable (unless evidenced) |
|---|---|
| "The implementation demonstrates experience in building integrated application workflows, backend services and relational data models." | "Increased customer productivity by 70%." |
| "Releases are deployed automatically with rollback on failed health checks." | "Zero downtime." / "99.99% uptime." |
| "Explored gradient-boosted models with explainability for analyst review." | "Detects 98% of fraud." |

Don't present internal products as client success stories.

## Architecture diagrams

- Only diagrams of the **real** system. If none exists, leave the section out. Never generate a fictional diagram.
- Upload in the Media library as SVG (sanitised automatically: scripts, links and embedded content are removed), PNG or WebP, then attach to the project with kind *Architecture diagram*.
- Required: a **title** and a **text description** of the components and data flows (shown under the diagram for people who can't see it). Add a version where useful.
- Mermaid or other diagram-as-code sources must be rendered to SVG with a trusted tool **offline** before upload. No diagram code runs in visitors' browsers.
- Never include production IP addresses, internal hostnames, credentials, API secrets, sensitive security configuration, private infrastructure identifiers or customer information.
