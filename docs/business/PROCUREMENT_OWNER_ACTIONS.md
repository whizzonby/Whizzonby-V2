# Procurement Owner Actions

**Purpose:** every outstanding owner decision for the procurement centre in one practical checklist (Sprint 4 §48). Tick items off here and record the outcome in the platform.
**Prepared:** 15 December 2026.

## A. Before anything procurement-related goes public (blocking)

- [ ] **Verify company facts** in Admin → Settings → Company: registered legal name, company number, company type, registered office, country of incorporation, website, short description. Check each against Companies House, then mark it verified and public. *Without the legal name, the supplier profile page does not exist and no capability statement can be approved.*
- [ ] **Procurement contact:** decide the procurement email address (a monitored mailbox) and an optional team name; verify and publish them.
- [ ] **Internal notification recipient:** set and verify Company Settings → System → *Procurement notification recipient* (or the enquiry recipient). Until then, team emails for new procurement enquiries and document requests are not sent.
- [ ] **Review the draft compliance statements** (Procurement → Compliance Statements). They describe controls in this platform; confirm they are true of how the company works, edit, approve and publish.
- [ ] **Generate, review and approve the corporate capability statement** (Procurement → Capability Statements → new, from the "Corporate" template). Preview it first.

## B. Registrations and credentials (decide, then act)

- [ ] Register on the **Central Digital Platform** (Find a Tender) if UK public-sector work is a goal. Record it with evidence.
- [ ] Decide whether to register on **UNGM** (Basic level).
- [ ] Decide whether to pursue **Cyber Essentials** (often expected by central government buyers when personal data is involved).
- [ ] Confirm whether the **ICO data protection fee** applies; record the registration number if so.
- [ ] Confirm current **insurance** (professional indemnity, public liability, employers' liability as applicable); record schedules privately.

## C. Policies (only what is true)

- [ ] Complete the three draft policy structures in `docs/business/policy-drafts/` (information security, data protection, accessibility), or decide they aren't needed yet. **Legal review** recommended for data protection.
- [ ] Decide which other policies apply (business continuity, anti-bribery, modern slavery, environmental, social value, health and safety). Don't adopt policies that don't describe real practice.

## D. Data protection decisions

- [ ] **Approve or change the proposed retention periods** (config `whizzonby.procurement.retention`): decided document requests 730 days; declined requests 180 days; spam 30 days; IP hashes 30 days; download events 730 days; email ledger 90 days. These are proposals, not statutory periods.
- [ ] **Legal review of the privacy notice** to cover procurement enquiries, document requests and access links (the draft notice predates Sprint 4).
- [ ] Decide the **default access-link lifetime** (14 days) and **download limit** (10). Shorter is safer for sensitive documents.
- [ ] Decide whether approvers must differ from uploaders ("four-eyes"). Not enforced today, because a single owner may be doing everything.

## E. Opportunities

- [ ] Start recording real opportunities found on official portals (Procurement → Opportunities). Add the standard qualification checklist to each and record go/no-go decisions.
- [ ] Assign responsible staff so reminders go to the right person (otherwise every procurement manager is reminded).

## F. Carried over

- [ ] Verify portfolio candidates (PORTFOLIO_APPROVAL_REGISTER.md): approved engineering experience only appears in statements once projects are published.
- [ ] PostgreSQL hardening (POSTGRESQL_HARDENING.md) and Docker virtualisation (Sprint 3 owner actions).
- [ ] Commit approval for Sprint 4 (the work is uncommitted).

## Added 31 December 2026 (policy documents)

| Action | Why | Status |
|---|---|---|
| Confirm the CEO's name is spelled "Jame Udo Watson" | It appears on every policy | Open |
| Register with the ICO (data protection fee) and add the number to the Data Protection Policy | Most organisations processing personal data must pay the fee; buyers check it | Open |
| Arrange employers' liability insurance if Whizzonby employs anyone other than an owner-director | Legal requirement in the UK (Employers' Liability (Compulsory Insurance) Act 1969), with limited exemptions | Open |
| Consider professional indemnity and public liability insurance | Commonly required by buyers and primes | Open |
| Review and approve the 13 policy drafts and the two capability documents | Nothing is published until approved | Open |
