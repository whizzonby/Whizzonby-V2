<?php

/*
| DRAFT legal notices (Sprint 2 §26). Seeded as type `legal`, status `draft`, review status
| `draft`. They CANNOT be published until a named reviewer marks them approved (enforced in the
| Page model). Text in [square brackets] must be completed with verified facts during review.
|
| The drafts describe the platform's actual processing as implemented in Sprint 2:
|  - enquiry form fields and purposes (App\Modules\Enquiries)
|  - retention defaults from config/whizzonby.php
|  - administrator session cookies on the administration panel only
| Updated in Sprint 6: an essential consent cookie; optional first-party analytics and campaign
| attribution, only after consent (no cookies set by either, no third parties); the newsletter
| (double opt-in) and the shared suppression list.
*/

$draftBanner = '<p><strong>DRAFT, NOT FOR PUBLICATION.</strong> Prepared from the website\'s actual data processing for legal review. Items in [square brackets] must be confirmed. Remove this paragraph once the notice has been approved.</p>';

return [
    [
        'slug' => 'privacy',
        'title' => 'Privacy notice',
        'summary' => 'How Whizzonby collects and uses personal information through this website.',
        'introduction' => 'This notice explains what personal information we collect through this website, why we collect it, how long we keep it and the rights you have.',
        'sections' => [
            ['type' => 'rich_text', 'data' => ['html' => $draftBanner]],
            ['type' => 'rich_text', 'data' => ['heading' => 'Who we are', 'html' => '<p>This website is operated by [registered company name], a company registered in [England and Wales] with company number [number], whose registered office is at [registered office address] ("Whizzonby", "we", "us"). We are the controller of the personal information described in this notice. [ICO registration number, if applicable.]</p><p>You can contact us about this notice or your personal information at [privacy contact email].</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'Information we collect when you contact us', 'html' => '<p>When you submit an enquiry through our contact form, we collect: your name; your organisation (optional); your email address; your telephone number (optional); your country; the type of enquiry; an estimated budget range (optional); an expected start date (optional); and the description you provide. We also record the date and time of the enquiry and the version of this notice that was shown to you.</p><p>To protect the form against abuse, we derive a one-way, keyed code from your internet (IP) address. We do not store the IP address itself, and the code is deleted after [30] days.</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'How we use it and our lawful basis', 'html' => '<ul><li>To respond to your enquiry and, where relevant, to take steps at your request before entering into a contract (UK GDPR Article 6(1)(b)).</li><li>To manage and keep records of business enquiries, and to protect our website from spam and abuse, which are our legitimate interests (Article 6(1)(f)).</li></ul><p>We do not use enquiry information for marketing without your separate consent, and submitting an enquiry does not sign you up to any mailing list.</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'Who we share it with', 'html' => '<p>Enquiries are accessible only to authorised members of our team. We use service providers to host this website and to send email: [hosting provider], [email delivery provider]. They process information on our instructions. [Confirm whether any processing takes place outside the UK and the safeguards used.]</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'How long we keep it', 'html' => '<ul><li>Enquiries identified as spam: deleted after [30] days.</li><li>Closed or answered enquiries: deleted [24 months] after they were last updated, unless they led to a contract, in which case they are kept with the contract records.</li><li>The abuse-prevention code derived from your IP address: deleted after [30] days.</li></ul>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'Your rights', 'html' => '<p>You have the right to request access to, correction of or deletion of your personal information, to object to or restrict its use, and to data portability where applicable. To make a request, contact [privacy contact email]. You also have the right to complain to the Information Commissioner\'s Office (ICO) at <a href="https://ico.org.uk/make-a-complaint/">ico.org.uk</a>.</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'Our newsletter', 'html' => '<p>If you subscribe, we collect your email address, an optional first name and the topics you choose, and we keep a record of your consent (when you gave it, the wording you agreed to and the version of this notice). We send nothing until you confirm by clicking the link we email you. Our lawful basis is your consent (Article 6(1)(a)). You can change your topics or unsubscribe at any time from the link in every email. When you unsubscribe, we keep only a one-way, keyed code derived from your address so that you are never added again by mistake.</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'Website analytics and campaign attribution', 'html' => '<p>Only if you agree in the cookie banner, we count page and article views on our own servers to understand which content is useful. We record the page address, the website that referred you (its name only) and any campaign parameters in the link you followed. We do not record your IP address, device identifiers or anything that identifies you, and we use no third-party analytics. Individual events are deleted after [30] days and kept only as daily totals. If you also agree to marketing cookies, your browser remembers which campaign link brought you here for the current session, and that information is sent with an enquiry you submit. Our lawful basis is your consent; you can change your choice at any time with "Cookie settings" at the bottom of every page.</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'Cookies', 'html' => '<p>See our <a href="/cookies">cookie policy</a> for the cookie that remembers your choice and the optional technologies described above.</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'Changes to this notice', 'html' => '<p>This notice was last updated on [date]. Version: [version identifier, matching ENQUIRY_PRIVACY_NOTICE_VERSION].</p>']],
        ],
    ],
    [
        'slug' => 'cookies',
        'title' => 'Cookie policy',
        'summary' => 'The cookies and similar technologies used on this website.',
        'introduction' => 'This policy explains which cookies this website uses and why.',
        'sections' => [
            ['type' => 'rich_text', 'data' => ['html' => $draftBanner]],
            ['type' => 'rich_text', 'data' => ['heading' => 'Public website', 'html' => '<p>We use no advertising cookies and load no third-party tracking scripts. Fonts and images are served from our own website.</p><ul><li><strong>wz_consent</strong> (strictly necessary, 180 days): remembers your cookie choice and its version, so we can ask again if this policy changes.</li><li><strong>Analytics</strong> (optional, off unless you agree): your browser sends page and article view counts to our own servers. No cookie is set and nothing identifies you.</li><li><strong>Marketing</strong> (optional, off unless you agree): your browser keeps the campaign parameters of the link that brought you here in session storage (cleared when you close the tab), and sends them with an enquiry.</li></ul><p>You can accept or reject optional technologies in the banner, and change your choice at any time with "Cookie settings" at the bottom of every page. Rejecting them does not affect how the website works.</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'Administration area', 'html' => '<p>Our staff administration area uses strictly necessary cookies to keep authorised users signed in securely and to protect forms against cross-site request forgery. These cookies are not used on the public website and are not used for tracking.</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'Managing cookies', 'html' => '<p>You can delete or block cookies through your browser settings. Blocking strictly necessary cookies will prevent the administration area from working.</p>']],
        ],
    ],
    [
        'slug' => 'terms',
        'title' => 'Terms of use',
        'summary' => 'The terms that apply to your use of this website.',
        'introduction' => 'These terms apply to your use of this website. They do not govern any services we provide, which are covered by separate written agreements.',
        'sections' => [
            ['type' => 'rich_text', 'data' => ['html' => $draftBanner]],
            ['type' => 'rich_text', 'data' => ['heading' => 'About us', 'html' => '<p>This website is operated by [registered company name], company number [number], registered office [address].</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'Use of the website', 'html' => '<p>You may use this website for lawful purposes only. You must not attempt to gain unauthorised access to the website, its server or any connected systems, or interfere with its operation.</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'Information on the website', 'html' => '<p>The content on this website is general information about our services. It is not professional advice and does not form an offer or contract. Any engagement is subject to a separate written agreement.</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'Intellectual property', 'html' => '<p>Unless otherwise stated, the content of this website belongs to us or is used under licence. Photographs on this website are licensed stock images and do not depict our staff, offices or clients.</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'Liability', 'html' => '<p>[Limitation of liability wording to be provided by legal review.]</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'Governing law', 'html' => '<p>These terms are governed by the law of [England and Wales], and the courts of [England and Wales] have jurisdiction.</p>']],
        ],
    ],
    [
        'slug' => 'accessibility',
        'title' => 'Accessibility statement',
        'summary' => 'How accessible this website is and how to report problems.',
        'introduction' => 'We want as many people as possible to be able to use this website. This statement explains how accessible it is and what to do if you have difficulty using it.',
        'sections' => [
            ['type' => 'rich_text', 'data' => ['html' => $draftBanner]],
            ['type' => 'rich_text', 'data' => ['heading' => 'Our approach', 'html' => '<p>This website has been designed and built to meet the Web Content Accessibility Guidelines (WCAG) 2.2 at level AA. This includes keyboard navigation, visible focus indicators, sufficient colour contrast, text alternatives for images, accessible form labels and error messages, and support for reduced-motion preferences.</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'How we test', 'html' => '<p>Pages are tested with automated accessibility tools during development, and with manual keyboard testing. [Record the dates and results of manual screen-reader testing before publication.] Automated testing cannot find every accessibility issue, so we do not claim full conformance on that basis alone.</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'Known limitations', 'html' => '<p>[List any known issues identified during testing, or state that none are known at the time of review.]</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'Reporting a problem', 'html' => '<p>If you find a part of this website difficult to use, please contact us at [accessibility contact email]. Tell us the page address and the problem you experienced.</p>']],
            ['type' => 'rich_text', 'data' => ['heading' => 'Preparation of this statement', 'html' => '<p>This statement was prepared on [date] and last reviewed on [date].</p>']],
        ],
    ],
];
