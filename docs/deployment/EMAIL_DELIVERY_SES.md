# Email delivery with Amazon SES (prepared, not configured)

**Status:** documentation only (Sprint 5 §3.8). No SES account, credentials or verified identities are available to development, so **no real email has been sent** and delivery is **not verified**. Locally the mailer is `log` (messages are written to `storage/logs`), and the platform never emails prospects automatically.

## What sends email

| Mail | Trigger | Recipient |
|---|---|---|
| Enquiry acknowledgement | Website/procurement enquiry (if `ENQUIRY_SEND_ACKNOWLEDGEMENT=true`) | The enquirer |
| Internal enquiry notification | New non-spam enquiry | Company notification address |
| Procurement reminders and document-request mail | `procurement:reminders`, request approval | Staff; approved requester |
| Internal notification copies | `NotificationCentre`, only if the user turned email on | That staff member |
| CRM communications | A person clicks **Send** (`crm.communications.send`) | The contact (blocked if suppressed / do-not-contact) |

All are queued (`ShouldQueue`, after commit) and need a queue worker (`php artisan queue:work`).

## Owner setup

1. Create or choose an AWS account and a region close to users (for example `eu-west-2`).
2. **Verify the sending domain** in SES (Easy DKIM, 2048-bit). Publish the three DKIM CNAMEs.
3. **SPF:** set a custom MAIL FROM domain (for example `mail.<domain>`) with its MX and `v=spf1 include:amazonses.com -all`.
4. **DMARC:** publish `_dmarc.<domain>` starting with `p=none; rua=mailto:<reports address>`, then move to `quarantine` once reports are clean.
5. Request **production access** (leave the SES sandbox), describing transactional use only, with no bulk marketing.
6. Create an IAM user or role allowed only `ses:SendRawEmail` for the verified identity. Store keys in the production secret store, never in the repository.
7. Configure a configuration set with bounce and complaint notifications (SNS) and monitor them. Suppress addresses that hard-bounce or complain (add them to the CRM suppression list).

## Application settings (production `.env`)

```
MAIL_MAILER=ses
MAIL_FROM_ADDRESS=no-reply@<verified domain>
MAIL_FROM_NAME="Whizzonby"
AWS_ACCESS_KEY_ID=...        # SES-only credentials
AWS_SECRET_ACCESS_KEY=...
AWS_DEFAULT_REGION=eu-west-2
```

## Verification (only with approval)

Only after the owner provides credentials, a verified sender and **named, authorised test recipients** (internal mailboxes, never prospects):
1. In the SES sandbox or with the configuration set, send one acknowledgement and one internal notification to the authorised addresses.
2. Check DKIM, SPF and DMARC pass in the received headers, and that the links are correct and contain no record contents.
3. Send to the SES mailbox simulator (`bounce@simulator.amazonses.com`, `complaint@simulator.amazonses.com`) and confirm the notifications arrive.
4. Record the date, message IDs and results in the release checklist.

## Sprint 6: transactional and marketing streams

Configuration is prepared but **not verified with real credentials** (none were provided), and no marketing email has been sent.

1. Verify the domain identity in SES (DKIM), publish SPF and DMARC, request production access.
2. Create two configuration sets: one for transactional mail, one for marketing (`SES_MARKETING_CONFIGURATION_SET`), each publishing delivery, bounce and complaint events to an SNS topic.
3. Subscribe `https://<api-host>/api/v1/webhooks/ses` to the topics (HTTPS); set `SES_SNS_TOPIC_ARNS` to the topic ARNs. The endpoint confirms the subscription automatically once the topic is allowed.
4. Set `MAIL_TRANSACTIONAL_MAILER=ses` and `MAIL_MARKETING_MAILER=ses-marketing`, `MAIL_MARKETING_FROM_ADDRESS` to a verified address.
5. Set `MARKETING_TEST_RECIPIENTS` and send a test from Marketing → Email campaigns; use the SES mailbox simulator to check bounce, complaint and unsubscribe handling.
6. Only then set `MARKETING_SENDING_ENABLED=true` in that environment.
