# Portfolio Approval Register

**For the company owner.** This register lets you approve (or reject) each candidate project without reading source code. Nothing listed here is published. Each candidate exists in the admin panel (Portfolio → Projects) as a **private draft** with no permissions set, so the system won't let it be approved until the items below are confirmed.

**How this was prepared (16 Dec 2026):** a read-only review of folders on this machine, with your approval. Credential files (signing keys, login documents, `.env` files) and personal-data files (contacts CSVs) were deliberately **not** opened. Nothing was copied out of those folders.

**To approve a project:** answer the questions, then in the admin panel complete the *Verification record*, add and verify evidence, attach real screenshots, set the permissions, submit, approve and publish. See [PROJECT_VERIFICATION_CHECKLIST.md](PROJECT_VERIFICATION_CHECKLIST.md).

| # | Project | Proposed classification / status | Approval status | Biggest blocker |
|---|---|---|---|---|
| 1 | WhizzIQ | Internal Product / Implemented (v1) | Draft, not approvable | v1 evidence not on this machine |
| 2 | Udo Wedding | Client Engagement? / Beta | Draft, not approvable | **Ownership and permission** |
| 3 | Remorant | Research & Development / Prototype | Draft, not approvable | Dataset licence; owner confirmation |
| 4 | WhizzOnBy Mobility | Technology Adaptation / Prototype | Draft, not approvable | **Which parts Whizzonby built** (vendor script) |
| 5 | Cloud Infrastructure Engineering | Engineering Project / Implemented | Draft, not approvable | **No evidence found** |
| 6 | Zero-to-Production VPS Kit | Engineering Project / In Development | Draft, not approvable | Live validation; version mismatch |
| 7 | Sentriq AI | Research & Development / Research | Draft, not approvable | **No evidence found** |

---

## 1. WhizzIQ

- **Already available:** a WhizzIQ 2.0 Phase 1 engineering specification (`E:\Whizziq V2\SPRINT 1`); a flows PDF and survey report on the Desktop. The Sprint 3 brief says v1 is live at whizziq.com.
- **Needs verification:** that v1 exists and is available; which features v1 actually has (appointments, invoicing and quotations, receipts, customers, sales pipeline, dashboards, AI-assisted features); the real stack (the brief suggests Laravel, PHP, MySQL, Filament, Tailwind, AWS; none of it was observed).
- **Missing screenshots:** all (real v1 screens).
- **Missing technical evidence:** the v1 code repository or deployment record.
- **Ownership questions:** is WhizzIQ owned by Whizzonby (the company), by you personally, or by a separate entity? Who built v1?
- **Publication permission:** owner confirmation.
- **Keep apart:** v2 is a redevelopment that hasn't been built. Its planned features must not be presented as existing. The v2 spec also contains commercial history that should stay private.
- **Proposed public description:** *"A business management platform that brings everyday operational workflows, such as appointments, invoicing, customers and sales, into one integrated environment."* (edit to match the verified features)
- **Status:** Draft. Not approvable.

## 2. Udo Wedding

- **Already available:** a full monorepo (`E:\UDO APP`): a Laravel 12 API, a Next.js 14 web app and a Flutter mobile app (`udo_mobile` 1.0.0+14) using Riverpod, go_router, dio and in-app purchases. A detailed execution queue lists completed features: RSVP, guest uploads, email/SMS/WhatsApp messaging, roles and team access, subscription entitlements, audit trail, guest experience builder, invitation campaigns, logistics hub, seating planner, live mode, command centre, registry and thank-you tracking, gallery moderation, vendor CRM.
- **Needs verification:** the App Store runbook says the app is **"live on Google Play"**; please supply the listing link. Confirm iOS status, and which features are live versus only built.
- **Missing screenshots:** real app screenshots, checked for guest names, emails, photos and payment data (wedding data is highly personal).
- **Missing technical evidence:** the Play listing; deployment record.
- **Ownership questions (blocking):** the folder includes a "CEO message" and product documents suggesting **Udo may be a separate company or a client**. Who owns Udo? Was Whizzonby the developer? Can the product and the client be named?
- **Publication permission:** written permission from Udo's owner if it is client work, plus permission for screenshots.
- **Proposed public description:** *"A wedding planning and coordination platform with a mobile app, web experience and backend services for guests, budgets, seating and timelines."*
- **Status:** Draft. Not approvable.

## 3. Remorant

- **Already available:** a Python repository (27 commits, latest 25 Oct 2026): Flask API with bearer authentication and audit logging, a training and evaluation pipeline (scikit-learn, XGBoost, imbalanced-learn, Optuna), SHAP explainability, a Streamlit dashboard, drift monitoring, Alembic migrations, Docker, and tests.
- **Needs verification:** authorship; what has been demonstrated (prototype versus anything deployed); the training dataset (it appears to be a public credit-card fraud dataset; confirm its licence permits this use).
- **Missing screenshots:** dashboard screenshots using non-sensitive data only.
- **Missing technical evidence:** none beyond the owner's confirmation; the repository is good evidence.
- **Ownership questions:** is Remorant a Whizzonby initiative? Is "Remorant" an approved public name?
- **Publication permission:** owner confirmation.
- **Must not say:** "production-grade" (the README's own wording), detection accuracy, transaction volumes, bank or card-scheme partnerships, PCI DSS or regulatory approval. A Remorant contacts CSV exists on this machine; it was not opened and must not be published.
- **Proposed public description:** *"A financial technology research initiative exploring machine-learning fraud intelligence, transaction analysis and secure APIs."*
- **Status:** Draft. Not approvable.

## 4. WhizzOnBy Mobility

- **Already available:** the source in `E:\codecanyon` is **OvoRide**, a purchased CodeCanyon ride-sharing script (Flutter rider and driver apps plus a Laravel backend), with vendor-hosted documentation.
- **Needs verification:** what Whizzonby changed or built on top of it. There is no version history to tell vendor code from your own. Is anything deployed?
- **Missing screenshots:** screens showing Whizzonby's adapted version, not the vendor demo.
- **Missing technical evidence:** a list of modifications (or a repository with history).
- **Ownership questions:** does the CodeCanyon licence permit public presentation of an adapted product? Is the "WhizzOnBy Mobility" name approved?
- **Publication permission:** owner confirmation, plus licence check.
- **Must say:** it's an adaptation of a licensed third-party platform (an attribution note is drafted). Must not imply an operating transport network, or mix it up with any logistics-network concept.
- **Proposed public description:** *"A mobility technology initiative exploring digital coordination of passengers, drivers and transport operations, built on an adapted third-party ride-sharing platform."*
- **Status:** Draft. Not approvable.

## 5. Cloud Infrastructure Engineering

- **Already available:** nothing found on this machine.
- **Needs verification:** everything. Whose infrastructure (internal or a client's)? Which components were actually built (EC2, Route 53, Apache, Linux administration, PHP deployment, databases, Supervisor workers, CloudWatch, Lambda/SNS, health checks, incident recovery)?
- **Missing screenshots and evidence:** deployment records, runbooks and monitoring dashboards, with all identifiers redacted.
- **Ownership questions:** if it's client infrastructure, can it be described at all?
- **Must not publish:** IP addresses, hostnames, account IDs, credentials, configuration, uptime or cost-saving figures without evidence.
- **Proposed public description:** *"Engineering work on cloud-hosted application environments and production software operations, including provisioning, configuration, deployment and monitoring."*
- **Status:** Draft. Not approvable.

## 6. Zero-to-Production VPS Deployment Kit

- **Already available:** the full repository and four sprint reports (`E:\Digital product`): Terraform provisioning (Hetzner Cloud, DigitalOcean), cloud-init hardening, a Docker runtime with Caddy HTTPS, optional PostgreSQL 16 and Redis 8, age-encrypted backups to R2/S3 with tested restores, GitHub Actions deployment over WireGuard, blue-green deploys with automatic rollback, and monitoring with Telegram/Discord/Slack alerts.
- **Needs verification:** the reports say it was **validated in test environments only**, **not on live provider infrastructure**, and hosted CI is **blocked** (billing). The README says release 0.5.0 but the `VERSION` file says 0.4.0; which is current?
- **Missing screenshots:** terminal output or verification reports (no secrets).
- **Missing technical evidence:** none for what's claimed; the reports are thorough.
- **Ownership questions:** is it a Whizzonby digital product? Will it be sold or open-sourced?
- **Must not say:** "production-ready".
- **Proposed public description:** *"A toolkit for provisioning and operating a hardened application server with repeatable, automated steps, aimed at small development teams."*
- **Status:** Draft. Not approvable.

## 7. Sentriq AI

- **Already available:** nothing found on this machine.
- **Needs verification:** what exists (CloudTrail ingestion, event processing, behavioural baselining, anomaly detection, model evaluation, attack-simulation environments).
- **Missing screenshots and evidence:** repository, notebooks or reports.
- **Ownership questions:** whose initiative is it, and is "Sentriq AI" an approved name?
- **Must not say:** detection accuracy, commercial deployments, enterprise customers, certifications.
- **Proposed public description:** *"A cybersecurity research initiative exploring machine learning for cloud security monitoring and threat detection."*
- **Status:** Draft. Not approvable.

---

## Proposed service links (to confirm when approving)

Software Engineering → WhizzIQ · Mobile App Development → Udo Wedding, Mobility · Cloud & DevOps → Cloud Infrastructure, VPS Kit · Cybersecurity → Sentriq AI, VPS Kit · AI & Data → Remorant, Sentriq AI. These links are set on the drafts but have no public effect until each project is published.
