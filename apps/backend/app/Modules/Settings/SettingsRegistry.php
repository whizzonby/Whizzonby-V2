<?php

namespace App\Modules\Settings;

/**
 * Code-defined list of every setting the platform knows about.
 *
 * `publishable` is the first of the public API's checks: a key that isn't publishable can
 * never appear in a public response, whatever its database flags say. Internal-only keys
 * belong here with publishable: false.
 *
 * Values are not seeded. Company facts stay empty and unpublished until an administrator
 * enters and verifies them (see the credibility rules in the Sprint 1 specification).
 */
final class SettingsRegistry
{
    public const GROUPS = [
        'branding' => 'Branding',
        'company' => 'Company Information',
        'contact' => 'Contact Details',
        'legal' => 'Legal Information',
        'system' => 'System',
    ];

    /**
     * @return array<string, array{group:string,key:string,label:string,type:string,publishable:bool,help?:string,max?:int}>
     */
    public static function definitions(): array
    {
        $defs = [
            // Branding
            ['branding', 'brand_name', 'Brand name', 'text', true, 'Shown in the site header, footer and page titles.', 64],
            ['branding', 'positioning', 'Positioning statement', 'text', true, 'For example "Technology Consulting & Engineering".', 120],
            ['branding', 'tagline', 'Tagline', 'text', true, null, 120],
            ['branding', 'logo_alt_text', 'Logo alternative text', 'text', true, null, 120],

            // Company
            ['company', 'description', 'Short company description', 'textarea', true, 'Used for default meta descriptions and the footer.', 300],
            ['company', 'country_of_incorporation', 'Country of incorporation', 'text', true, null, 64],

            // Contact
            ['contact', 'general_email', 'General enquiries email', 'email', true, null, 254],
            ['contact', 'procurement_email', 'Procurement enquiries email', 'email', true, 'For buyers and procurement teams. Leave empty if procurement enquiries use the general address.', 254],
            ['contact', 'security_email', 'Security contact email', 'email', true, 'Published in /.well-known/security.txt for vulnerability reports once verified and public.', 254],
            ['contact', 'phone', 'Telephone number', 'tel', true, null, 32],
            ['contact', 'postal_address', 'Postal address', 'textarea', true, 'Only publish an address you can verify and are allowed to use.', 300],

            // Legal
            ['legal', 'legal_name', 'Registered legal name', 'text', true, null, 160],
            ['legal', 'company_number', 'Companies House registration number', 'text', true, null, 16],
            ['legal', 'registered_office', 'Registered office address', 'textarea', true, null, 300],
            ['legal', 'vat_number', 'VAT registration number', 'text', true, null, 20],
            ['legal', 'ico_registration', 'ICO data protection registration number', 'text', true, null, 20],

            // System (never public)
            ['system', 'enquiry_notification_email', 'Enquiry notification recipient (internal)', 'email', false, 'New website enquiries are emailed here, but only once this address is verified. Never shown publicly.', 254],
            ['system', 'admin_notice', 'Administration notice banner', 'text', false, 'Shown to signed-in administrators only.', 200],
        ];

        $out = [];
        foreach ($defs as [$group, $key, $label, $type, $publishable, $help, $max]) {
            $out["{$group}.{$key}"] = array_filter([
                'group' => $group, 'key' => $key, 'label' => $label, 'type' => $type,
                'publishable' => $publishable, 'help' => $help, 'max' => $max,
            ], fn ($v) => $v !== null);
        }

        return $out;
    }

    /** @return array{group:string,key:string,label:string,type:string,publishable:bool,help?:string,max?:int}|null */
    public static function get(string $group, string $key): ?array
    {
        return self::definitions()["{$group}.{$key}"] ?? null;
    }

    /** A verified, non-empty value regardless of public visibility (for internal routing such as email recipients). */
    public static function verifiedValue(string $group, string $key): mixed
    {
        $setting = Models\SiteSetting::query()->where(['group' => $group, 'key' => $key, 'is_verified' => true])->first();

        return filled($setting?->value) ? $setting->value : null;
    }

    public static function isPublishable(string $group, string $key): bool
    {
        return (bool) (self::get($group, $key)['publishable'] ?? false);
    }
}
