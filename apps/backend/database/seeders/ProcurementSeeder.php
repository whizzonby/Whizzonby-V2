<?php

namespace Database\Seeders;

use App\Modules\Content\Models\NavigationItem;
use App\Modules\Content\Models\NavigationMenu;
use App\Modules\Procurement\Enums\Applicability;
use App\Modules\Procurement\Enums\ComplianceBasis;
use App\Modules\Procurement\Enums\ReadinessCategory as C;
use App\Modules\Procurement\Enums\ReadinessStatus;
use App\Modules\Procurement\Models\CapabilityStatementTemplate;
use App\Modules\Procurement\Models\ComplianceTopic;
use App\Modules\Procurement\Models\ReadinessRequirement;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 4 structural procurement data. Safe in every environment and safe to re-run (it only
 * creates missing rows and never overwrites edits):
 *
 * - The seven capability statement templates (defaults only; nothing is generated or approved).
 * - The internal readiness checklist. Every item starts as **Missing** or **Under assessment**:
 *   these are outstanding requirements, not claims. Sources: docs/business/PROCUREMENT_RESEARCH.md.
 * - Draft compliance statements describing controls that demonstrably exist in this platform.
 *   They are Draft (unpublished) until an administrator reviews and approves them.
 *
 * - The Procurement navigation menu and a footer link (pages without content are dropped automatically).
 *
 * No registrations, credentials, insurance policies, documents or opportunities are seeded.
 *
 *   php artisan db:seed --class=ProcurementSeeder
 */
class ProcurementSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $this->templates();
            $this->readiness();
            $this->compliance();
            $this->navigation();
        });
    }

    private function templates(): void
    {
        $all = ['software-engineering', 'mobile-app-development', 'cloud-devops', 'cybersecurity', 'ai-data', 'digital-transformation', 'managed-services'];
        $templates = [
            ['corporate', 'Corporate Capability Statement', 'Procurement teams, institutional buyers and prospective clients',
                'A concise overview of the company and all core services.', $all, [],
                'Whizzonby is a technology consulting and engineering company. We design, build, secure and support software, cloud infrastructure and digital services for organisations that need dependable technology.'],
            ['public-sector', 'Public Sector Capability Statement', 'Public-sector buyers, local authorities and their procurement teams',
                'Services most relevant to public bodies, with an emphasis on accessibility, security and maintainability.',
                ['software-engineering', 'cloud-devops', 'cybersecurity', 'digital-transformation'], ['government-public-sector', 'education', 'healthcare'],
                'We help public bodies modernise services and replace ageing systems with accessible, secure software that their teams can maintain.'],
            ['international-development', 'International Development Capability Statement', 'Development programmes, NGOs and international organisations',
                'Services for programme management, data collection and reporting in low-bandwidth and multi-country settings.',
                ['software-engineering', 'mobile-app-development', 'ai-data', 'managed-services'], ['international-development'],
                'We build reliable systems for programme management, data collection and reporting, designed for low-bandwidth environments and protective of the people they serve.'],
            ['software-engineering', 'Software Engineering Capability Statement', 'Organisations commissioning bespoke software, platforms or APIs',
                'Software and mobile engineering in more depth.', ['software-engineering', 'mobile-app-development'], [],
                'We engineer bespoke applications, platforms and APIs around how an organisation works, with maintainability and security considered from the first line of code.'],
            ['cloud-devops', 'Cloud and DevOps Capability Statement', 'Teams planning cloud adoption, migration or operational improvement',
                'Cloud architecture, infrastructure as code and delivery pipelines.', ['cloud-devops', 'managed-services'], [],
                'We design cloud architecture, infrastructure as code and delivery pipelines that make releases routine and systems easier to run.'],
            ['cybersecurity', 'Cybersecurity Capability Statement', 'Organisations seeking security reviews, hardening or secure development support',
                'Security engineering services. It lists no certifications unless they are verified.', ['cybersecurity', 'cloud-devops'], [],
                'We carry out security reviews, cloud and infrastructure hardening, and secure development support focused on reducing real risk.'],
            ['technology-partnership', 'Technology Partnership Profile', 'Prime contractors and technology partners considering subcontracting or teaming',
                'How Whizzonby can contribute specialist engineering to joint bids and partner-led delivery.', $all, [],
                'We contribute specialist software, cloud and security engineering to partner-led programmes, as a subcontractor or as part of a joint bid.'],
        ];
        foreach ($templates as $i => [$key, $name, $audience, $description, $services, $industries, $focus]) {
            CapabilityStatementTemplate::query()->firstOrCreate(['key' => $key], [
                'name' => $name, 'audience' => $audience, 'description' => $description, 'focus' => $focus,
                'default_service_slugs' => $services, 'default_industry_slugs' => $industries, 'is_active' => true, 'display_order' => $i,
            ]);
        }
    }

    private function readiness(): void
    {
        $gov = 'https://www.gov.uk/government/publications/procurement-act-2023-short-guides/how-to-register-your-organisation-and-find-your-unique-identifier-a-guide-for-suppliers-html';
        // [title, category, description, context, applicability, source]
        $items = [
            ['Verified legal name, company number and registered office', C::CorporateInformation, 'Enter and verify the company facts in Company Settings, checked against Companies House.', 'Asked for by almost every buyer; also needed for capability statements.', Applicability::Applicable, 'https://find-and-update.company-information.service.gov.uk/'],
            ['Procurement contact address', C::ProcurementContacts, 'A monitored procurement mailbox, verified in Company Settings, and an internal notification recipient.', 'Shown on the supplier profile and capability statements.', Applicability::Applicable, null],
            ['Central Digital Platform (Find a Tender) registration', C::SupplierRegistrations, 'Register the organisation, obtain the unique identifier and complete core supplier information.', 'Required before taking part in most procurements under the Procurement Act 2023 (England, Wales, Northern Ireland).', Applicability::Applicable, $gov],
            ['UN Global Marketplace (Basic level) registration', C::SupplierRegistrations, 'Free Basic-level registration if UN opportunities are pursued.', 'International development and UN procurement.', Applicability::UnderAssessment, 'https://help.ungm.org/hc/en-us/articles/360013220820-What-are-the-registration-levels-used-by-organizations-on-UNGM'],
            ['ICO data protection fee', C::DataProtection, 'Confirm whether the fee applies and record the registration number if so.', 'Buyers commonly ask for it; it is a legal requirement for most controllers.', Applicability::UnderAssessment, 'https://ico.org.uk/for-organisations/data-protection-fee/'],
            ['Cyber Essentials (or Cyber Essentials Plus)', C::Certifications, 'Independent certification, renewed annually. Decide whether to pursue it.', 'Expected by in-scope UK central government buyers for contracts involving personal data or OFFICIAL systems (PPN 014).', Applicability::UnderAssessment, 'https://assets.publishing.service.gov.uk/media/67af78c8a75f02dffca29bd8/PPN_014_Cyber_essentials_scheme.pdf'],
            ['Professional indemnity insurance', C::Insurance, 'Obtain or confirm cover; record provider, limit and expiry privately.', 'Frequently a condition of contract for consultancy and software services. Levels vary per tender.', Applicability::UnderAssessment, null],
            ['Public liability insurance', C::Insurance, 'Obtain or confirm cover where on-site work is expected.', 'Often requested; applicability depends on the work.', Applicability::UnderAssessment, null],
            ["Employers' liability insurance", C::Insurance, 'Usually a legal requirement once the company employs staff.', 'Applicability depends on employment status.', Applicability::UnderAssessment, null],
            ['Information security policy (approved)', C::InformationSecurity, 'A short, accurate policy describing controls that actually operate, approved by the owner.', 'Requested in most selection questionnaires.', Applicability::Applicable, null],
            ['Data protection policy and privacy notice (approved)', C::DataProtection, 'Legal review of the draft privacy notice; an internal data protection policy.', 'Requested for any contract involving personal data.', Applicability::Applicable, null],
            ['Business continuity approach', C::BusinessContinuity, 'Document backup, recovery and continuity arrangements that are actually in place.', 'Common in public-sector questionnaires.', Applicability::Applicable, null],
            ['Quality assurance approach', C::EngineeringQuality, 'Describe the engineering quality process (code review, automated testing, release controls).', 'Common in technical evaluations.', Applicability::Applicable, null],
            ['Accessibility statement and policy', C::Accessibility, 'Complete the manual accessibility review and publish an accurate statement.', 'UK public-sector digital services must meet accessibility regulations; buyers ask suppliers about their approach.', Applicability::Applicable, null],
            ['Social value commitments', C::SocialValue, 'Prepare realistic, measurable commitments for tenders that score social value (PPN 002). A general policy does not score.', 'Above-threshold central government procurements.', Applicability::UnderAssessment, 'https://www.gov.uk/government/publications/ppn-002-taking-account-of-social-value-in-the-award-of-contracts/ppn-002-guide-to-using-the-social-value-model-html'],
            ['Environmental commitments', C::Environmental, 'Decide what, if anything, can honestly be committed to.', 'Sometimes requested; size-dependent.', Applicability::UnderAssessment, null],
            ['Financial statements or accounts', C::Financial, 'Latest filed accounts, or an explanation if the company is newly incorporated.', 'Economic and financial standing is part of core supplier information.', Applicability::Applicable, null],
            ['At least one verified, published case study', C::CaseStudies, 'Complete verification of a portfolio candidate (see PORTFOLIO_APPROVAL_REGISTER.md).', 'Buyers expect relevant experience; nothing can be claimed until verified.', Applicability::Applicable, null],
            ['Approved corporate capability statement', C::CapabilityStatements, 'Generate, review, approve and publish the corporate capability statement.', 'The most requested supplier document.', Applicability::Applicable, null],
            ['Anti-bribery and modern slavery position', C::CorporateInformation, 'Confirm which statements apply (a modern slavery statement is mandatory only above a turnover threshold).', 'Exclusion grounds and buyer questionnaires.', Applicability::UnderAssessment, null],
        ];
        foreach ($items as $i => [$title, $category, $description, $context, $applicability, $source]) {
            ReadinessRequirement::query()->firstOrCreate(['title' => $title], [
                'category' => $category, 'description' => $description, 'procurement_context' => $context,
                'applicability' => $applicability, 'status' => ReadinessStatus::Missing, 'source_url' => $source, 'display_order' => $i,
            ]);
        }
    }

    /**
     * Shows the Procurement header menu (created hidden in Sprint 2) with its sub-pages, and adds
     * a footer link. Sub-pages without published content are dropped automatically by
     * PublicNavigation, so the menu never links to an empty page.
     */
    private function navigation(): void
    {
        $header = NavigationMenu::query()->where('key', NavigationMenu::HEADER)->first();
        $root = $header?->items()->whereNull('parent_id')->where('url', '/procurement')->first();
        if ($header !== null && $root !== null && ! $root->children()->exists()) {
            $root->update(['is_visible' => true]);
            $children = [
                ['Procurement overview', '/procurement'], ['Supplier profile', '/procurement/supplier-profile'],
                ['Corporate capabilities', '/procurement/capabilities'], ['Document library', '/procurement/documents'],
                ['Compliance & assurance', '/procurement/compliance'], ['Tender collaboration', '/procurement/tender-collaboration'],
                ['Procurement enquiry', '/procurement/enquiry'],
            ];
            foreach ($children as $i => [$label, $url]) {
                NavigationItem::query()->create([
                    'navigation_menu_id' => $header->id, 'parent_id' => $root->id, 'label' => $label,
                    'link_type' => NavigationItem::LINK_URL, 'url' => $url, 'sort_order' => $i, 'is_visible' => true,
                ]);
            }
        }

        // Only once ContentSeeder has built the footer: it seeds the footer (including the legal
        // links) only while the footer is empty, so adding this link first would suppress them.
        // ContentSeeder calls this seeder again at the end, so the link is added on a fresh install.
        $footer = NavigationMenu::query()->where('key', NavigationMenu::FOOTER)->first();
        if ($footer !== null && $footer->items()->exists() && ! $footer->items()->where('url', '/procurement')->exists()) {
            NavigationItem::query()->create([
                'navigation_menu_id' => $footer->id, 'label' => 'Procurement', 'link_type' => NavigationItem::LINK_URL,
                'url' => '/procurement', 'sort_order' => 27, 'is_visible' => true,
            ]);
        }
    }

    private function compliance(): void
    {
        $topics = [
            ['information-security', 'Information security approach', ComplianceBasis::ImplementedControl,
                'How we protect the systems we operate, described from controls that are in place rather than from certification.',
                '<p>Our own platform is built with security controls that we operate and test:</p><ul><li>Multi-factor authentication for every administrator.</li><li>Role-based access with separate permissions for editing, approval and publication.</li><li>An audit log of administrative actions and security events.</li><li>Private storage for confidential files, served only after an authorisation check.</li><li>Encrypted connections and strict security headers.</li></ul><p>This describes controls, not a certification. Any independently issued certification is listed separately once verified.</p>'],
            ['data-protection', 'Data protection', ComplianceBasis::InternalCommitment,
                'How we handle personal data in our own services: collect only what is needed, restrict access, and keep it only as long as necessary.',
                '<p>Personal data submitted through our website is used only to respond to the request it came with. Access is limited to the staff who handle those requests, and records are deleted according to a documented retention schedule.</p>'],
            ['accessibility', 'Accessibility', ComplianceBasis::ImplementedControl,
                'We design and test our digital services against WCAG 2.2 level AA.',
                '<p>Our website is tested with automated accessibility checks and keyboard testing as part of every release. Manual screen-reader testing is part of our pre-launch review. We do not claim full conformance on the basis of automated testing alone.</p>'],
            ['engineering-quality', 'Engineering quality', ComplianceBasis::ImplementedControl,
                'Code review, automated testing and controlled releases are part of how we build software.',
                '<p>Changes are covered by automated tests, static analysis and code style checks before release, and production builds are verified before they are deployed.</p>'],
        ];
        foreach ($topics as $i => [$key, $title, $basis, $summary, $body]) {
            ComplianceTopic::query()->firstOrCreate(['key' => $key], [
                'title' => $title, 'basis' => $basis, 'summary' => $summary, 'body' => $body, 'display_order' => $i,
            ]);
        }
    }
}
