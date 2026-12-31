## 1. Purpose

This policy sets out how Whizzonby Ltd ("Whizzonby") protects the confidentiality, integrity and availability of the information it holds, including information entrusted to us by clients, partners and prospective customers. It establishes the security rules that apply to our people, our devices, the systems we operate and the software we build.

## 2. Scope

This policy applies to all directors, employees, contractors and anyone else who works for Whizzonby or has access to its information or systems ("personnel"). It covers all company information in any form, all company and client systems we operate, and all devices used for company work, including personal devices used under section 6.

## 3. Policy statement

Whizzonby will:

- identify the information it holds and protect it in proportion to its sensitivity and the harm that loss or disclosure would cause;
- give access to information and systems only to people who need it for their role, and remove it promptly when that need ends;
- build security into the software and services we deliver from design to operation;
- detect, respond to and learn from security incidents;
- meet its legal, regulatory and contractual security obligations.

The UK National Cyber Security Centre's Cyber Essentials controls (firewalls, secure configuration, user access control, malware protection and security update management) are used as the minimum technical baseline. Whizzonby does not currently hold Cyber Essentials or ISO/IEC 27001 certification and does not claim to.

## 4. Roles and responsibilities

- **Chief Executive Officer:** accountable for information security and approves this policy.
- **Chief Technology Officer (policy owner):** maintains this policy, owns the security of company systems and the software we deliver, keeps the asset and access records, and leads incident response.
- **All personnel:** follow this policy, protect the information they handle, and report suspected incidents immediately.

## 5. Information classification and handling

| Classification | Examples | Handling |
|---|---|---|
| Public | Published website content, approved public documents | No restrictions once approved for publication |
| Internal | Internal procedures, non-sensitive business records | Company systems only; not shared externally without reason |
| Confidential | Client data, tender documents, contracts, commercial and financial records, personal data | Need-to-know access; encrypted in transit and at rest; shared only with authorised recipients; never placed on personal accounts or unapproved services |

Client information is handled according to the client's instructions and contract, which take precedence where stricter.

## 6. Access control and authentication

- Every person has their own account. Shared accounts are not used for systems holding confidential information.
- Multi-factor authentication is required on all administrative accounts and on every service that supports it, including email, source code hosting and cloud consoles.
- Passwords are unique per service, generated or managed with a password manager, and never shared or written down in plain text.
- Access is granted on the principle of least privilege, reviewed at least every six months, and removed on the day a person leaves or changes role.
- Administrative (root or owner) credentials for cloud accounts are used only for tasks that require them and are protected with hardware or app-based MFA.

## 7. Devices and remote working

Whizzonby operates a hybrid working model. Devices used for company work must:

- run a supported operating system with automatic security updates enabled;
- use full-disk encryption, a screen lock and a strong login;
- run built-in or approved anti-malware protection;
- not be shared with others while signed in to company services.

Personnel must work securely in shared spaces (screen privacy, no confidential calls in public), use trusted networks or a personal hotspot for confidential work, and report a lost or stolen device immediately so that access can be revoked.

## 8. Secure development and operations

Software we build or operate for ourselves and clients follows these controls:

- source code is held in access-controlled repositories with multi-factor authentication;
- changes are reviewed before release, and automated tests, static analysis and dependency vulnerability checks run before deployment;
- secrets are never committed to source code; they are stored in environment configuration or a secrets manager, and repositories are scanned for accidental secrets;
- applications enforce authentication, role-based access control on every request, input validation and output encoding, and use HTTPS with security headers;
- uploaded files are validated and held in private storage, with malware scanning before release where the service handles uploads;
- production systems are patched regularly; critical security updates are applied as a priority;
- data is backed up, and restoration is tested before a system is relied upon in production.

## 9. Suppliers and cloud services

Cloud providers and other suppliers that process company or client information are assessed before use for security, data location and contractual protections, and recorded in a supplier register. Whizzonby plans to host its platform on Amazon Web Services. Supplier access is limited to what the service requires.

## 10. Incident management

Personnel must report any suspected security incident, such as a lost device, suspicious email, unexpected access or accidental disclosure, to the Chief Technology Officer immediately, at hello@whizzonby.com or directly. The CTO assesses, contains and records the incident, notifies affected clients in line with contracts, and involves the CEO where personal data may be affected so that data protection obligations (see the Data Protection Policy) can be met. Each significant incident is reviewed to prevent recurrence.

## 11. Business continuity

Arrangements for recovering systems and information after disruption are set out in the Business Continuity and Disaster Recovery Policy.

## 12. Training and awareness

All personnel receive security awareness guidance when they join and at least annually, covering phishing, password and device security, handling confidential information and reporting incidents.

## 13. Compliance and breaches

Compliance is checked through periodic access reviews and the annual review of this policy. Breaches of this policy may lead to disciplinary action or termination of a contract, and serious breaches may be reported to the relevant authorities.

## 14. Review

This policy is reviewed at least annually, and after any significant incident or change to the business, by the Chief Technology Officer, and approved by the Chief Executive Officer.
