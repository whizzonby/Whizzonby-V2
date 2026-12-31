<?php

namespace Database\Seeders;

use App\Modules\BusinessDevelopment\Enums\TemplatePurpose;
use App\Modules\BusinessDevelopment\Models\CommunicationTemplate;
use App\Modules\Identity\Approvals\ApprovalDomain;
use App\Modules\Identity\Approvals\ApprovalPolicy;
use Illuminate\Database\Seeder;

/**
 * Sprint 5 structural data, safe everywhere and safe to re-run (creates missing rows only, never
 * overwrites edits):
 *
 * - The ten draft business development email templates (spec §20). They use controlled
 *   placeholders only and make no claims about clients, contracts or certifications. Every
 *   message is reviewed by a person before it can be sent.
 * - One approval policy row per domain, with four-eyes OFF (a one-person team can't separate
 *   duties). Self-approval is recorded and shown while it is off (ADR-040).
 *
 * No organisations, contacts, leads, opportunities, proposals or contracts are seeded.
 */
class CrmSeeder extends Seeder
{
    public function run(): void
    {
        foreach (ApprovalDomain::cases() as $domain) {
            if (! ApprovalPolicy::query()->where('domain', $domain->value)->exists()) {
                $p = new ApprovalPolicy;
                $p->domain = $domain;
                $p->four_eyes = false;
                $p->separate_publisher = false;
                $p->save();
            }
        }

        $sign = "\n\nKind regards,\n{{ sender.name }}\n{{ company.brand_name }}";
        $templates = [
            ['enquiry_acknowledgement', 'Enquiry acknowledgement', TemplatePurpose::EnquiryResponse,
                'Your enquiry to {{ company.brand_name }}',
                "Dear {{ contact.first_name }},\n\nThank you for getting in touch about your requirements. I'm reviewing the details you sent and will reply with next steps shortly. If there is anything you'd like to add in the meantime, just reply to this email.".$sign],
            ['introduction', 'Introduction to Whizzonby', TemplatePurpose::ExistingBusiness,
                'Introduction: {{ company.brand_name }}',
                "Dear {{ contact.first_name }},\n\nFollowing our recent conversation, here is a short introduction. We are a technology consulting and engineering company: we design, build, secure and support software and cloud systems. You can read more about our services at {{ company.website }}.\n\nI'd welcome the chance to understand your priorities and whether we could help.".$sign],
            ['discovery_invitation', 'Discovery meeting invitation', TemplatePurpose::ExistingBusiness,
                'Discovery discussion: {{ opportunity.title }}',
                "Dear {{ contact.first_name }},\n\nThank you for your interest. A short discovery discussion would help us understand your objectives, constraints and timescales before suggesting an approach. Would any of the following times suit you? [add times]\n\nThe discussion is free of charge and doesn't commit you to anything.".$sign],
            ['discovery_follow_up', 'Follow-up after discovery', TemplatePurpose::ExistingBusiness,
                'Following our discussion: {{ opportunity.title }}',
                "Dear {{ contact.first_name }},\n\nThank you for your time today. As agreed, here is a summary of what we discussed and the next steps:\n\n[summary]\n\nPlease let me know if I have misunderstood anything.".$sign],
            ['proposal_submission', 'Proposal submission', TemplatePurpose::ExistingBusiness,
                'Proposal: {{ opportunity.title }}',
                "Dear {{ contact.first_name }},\n\nPlease find attached our proposal for {{ opportunity.title }}. It sets out our understanding of your requirements, the proposed approach, timescales and commercial terms.\n\nI'd be happy to walk you through it and answer any questions.".$sign],
            ['proposal_follow_up', 'Proposal follow-up', TemplatePurpose::ExistingBusiness,
                'Our proposal for {{ opportunity.title }}',
                "Dear {{ contact.first_name }},\n\nI wanted to check that you received our proposal and to ask whether you have any questions or would like anything clarified.".$sign],
            ['partnership_introduction', 'Partnership introduction', TemplatePurpose::Partnership,
                'Exploring a partnership with {{ organisation.name }}',
                "Dear {{ contact.first_name }},\n\nI'm writing to explore whether there is scope for {{ organisation.name }} and {{ company.brand_name }} to work together. We provide specialist software, cloud and security engineering and are interested in partnerships where our capabilities complement yours.\n\nWould you be open to a short call?".$sign],
            ['tender_collaboration', 'Tender collaboration introduction', TemplatePurpose::Partnership,
                'Collaboration on {{ opportunity.title }}',
                "Dear {{ contact.first_name }},\n\nWe noticed the opportunity {{ opportunity.title }} and wondered whether {{ organisation.name }} might be interested in collaborating on a response, for example with {{ company.brand_name }} providing specialist engineering capacity.\n\nIf useful, I can share a short summary of our relevant capabilities.".$sign],
            ['information_request', 'Request for additional information', TemplatePurpose::ExistingBusiness,
                'Further information: {{ opportunity.title }}',
                "Dear {{ contact.first_name }},\n\nTo prepare an accurate response, it would help to have a little more information about:\n\n[questions]\n\nThank you in advance.".$sign],
            ['closure_acknowledgement', 'Opportunity closure acknowledgement', TemplatePurpose::ExistingBusiness,
                'Thank you: {{ opportunity.title }}',
                "Dear {{ contact.first_name }},\n\nThank you for letting us know your decision on {{ opportunity.title }}, and for the time you gave us. If you're able to share any feedback, it would help us improve. We'd be glad to stay in touch.".$sign],
        ];
        foreach ($templates as [$key, $name, $purpose, $subject, $body]) {
            if (CommunicationTemplate::query()->where('key', $key)->exists()) {
                continue;
            }
            $t = new CommunicationTemplate;
            $t->fill(['name' => $name, 'purpose' => $purpose, 'subject' => $subject, 'body' => $body, 'is_active' => true]);
            $t->key = $key;
            $t->save();
        }
    }
}
