# Marketing Owner Actions

Decisions and tasks only the owner can do. Status as at the end of Sprint 6 (31 December 2026).

| # | Action | Why | Status |
|---|---|---|---|
| 1 | Approve the "Whizzonby Engineering" organisational author (Insights → Authors → Verify) or create real, consenting individual author profiles | Articles can't be submitted until the author is verified and public | Open |
| 2 | Review, edit and approve the 12 draft articles; open every reference and record its access date | Drafts must not be published unreviewed | Open |
| 3 | Decide whether to enable four-eyes approval for Articles and Email campaigns (Administration → Approval policies) | Off by default while there is one administrator | Open |
| 4 | Review the privacy notice and cookie policy wording for analytics, attribution and the newsletter (CONSENT_AND_PRIVACY.md). The seeded drafts (`database/seeders/content/legal.php`) now describe them; an existing database keeps its older drafts, so copy the new "Our newsletter", "Website analytics and campaign attribution" and cookie sections into the CMS drafts | The current CMS drafts still say the site uses no analytics | Open |
| 5 | Set `NEWSLETTER_CONSENT_VERSION` and the privacy notice version when the wording is approved | Consent evidence references these | Open |
| 6 | Verify SES sending identity (SPF, DKIM, DMARC), leave the sandbox, create the marketing configuration set and SNS topic | Required before any real email | Open |
| 7 | Choose internal test recipients (`MARKETING_TEST_RECIPIENTS`) | Test sends go only there | Open |
| 8 | Enable live marketing sending only after action 6 is verified | Disabled by default | Open (keep disabled) |
| 9 | Review each inactive legacy redirect and activate only verified moves | No unverified redirects | Open |
| 10 | Verify Google Search Console and Bing Webmaster Tools at launch (DNS) | Search measurement | Open (launch) |
| 11 | Confirm proposed objectives and set targets at the first monthly review | No baseline yet | Open |
| 12 | Decide on paid advertising (budget, consent implications) | Not planned yet | Open |
| 13 | Confirm which projects can become case studies (evidence and client permission) | Content calendar | Open |
| 14 | Choose default sharing images per page type, if not using the generated template | Social previews | Open |
| 15 | The company details now in the development database (legal name, number, registered office, entered 31 Dec 2026 13:38–13:43 by user #1) are shown on the site as verified: confirm they are correct | They appear in the footer, supplier profile and structured data | Open |
