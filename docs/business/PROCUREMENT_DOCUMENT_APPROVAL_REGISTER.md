# Procurement Document Approval Register

**Purpose:** for each potential procurement document: does it exist, is it approved, does it need legal review, what evidence is missing, the recommended visibility, and what the owner must do (Sprint 4 §48).
**Prepared:** 15 December 2026. **No real procurement document exists in the platform yet.** Development fixtures used for screenshots are labelled "[DEV FIXTURE]" and were removed afterwards.

**Visibility key:** **Public** = downloadable by anyone once published · **On request** = listed; file released only after an approved request · **Internal** = never listed.

| Document | Exists? | Approved? | Legal review needed? | Supporting evidence missing | Recommended visibility | Required owner action |
|---|---|---|---|---|---|---|
| **Corporate capability statement** | Generator and template ready; no approved version | No | No (factual content), but check any contractual wording | Verified legal name, company description, procurement contact | Public | Verify company facts in Company Settings, then approve and publish via Procurement → Capability Statements |
| Public sector capability statement | Template ready | No | No | As above | Public | As above, after the corporate statement |
| International development capability statement | Template ready | No | No | As above; ideally a verified relevant case study | Public | As above |
| Software engineering / Cloud & DevOps / Cybersecurity statements | Templates ready | No | No | As above | Public | Generate as needed for specific opportunities |
| Technology partnership profile | Template ready | No | No | As above | Public or on request | Generate when approaching partners |
| Company profile | No | — | No | Verified facts | Public | Covered by the corporate capability statement; no separate document needed yet |
| Certificate of incorporation | Held by the company (not in the platform) | — | No | Scan of the certificate | On request | Upload only if buyers ask for it; Companies House already provides verification |
| Corporate information summary | No | — | No | Verified facts | Public | The supplier profile page covers this |
| Information security policy | **Draft structure only** (`policy-drafts/information-security-policy.md`) | No | Recommended | Owner decisions on scope, roles, incident handling | On request | Complete the draft so it describes what actually happens; approve |
| Data protection policy | Draft structure only | No | **Yes** | Controller details, ICO status, retention decisions | On request | Complete with legal input; approve |
| Accessibility policy | Draft structure only | No | Recommended | Manual accessibility test results | Public | Complete after the manual review |
| Quality assurance policy | No | — | No | Description of the real engineering process | On request | Decide whether a separate policy is needed; the compliance statement may suffice |
| Business continuity policy | No | — | No | Real backup and recovery arrangements | On request | Document actual arrangements first |
| Environmental policy | No | — | No | Applicability decision | — | Decide whether it applies at the company's size |
| Social value policy | No | — | No | Applicability decision | — | A general policy doesn't score under PPN 002; prepare tender-specific commitments instead |
| Anti-bribery and corruption policy | No | — | Recommended | Owner decision | On request | Short policy if buyers ask; describe real controls |
| Modern slavery statement | No | — | Yes | Turnover check: statements are mandatory only above a threshold | — | Confirm whether it applies |
| Health and safety policy | No | — | No | Applicability (employees, on-site work) | — | Decide after employment status is known |
| Insurance documentation | No records | — | No | Policy schedules | Internal (summary may be public once approved) | Record in Procurement → Insurance |
| Certifications | None held | — | No | Certificates | Public summary once verified | Record when issued |
| Supplier registrations | None | — | No | Confirmations | Public summary once verified | Record after registering |
| Approved technical case studies | None approved | — | Client permissions | Verification per PORTFOLIO_APPROVAL_REGISTER.md | Public | Complete project verification |

## Publication path (for every document)

Upload the PDF as a new version → it is **quarantined** → someone with the security-review permission records a check → submit → an approver approves → a publisher publishes. Approved files can never be replaced, only superseded by a new approved version. See `docs/content/DOCUMENT_PUBLICATION_GUIDELINES.md`.
