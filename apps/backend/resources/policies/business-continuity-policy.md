## 1. Purpose

This policy sets out how Whizzonby Ltd ("Whizzonby") prepares for, responds to and recovers from disruption, so that we can continue to serve clients and protect information. It covers both business continuity (keeping critical activities running) and disaster recovery (restoring IT systems and data).

## 2. Scope

It applies to all of Whizzonby's critical activities, people, systems and data, and to services we operate for clients unless a client contract sets different requirements.

## 3. Critical activities

| Activity | Why it matters | Maximum tolerable disruption (target) |
|---|---|---|
| Delivering client projects and support | Contractual commitments and client operations | 1 working day |
| Operating client-hosted systems we manage | Client service availability | As agreed in each contract |
| Communication with clients and partners | Coordination and incident updates | Same working day |
| Company website and enquiries | New business and procurement visibility | 3 working days |
| Finance and payroll | Paying people and suppliers | 5 working days |

## 4. Our approach

Because Whizzonby works on a hybrid basis and uses cloud services, the main continuity risks are loss of a key person, loss or theft of a device, an outage of a cloud provider, a cyber attack (including ransomware or account compromise), and loss of data.

We reduce these risks by:

- keeping work in cloud services and company repositories rather than on individual devices, so any person can continue from another device;
- ensuring at least two people can access each critical system, with credentials held securely and multi-factor authentication enabled;
- documenting how our systems and client deployments are built and deployed, using infrastructure-as-code and version control where practical;
- backing up production databases and documents automatically, encrypting backups and holding a copy separately from the primary system;
- testing that backups can be restored before a system is relied on in production, and periodically after that.

## 5. Recovery objectives

For systems Whizzonby operates, our proposed targets are a **Recovery Point Objective of 24 hours or less** (maximum data loss) and a **Recovery Time Objective of 4 hours or less** (time to restore service), unless a client contract requires otherwise. These targets are only treated as met once a restoration test has demonstrated them.

## 6. Response

When a disruption occurs:

1. **Assess:** the first person aware informs the Chief Technology Officer (or the CEO if the CTO is unavailable), who decides whether to invoke this plan.
2. **Protect:** ensure people's safety, then contain the issue (for example, revoke compromised access or isolate affected systems).
3. **Communicate:** inform affected clients promptly with what we know, what we are doing and when we will update them.
4. **Recover:** restore systems from known-good backups and verify data integrity before resuming normal operation.
5. **Review:** record what happened and the lessons learned, and update this plan.

Security incidents are also handled under the Information Security Policy; personal data breaches under the Data Protection Policy.

## 7. Roles

- **Chief Executive Officer:** approves this policy, leads client and stakeholder communication, and makes business decisions during a major disruption.
- **Chief Technology Officer (policy owner):** maintains this plan, leads technical recovery and testing, and keeps contact and system information up to date.

## 8. Testing and review

This plan is tested at least annually through a walkthrough of a realistic scenario and a backup restoration test. It is reviewed after each test, each significant incident, and any significant change to our systems or team.
