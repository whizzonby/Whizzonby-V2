# Legal Review Checklist (required before production launch)

**Production launch is blocked until every item marked ⛔ is complete.** The platform enforces part of this: legal pages can't be published until their review status is *Approved*, with a named reviewer and a review date (`Page` model guard).

Draft notices are seeded as **draft legal pages** (Admin → Website Management → Pages): `privacy`, `cookies`, `terms`, `accessibility`. Each starts with a "DRAFT, NOT FOR PUBLICATION" paragraph and uses [square brackets] for facts that must be supplied.

## 1. Company facts ⛔
- [ ] Registered legal name, Companies House number and registered office verified against Companies House, then entered **and verified** in Settings → Legal Information.
- [ ] ICO registration (data protection fee) number confirmed, or written confirmation of exemption.
- [ ] VAT number, if registered.
- [ ] Privacy contact email decided and verified.

## 2. Privacy notice (`/privacy`) ⛔
The draft reflects the processing actually implemented in Sprint 2:
- Enquiry fields: name, organisation (optional), email, telephone (optional), country, enquiry type, budget range (optional), expected start (optional), description, privacy-notice version and timestamp.
- Abuse prevention: a keyed one-way hash of the IP address (no raw IP is stored), deleted after `ENQUIRY_IP_HASH_RETENTION_DAYS` (default 30).
- Retention: spam after `ENQUIRY_SPAM_RETENTION_DAYS` (30); closed or answered enquiries after `ENQUIRY_RETENTION_DAYS` (730) from last update (scheduled `enquiries:prune`).
- No marketing use; no mailing list; no analytics or tracking.

**Sprint 5 additions (internal CRM), which the notice must now cover:**
- Converted enquiries become CRM records (organisation, contact, lead or opportunity). Business contacts may also be added from introductions, events, referrals, published tenders and public business sources; each contact records its **source and purpose**.
- Interaction history (activities, tasks, records of calls, emails and meetings, emails drafted and sent from templates), proposals, quotations, contracts and commercial documents linked to people.
- Marketing: none by default (status "unknown"); any future marketing needs recorded consent. Opt-outs are kept as a keyed hash so they survive erasure.
- Rights: admin export and erase actions exist for contacts (erase is blocked under a legal hold).
- Retention for CRM records: **not yet decided** (owner action, CRM_OWNER_ACTIONS.md #4).

Reviewer to confirm (Sprint 5):
- [ ] Lawful basis for B2B prospect and client records (likely 6(1)(f) legitimate interests, with an assessment), and 6(1)(b) where a contract is in preparation.
- [ ] Notice wording for people whose details come from sources other than themselves (Art. 14), including the categories of source.
- [ ] CRM retention periods, then add them to the notice and configuration.
- [ ] PECR position before any electronic marketing.

Reviewer to confirm:
- [ ] Lawful bases (Art. 6(1)(b) pre-contract steps; 6(1)(f) legitimate interests) and the legitimate-interests assessment.
- [ ] Processors named (hosting provider, email provider such as Amazon SES) and any international transfers and safeguards.
- [ ] Retention periods match business needs, and the configuration values match the notice.
- [ ] Data-subject rights process (who handles requests; the admin "Erase" action exists for deletion).
- [ ] Set `ENQUIRY_PRIVACY_NOTICE_VERSION` to the approved version identifier, so each enquiry records which notice was shown.
- [ ] The enquiry form's inline summary matches the approved notice. It links to `/privacy` automatically once that page is published.

## 3. Cookie policy (`/cookies`) ⛔
- [ ] Confirm the public site sets no non-essential cookies (verified in Sprint 2: no analytics or advertising scripts; fonts and images are self-hosted).
- [ ] Administration-area cookies listed as strictly necessary (session, CSRF).
- [ ] If analytics are added later, a consent mechanism must be in place **before** they are enabled, and this policy updated.

## 4. Terms of use (`/terms`) ⛔
- [ ] Limitation of liability wording supplied.
- [ ] Governing law and jurisdiction confirmed.
- [ ] Statement that stock photographs do not depict staff, offices or clients retained.

## 5. Accessibility statement (`/accessibility`)
- [ ] Record the dates and results of manual screen-reader testing (NVDA or VoiceOver). This was not performed in Sprint 2; see `SPRINT_2_REPORT.md`.
- [ ] List known issues, or state that none are known.
- [ ] Accessibility contact email.

## 6. Publishing procedure
1. Complete the [bracketed] facts and remove the draft banner paragraph.
2. Reviewer sets **Legal review = Approved for publication**, with name/role and date.
3. Set **Status = Published**. The footer links appear automatically, and the page joins the sitemap.
4. Do not claim UK GDPR "compliance" on the website on the basis of these controls alone.
