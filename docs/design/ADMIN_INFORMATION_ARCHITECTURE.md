# Administration information architecture (Sprint 5)

The admin panel (`/admin`, Filament 5) is organised by the job being done. Groups appear in this order; a group is hidden when the signed-in user may open nothing in it.

| Group | Screens | Who uses it |
|---|---|---|
| **Overview** | Executive Dashboard (period filter; counts per area; commercial values per currency; my follow-ups; recent enquiries and activity; platform status) | Everyone with `dashboard.view`; each widget checks its own permission |
| **Business Development** | Overview · Enquiries · Organisations · Contacts · Leads · Sales Pipeline (table) · Pipeline board (Kanban) · Activities · Tasks & Follow-ups · Follow-up calendar · Communication History · Email Templates | Business Development, Procurement and Administrators |
| **Commercial Management** | Proposals · Quotations · Contracts · Commercial Documents · Tax Rates | Business Development (prepare), Administrators (approve, execute) |
| **Procurement** | Overview · Opportunities (tenders) · Procurement Enquiries · Document Requests · Document Library · Capability Statements · Supplier Registrations · Certifications & Credentials · Insurance · Readiness Checklist · Compliance Statements · Deadlines & Reminders | Procurement Manager, Administrators |
| **Partnerships** | Partner Organisations · Collaboration Opportunities (opportunities of type subcontracting, partnership or consortium) | Business Development |
| **Website Management** | Projects · Case Studies · Products · Technologies · Services · Industries · Pages · Navigation · Media library | Content Manager |
| **Reports** | Pipeline Performance · Lead Sources · Proposal Performance · Revenue Forecasts (needs financial access) | `reports.view`; CSV export with `reports.export` |
| **Administration** (collapsed) | Users · Roles · Audit Log · Approval Policies (Super Administrator) · My notifications | Administrators; My notifications for everyone |
| **Settings** (collapsed) | Company Settings and related | Administrators |

The Sprint 3 "Portfolio" group was folded into Website Management, because it publishes to the public website.

## Patterns

- **Lists** show reference, name, status badge (text and colour), owner and the next date. Filters sit above the table, and empty states explain what to do next. Money columns appear only with `commercial.financials.view`, always with the currency.
- **Record pages** put the workflow actions in the header (Move stage, Close, Qualification decision, Assign; Submit for review, Approve, Record submission; Confirm execution…). Each action opens a short modal that asks only for what the step needs, such as a reason, evidence or a confirmation tick. Irreversible or evidential steps say so in the modal.
- **History** (status, stage, approvals, versions, activities) sits in relation-manager tabs below the record.
- **Kanban** (Pipeline board) is a view, not the only way to move a record. Every card has a labelled "Move to" select and button, so drag and drop is never needed. Moves are announced through a polite live region. Closing needs a reason or evidence, so it happens on the record page. On narrow screens the stages stack vertically.
- **Calendar** is a real table (weekday column headers, caption) with each task's own timezone. Overdue items are labelled in text.
- **Global search** (top bar) covers organisations, contacts, enquiries, leads, opportunities, tenders, proposals, quotations, contracts, tasks and published content, and only returns records the user may open.
- **Notifications** appear in the bell (polled every 60 s) and, if the user chooses, by email to their own address.
- **Mobile:** the sidebar collapses behind the menu button, tables scroll horizontally inside their card, and forms stack to one column.

Screenshots: `docs/screenshots/sprint-5/admin/` and `docs/screenshots/sprint-5/mobile/`.

## Sprint 6 navigation groups

- **Insights**: Articles (workflow actions, versions, history, preview), Topics, Authors (verify), Editorial calendar, Content approvals.
- **Marketing**: Overview, Campaigns, Landing pages, Email templates (previews), Email campaigns (preview, test, submit, approve, send, cancel), Newsletter subscribers (consent evidence, suppress, erase, export with its own permission), Audience segments (live eligible count), Suppression records (hashed; check, add, lift with evidence).
- **Analytics**: Acquisition, Website performance, Conversion performance, Campaign performance, Content performance (period filter, metric definitions, formula-safe CSV export).
- **SEO**: Overview and checks, Page metadata, Redirects, Sitemap, Social images.

Every screen is permission-gated (`GatedByPermission`), and empty states say what will appear and how.
