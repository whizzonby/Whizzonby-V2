<?php

/*
| Company policy documents (prepared at the owner's request, 31 December 2026). Each entry is
| rendered from resources/policies/{slug}.md into the procurement document library by
| `php artisan procurement:policy-documents`. Facts used: verified company details, team of 2–4
| working hybrid, no certifications, no insurance and ICO registration pending (owner answers).
| Owner/approver names are configured in config('whizzonby.policies').
|
| visibility: public = downloadable once published; on_request = buyers request access;
| internal = never listed publicly.
*/

return [
    ['slug' => 'information-security-policy', 'title' => 'Information Security Policy', 'category' => 'policy', 'visibility' => 'on_request', 'owner' => 'cto',
        'summary' => 'How Whizzonby protects the confidentiality, integrity and availability of company and client information.'],
    ['slug' => 'data-protection-policy', 'title' => 'Data Protection Policy', 'category' => 'policy', 'visibility' => 'public', 'owner' => 'ceo',
        'summary' => 'How Whizzonby complies with UK GDPR and the Data Protection Act 2018.'],
    ['slug' => 'accessibility-policy', 'title' => 'Accessibility Policy', 'category' => 'policy', 'visibility' => 'public', 'owner' => 'cto',
        'summary' => 'Our commitment to WCAG 2.2 AA for our website and the services we build.'],
    ['slug' => 'acceptable-use-policy', 'title' => 'Acceptable Use Policy', 'category' => 'policy', 'visibility' => 'on_request', 'owner' => 'cto',
        'summary' => 'Rules for using Whizzonby and client systems, accounts, devices and information.'],
    ['slug' => 'anti-bribery-policy', 'title' => 'Anti-Bribery and Corruption Policy', 'category' => 'policy', 'visibility' => 'public', 'owner' => 'ceo',
        'summary' => 'Zero tolerance of bribery and corruption, in line with the Bribery Act 2010.'],
    ['slug' => 'modern-slavery-statement', 'title' => 'Modern Slavery Statement', 'category' => 'policy', 'visibility' => 'public', 'owner' => 'ceo',
        'summary' => 'Voluntary statement on preventing modern slavery in our business and supply chains.'],
    ['slug' => 'equality-diversity-inclusion-policy', 'title' => 'Equality, Diversity and Inclusion Policy', 'category' => 'policy', 'visibility' => 'public', 'owner' => 'ceo',
        'summary' => 'Our commitment to equal opportunity and an inclusive workplace under the Equality Act 2010.'],
    ['slug' => 'whistleblowing-policy', 'title' => 'Whistleblowing Policy', 'category' => 'policy', 'visibility' => 'on_request', 'owner' => 'ceo',
        'summary' => 'How to raise concerns about wrongdoing safely, and how they are handled.'],
    ['slug' => 'supplier-code-of-conduct', 'title' => 'Supplier Code of Conduct', 'category' => 'policy', 'visibility' => 'public', 'owner' => 'ceo',
        'summary' => 'The standards we expect of our suppliers, subcontractors and partners.'],
    ['slug' => 'business-continuity-policy', 'title' => 'Business Continuity and Disaster Recovery Policy', 'category' => 'assurance', 'visibility' => 'on_request', 'owner' => 'cto',
        'summary' => 'How we keep critical activities running and recover systems and data after disruption.'],
    ['slug' => 'quality-management-policy', 'title' => 'Quality Management Policy', 'category' => 'assurance', 'visibility' => 'public', 'owner' => 'cto',
        'summary' => 'How we make sure our software, advice and services meet client requirements.'],
    ['slug' => 'environmental-sustainability-policy', 'title' => 'Environmental and Sustainability Policy', 'category' => 'policy', 'visibility' => 'public', 'owner' => 'ceo',
        'summary' => 'Our environmental commitments and plan for measuring and reducing carbon emissions.'],
    ['slug' => 'health-and-safety-policy', 'title' => 'Health and Safety Policy', 'category' => 'policy', 'visibility' => 'public', 'owner' => 'ceo',
        'summary' => 'Our arrangements for safe and healthy hybrid, home, co-working and client-site work.'],
];
