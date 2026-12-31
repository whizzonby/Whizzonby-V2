# CRM operating guide

Day-to-day use of the Business Development and Commercial Management screens. For the "why", see [BUSINESS_DEVELOPMENT_PLAYBOOK.md](BUSINESS_DEVELOPMENT_PLAYBOOK.md).

## Daily routine (about 15 minutes)

1. **Executive Dashboard:** check new and unassigned enquiries, overdue follow-ups and proposals awaiting review.
2. **Enquiries:** review new ones, then convert, answer or close each.
3. **Business Development → Overview:** fix opportunities with no next step.
4. **Tasks & Follow-ups** (or the calendar): complete or reschedule today's items, adding completion notes.
5. **Bell:** read notifications (new enquiries, assignments, tasks due, approvals needed).

## Records and what they are for

| Record | Use it for | Key rules |
|---|---|---|
| Organisation | Any company or public body you deal with | Check the duplicate hints before saving. Archive rather than delete. Merging (Administrators) re-points everything and keeps the old record as an archived pointer |
| Contact | A named person | Source and purpose are required. Marketing status is "unknown" until the person opts in. Privacy actions are on the contact page |
| Lead | An unqualified possibility | Status: New → Contacted → Qualifying → Qualified → Converted, or Disqualified (reason required) |
| Opportunity | A qualified chance of work | Stage: New → Qualification → Discovery → Solution design → Proposal preparation → Proposal submitted → Negotiation → Closed won / Closed lost / Withdrawn, or On hold. Estimate and probability are assumptions, labelled as such |
| Activity | Something that happened (call, meeting, discovery, note) | Confidential tick hides it from others |
| Task | Something that must happen by a time | Due time with timezone. Reminders go to the assignee |
| Communication | An email, call or letter, recorded, or drafted from a template | Sending is separate and permission-checked. In development nothing is delivered |
| Proposal / Quotation | Commercial offer | Draft → In review → Approved (immutable version + PDF) → Submitted → Negotiation → Accepted / Rejected / Withdrawn / Expired |
| Contract | A signed agreement | Draft → Awaiting signature → Executed (evidence) → Active → Completed / Terminated / Expired → Archived. Reminders for renewal, expiry, notice and review dates |

## Common tasks

- **Convert an enquiry:** Enquiries → open → **Convert**. Choose lead or opportunity, link or create the organisation and contact, choose the responsible person and optionally a follow-up time (UK time). Converting twice is impossible; afterwards the button becomes **View CRM record**.
- **Move an opportunity:** on its page use **Move stage**, or on the Pipeline board use the card's "Move to" control. Closing needs **Close** on the page (reason, or evidence for won).
- **Qualification decision:** record it on the opportunity page; unknown or unmet checklist items are written into the record.
- **Draft an email from a template:** Communication History → **Draft from template**. Check the text: placeholders without a verified value show `[missing: …]` and block sending.
- **Upload a signed contract:** Commercial Documents → new document → **Upload new version** (PDF). It stays quarantined until scanned or reviewed. Then confirm execution on the contract and select it.
- **Export a report:** Reports → choose period and staff → **Export CSV** (needs export permission; the export is logged).

## Data protection (summary)

- Hold only what you need, with a recorded source and purpose.
- Opt-outs are honoured permanently (a hashed suppression entry survives erasure).
- Erasure requests: contact page → Privacy → **Erase** (blocked while a legal hold is set). Subject-access requests: **Export**.
- Retention periods for CRM data are **not yet decided**. See [CRM_OWNER_ACTIONS.md](CRM_OWNER_ACTIONS.md).

## Development and test data

Development screens may show records named `[DEV FIXTURE] …` with `example.test` addresses. They are labelled samples, never real organisations. Developers remove them with `php artisan crm:fixtures --remove`.
