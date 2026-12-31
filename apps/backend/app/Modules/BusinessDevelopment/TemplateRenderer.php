<?php

namespace App\Modules\BusinessDevelopment;

use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use App\Modules\BusinessDevelopment\Models\CommunicationTemplate;
use App\Modules\BusinessDevelopment\Models\Contact;
use App\Modules\BusinessDevelopment\Models\Organisation;
use App\Modules\Identity\Models\User;
use App\Modules\Settings\SettingsRegistry;

/**
 * Fills email templates from a fixed list of placeholders (spec §20).
 *
 * - Only the placeholders below exist; anything else in {{ }} is left visible and reported.
 * - Company values come only from **verified** company settings. A missing value is never
 *   invented: it is left as "[missing: …]" and blocks sending until someone fills it in.
 * - Templates and values are plain text. Bodies are shown and sent as text (escaped when
 *   displayed), so user-provided values can't inject markup.
 */
class TemplateRenderer
{
    public const PLACEHOLDERS = [
        'contact.first_name' => 'Contact first name',
        'contact.full_name' => 'Contact full name',
        'contact.job_title' => 'Contact job title',
        'organisation.name' => 'Organisation name',
        'opportunity.title' => 'Opportunity title',
        'opportunity.reference' => 'Opportunity reference',
        'sender.name' => 'Your name',
        'company.brand_name' => 'Company brand name (verified)',
        'company.legal_name' => 'Registered legal name (verified)',
        'company.website' => 'Company website (verified)',
        'company.general_email' => 'General contact email (verified)',
    ];

    /** @return array{subject:string, body:string, missing:list<string>, unknown:list<string>} */
    public function render(CommunicationTemplate $template, ?Contact $contact, ?Organisation $organisation, ?CommercialOpportunity $opportunity, User $sender): array
    {
        $values = [
            'contact.first_name' => $contact?->first_name,
            'contact.full_name' => $contact?->full_name,
            'contact.job_title' => $contact?->job_title,
            'organisation.name' => $organisation->name ?? $contact?->organisation?->name,
            'opportunity.title' => $opportunity?->title,
            'opportunity.reference' => $opportunity?->reference,
            'sender.name' => $sender->name,
            'company.brand_name' => SettingsRegistry::verifiedValue('branding', 'brand_name'),
            'company.legal_name' => SettingsRegistry::verifiedValue('legal', 'legal_name'),
            'company.website' => SettingsRegistry::verifiedValue('company', 'website'),
            'company.general_email' => SettingsRegistry::verifiedValue('contact', 'general_email'),
        ];
        $missing = [];
        $unknown = [];
        $fill = function (string $text) use ($values, &$missing, &$unknown): string {
            return (string) preg_replace_callback('/\{\{\s*([a-z_.]+)\s*\}\}/', function (array $m) use ($values, &$missing, &$unknown) {
                $key = $m[1];
                if (! array_key_exists($key, $values)) {
                    $unknown[] = $key;

                    return $m[0];
                }
                $v = $values[$key];
                if (! is_string($v) || trim($v) === '') {
                    $missing[] = $key;

                    return "[missing: {$key}]";
                }

                return trim(str_replace(["\r", "\n"], ' ', $v));
            }, $text);
        };

        return [
            'subject' => $fill($template->subject),
            'body' => $fill($template->body),
            'missing' => array_values(array_unique($missing)),
            'unknown' => array_values(array_unique($unknown)),
        ];
    }
}
