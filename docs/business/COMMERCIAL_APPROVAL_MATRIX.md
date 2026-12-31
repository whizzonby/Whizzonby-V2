# Commercial approval matrix

Who may do what, as implemented. Money thresholds (for example "proposals above £X need two approvers") are **not set**: the company has not decided any, so none are enforced or assumed. When decided, record them here and configure the matching approval policy.

| Action | Permission | Roles today | Four-eyes policy (when on) |
|---|---|---|---|
| Prepare, edit, submit a proposal for review | `commercial.proposals.manage` | BD Manager, Procurement Manager, Administrators | n/a |
| **Approve** a proposal (creates the immutable version and PDF) | `commercial.proposals.approve` | Administrators | Approver must not be the author (last content editor or submitter) |
| Record submission / negotiation / acceptance / rejection | `commercial.proposals.submit` | BD Manager, Procurement Manager, Administrators | With "separate publication", the approver may not also record the submission |
| Prepare a quotation | `commercial.quotations.manage` | BD Manager, Administrators | n/a |
| **Approve** a quotation | `commercial.quotations.approve` | Administrators | Approver ≠ author |
| Issue a quotation, record outcome | `commercial.quotations.manage` | BD Manager, Administrators | |
| Prepare a contract record | `commercial.contracts.manage` | BD Manager, Administrators | |
| **Confirm contract execution**, activate, complete, terminate | `commercial.contracts.execute` | Administrators | Evidence always required |
| **Approve a tax rate** for use | `commercial.tax_rates.approve` | Administrators | Confirmation that the company is registered for the tax |
| Close an opportunity as won | `crm.opportunities.close` | BD Manager, Administrators | Evidence or an executed contract required |
| Activate a partnership | `partnerships.approve` | Administrators | Evidence of the agreement required |
| Security review of an uploaded file | `commercial.documents.security_review` | Administrators | Reviewer ≠ uploader (procurement documents, when four-eyes is on) |
| Change approval policies | `approvals.policies.manage` | Super Administrator | Audited |

## Current limitation (small team)

All four-eyes policies are **off** while only one person administers the platform. Separation of duties therefore cannot be guaranteed today. The platform records every self-approval openly in the approval note ("Self-approved: four-eyes approval is off for proposals"), so it is visible in history and reports. Turn policies on (Administration → Approval Policies) as soon as a second approver exists. With a policy on, self-approval is refused, so make sure two eligible people hold the approval permission first.

## What approval means

Approving confirms that the content is accurate, uses only verified company facts and approved experience, the pricing is correct, and the terms are acceptable. It does not send anything to the client and does not commit the company to a contract.
