# Email Marketing Guide

**Status:** Built and tested in development (Sprint 6). **Live marketing sending is disabled** (`MARKETING_SENDING_ENABLED=false`) and has never been used: no real campaign has been sent.

## Who can receive marketing email

Only newsletter subscribers who confirmed by double opt-in, are not suppressed, and match the campaign's audience rules. Enquirers, CRM contacts and procurement contacts are **never** added automatically. Purchased, rented or scraped lists are never imported.

## Lifecycle of a campaign

1. **Draft** (Marketing → Email campaigns): choose a template, write the subject, preview text, introduction, sections, optional article cards (published articles only) and one internal call to action.
2. **Preview** in the sandboxed preview and **send a test** to the configured internal test addresses (`MARKETING_TEST_RECIPIENTS`) only.
3. **Submit for approval.** Approval (four-eyes when enabled) freezes the audience rules and eligible count. Editing an approved campaign withdraws approval.
4. **Send** needs the `marketing.email.send` permission *and* live sending enabled. Each recipient is rechecked for eligibility immediately before their message is sent.
5. **Delivery events** (SES via SNS): accepted, delivered, bounced, complained. A hard bounce or complaint stops and suppresses the subscriber.

## Templates

Newsletter confirmation, subscription confirmation, Insights digest, announcement, featured article, partnership update. All have a plain-text version, use only the logo image, carry no tracking pixels, identify the company from verified settings, and include a one-click unsubscribe (List-Unsubscribe and List-Unsubscribe-Post headers) plus a preferences link.

## Two sending streams

| Stream | Mailer | Used for |
|---|---|---|
| Transactional | `MAIL_MAILER` (SES `ses`) | Confirmations, enquiry acknowledgements, notifications |
| Marketing | `ses-marketing` with its own configuration set | Newsletters and campaigns |

Keeping them separate protects transactional deliverability. See docs/deployment/EMAIL_DELIVERY_SES.md for setup.

## Before the first real send (owner actions)

Verify the sending domain (SPF, DKIM, DMARC), leave the SES sandbox, create the marketing configuration set and SNS topic, set `SES_SNS_TOPIC_ARNS`, send tests to internal addresses, confirm the unsubscribe and bounce paths with SES's mailbox simulator, then set `MARKETING_SENDING_ENABLED=true`.

## Reporting

Recipients, accepted, delivered, bounced, complaints and unsubscribes, counted from real events. Opens are not tracked. "Accepted by the provider" is never shown as delivered.
