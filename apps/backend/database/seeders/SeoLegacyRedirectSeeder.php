<?php

namespace Database\Seeders;

use App\Modules\Seo\Models\Redirect;
use Illuminate\Database\Seeder;

/**
 * Imports the reviewed legacy redirect map (docs/deployment/LEGACY_REDIRECT_MAP.md) as INACTIVE
 * rows. None is activated: each needs the owner's confirmation and a live destination first
 * (spec §42: "Do not activate unverified legacy redirects"). Idempotent.
 */
class SeoLegacyRedirectSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['/services/cyber-security-and-digital-resilience', '/services/cybersecurity', 301, 'Legacy service: equivalent service.'],
            ['/services/systems-and-decision-assessment', '/services/digital-transformation', 301, 'Legacy service: closest equivalent (confirm).'],
            ['/services/simulation-and-predictive-modeling', '/services/ai-data', 301, 'Legacy service: closest equivalent (confirm).'],
            ['/services/performance-analysis-system', '/services/ai-data', 301, 'Legacy sport analytics offering (confirm whether it continues).'],
            ['/services/smart-scouting-solutions', '/services', 301, 'Legacy service: no direct equivalent (confirm).'],
            ['/blog', '/insights', 301, 'Legacy blog listing (activate only once Insights has published articles).'],
            ['/privacy-policy', '/privacy', 301, 'Legacy privacy page (activate only once the notice is approved and published).'],
            ['/terms-of-service', '/terms', 301, 'Legacy terms page (activate only once terms are approved and published).'],
            ['/terms-and-conditions', '/terms', 301, 'Legacy terms page (activate only once terms are approved and published).'],
            ['/login', null, 410, 'Legacy public registration retired; staff use the administration panel.'],
            ['/register', null, 410, 'Legacy public registration retired.'],
            ['/forgot-password', null, 410, 'Legacy public registration retired.'],
            ['/blog-grid-2-col-light.html', '/', 301, 'Template leftover on the old site.'],
        ];
        foreach ($rows as [$from, $to, $status, $reason]) {
            if (Redirect::query()->where('source_path', $from)->exists()) {
                continue;
            }
            $r = new Redirect;
            $r->fill(['source_path' => $from, 'destination' => $to, 'status_code' => $status, 'reason' => $reason, 'is_active' => false]);
            $r->origin = 'legacy';
            $r->save();
        }
    }
}
