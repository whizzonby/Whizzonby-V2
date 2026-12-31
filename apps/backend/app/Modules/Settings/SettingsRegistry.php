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
            // Sprint 4: supplier profile. Each fact is verified and published individually.
            ['company', 'website', 'Corporate website', 'url', true, 'The official website address, e.g. https://whizzonby.com.', 120],
            ['company', 'intended_markets', 'Intended geographic markets', 'textarea', true, 'Markets you intend to serve, e.g. "United Kingdom; West Africa". Describe intentions, not existing contracts.', 300],

            // Contact
            ['contact', 'general_email', 'General enquiries email', 'email', true, null, 254],
            ['contact', 'procurement_email', 'Procurement enquiries email', 'email', true, 'For buyers and procurement teams. Leave empty if procurement enquiries use the general address.', 254],
            ['contact', 'security_email', 'Security contact email', 'email', true, 'Published in /.well-known/security.txt for vulnerability reports once verified and public.', 254],
            ['contact', 'procurement_contact', 'Procurement contact (role or team)', 'text', true, 'For example "Bid and procurement team". Avoid publishing a personal name unless that person agrees.', 120],
            ['contact', 'phone', 'Telephone number', 'tel', true, null, 32],
            ['contact', 'postal_address', 'Postal address', 'textarea', true, 'Only publish an address you can verify and are allowed to use.', 300],

            // Legal
            ['legal', 'legal_name', 'Registered legal name', 'text', true, null, 160],
            ['legal', 'trading_name', 'Trading name', 'text', true, 'Only if it differs from the registered legal name.', 160],
            ['legal', 'company_type', 'Company type', 'text', true, 'As shown at Companies House, e.g. "Private limited company".', 80],
            ['legal', 'company_number', 'Companies House registration number', 'text', true, null, 16],
            ['legal', 'registered_office', 'Registered office address', 'textarea', true, null, 300],
            ['legal', 'vat_number', 'VAT registration number', 'text', true, null, 20],
            ['legal', 'ico_registration', 'ICO data protection registration number', 'text', true, null, 20],

            // System (never public)
            ['system', 'enquiry_notification_email', 'Enquiry notification recipient (internal)', 'email', false, 'New website enquiries are emailed here, but only once this address is verified. Never shown publicly.', 254],
            ['system', 'procurement_notification_email', 'Procurement notification recipient (internal)', 'email', false, 'Procurement enquiries and document requests are emailed here once verified. If empty, the enquiry notification recipient is used. Never shown publicly.', 254],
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
