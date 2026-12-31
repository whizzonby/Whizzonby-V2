# Document Publication Guidelines

How procurement documents are uploaded, checked, approved, published and shared (Sprint 4 §11–§16).

## Visibility (independent of status)

| Visibility | Listed publicly? | File |
|---|---|---|
| **Public** | Yes | Anyone can download the published version |
| **Available on request** | Yes (title and metadata) | Released only through an approved request, by secure link |
| **Internal only** | Never | Only authorised administrators |

Changing visibility needs the publication permission: it decides who can obtain the file.

## Lifecycle of a version

```
Draft ─submit─▶ In review ─approve─▶ Approved ─publish─▶ Published
   ▲               │                    │                  ├─ new version published ─▶ Superseded
   └── Returned ◀──┴───── return ───────┘                  ├─ withdraw ─▶ Withdrawn
                                                           └─ expiry date passes ─▶ Expired
Draft, Returned, Approved, Superseded, Withdrawn, Expired ─archive─▶ Archived
```

- **Uploading** creates a new version; an approved file is never overwritten.
- Version details (label, dates, change summary) can be edited only before submission. After that, a change means a new version, which needs fresh approval.
- Every step records who, when, a note and the file's SHA-256 in an append-only history.

## File rules

- **PDF only**, up to 20 MB, not encrypted or password-protected.
- PDFs with active content (JavaScript, launch actions, embedded files, rich media, XFA forms) are **rejected**. Auto-run actions are flagged for the reviewer.
- Files are stored privately under random UUID names; the original filename is kept as a label only.
- **This is not malware scanning.** No scanner is available, so every upload is **quarantined** until someone with the security-review permission records what they checked:
  1. Download it from the admin (quarantined files are offered only to reviewers).
  2. Open it in an isolated viewer (browser PDF viewer, not a full desktop reader with scripting).
  3. Confirm it's the expected document, with no unexpected links, forms or attachments.
  4. Record **Cleared** or **Rejected** with a note.
- Approval is impossible while a file is quarantined or rejected.

## Restricted documents: requests and secure links

1. A visitor requests the document; they get an acknowledgement and a reference.
2. A person reviews the request (Procurement → Document Requests). **Nothing is approved automatically.**
3. Approve: choose the link lifetime (1–90 days, default 14) and download limit (default 10). The requester receives a **secure link by email; the document is never attached**.
4. Decline: record an internal reason; the requester gets a short, neutral email (optional).
5. Revoke at any time (whole request or a single link).

**Security model: be precise when describing it.** The link is a **bearer credential**: anyone who has it can use it until it expires, is revoked or reaches its download limit. It does **not** prove who the recipient is. For sensitive documents, tick **Require email verification**: the holder must also enter a one-time code sent to the approved address, which shows control of that mailbox at download time.

Links stop working automatically when the request is revoked, or the document version is withdrawn, expires, is archived or is superseded by a new published version (issue a new link if the requester still needs it).

## Review and expiry dates

Set a **review date** for policies (reminders go to the document owner) and an **expiry date** when a document stops being valid. Expired documents disappear from public pages immediately, and the nightly job marks them Expired and revokes their links.

## Fixtures

Development fixtures are labelled "[DEV FIXTURE]", flagged in the database, never shown in production, and removed with `php artisan procurement:fixtures --remove`.
