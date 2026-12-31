<?php

namespace App\Modules\Procurement\Console;

use App\Modules\Content\Models\Service;
use App\Modules\Content\PublicContent;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Procurement\CapabilityStatements;
use App\Modules\Procurement\Models\CapabilityStatementTemplate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Renders development-only sample capability statements for visual QA (Sprint 4 §47).
 *
 *   php artisan procurement:sample-statements --out=../../docs/screenshots/sprint-4/pdfs
 *
 * Uses the real templates, published services and industries, plus clearly labelled fixture
 * company facts, projects and credentials. Every page carries a "DEVELOPMENT SAMPLE" watermark.
 * Two extra samples stress the layout: very long descriptions, and every optional field missing.
 * Nothing is stored in the database.
 */
class SampleStatements extends Command
{
    protected $signature = 'procurement:sample-statements {--out= : Output directory}';

    protected $description = 'Render watermarked development sample capability statements for visual review (not available in production)';

    private const WATERMARK = 'DEVELOPMENT SAMPLE';

    public function handle(CapabilityStatements $statements, PublicContent $content): int
    {
        if (app()->isProduction()) {
            $this->error('Sample statements are never generated in production.');

            return self::FAILURE;
        }
        $out = (string) ($this->option('out') ?: storage_path('app/private/sample-statements'));
        File::ensureDirectoryExists($out);

        foreach (CapabilityStatementTemplate::query()->orderBy('display_order')->get() as $t) {
            $snapshot = $this->snapshot($t, $content, ['projects' => in_array($t->key, ['corporate', 'public-sector', 'international-development', 'software-engineering'], true)]);
            $this->write($out, "capability-statement-{$t->key}.pdf", $statements->render($snapshot, now()->format('j F Y'), self::WATERMARK));
        }

        // Stress test: long text everywhere.
        $corporate = CapabilityStatementTemplate::query()->where('key', 'corporate')->firstOrFail();
        $long = $this->snapshot($corporate, $content, ['projects' => true]);
        $long['title'] = '[DEV FIXTURE] Capability Statement with Deliberately Long Titles and Descriptions to Test Wrapping';
        $long['positioning'] = str_repeat('This deliberately long positioning paragraph tests how the layout handles extended text without clipping or overlapping. ', 6);
        $long['methodology'] = str_repeat('A long methodology paragraph that wraps across many lines to check spacing, page breaks and readability in the PDF output. ', 5)."\n\n".str_repeat('A second paragraph of similar length. ', 8);
        foreach ($long['services'] as &$svc) {
            $svc['summary'] .= ' '.str_repeat('Additional descriptive text to lengthen the service summary for layout testing. ', 3);
        }
        unset($svc);
        $this->write($out, 'capability-statement-stress-long-content.pdf', $statements->render($long, now()->format('j F Y'), self::WATERMARK));

        // Stress test: every optional field missing (only the essentials).
        $minimal = $this->snapshot($corporate, $content, ['projects' => false]);
        $minimal['positioning'] = null;
        $minimal['methodology'] = null;
        $minimal['security_quality'] = null;
        $minimal['industries'] = [];
        $minimal['technologies'] = [];
        $minimal['credentials'] = [];
        $minimal['services'] = array_slice($minimal['services'], 0, 1);
        $minimal['company'] = array_intersect_key($minimal['company'], array_flip(['brand_name', 'legal_name', 'description']));
        $minimal['contact'] = ['email' => 'procurement@example.test'];
        $this->write($out, 'capability-statement-stress-missing-optional.pdf', $statements->render($minimal, now()->format('j F Y'), self::WATERMARK));

        return self::SUCCESS;
    }

    /**
     * @param  array{projects:bool}  $options
     * @return array<string,mixed>
     */
    private function snapshot(CapabilityStatementTemplate $t, PublicContent $content, array $options): array
    {
        $services = [];
        foreach (Service::query()->published()->whereIn('slug', $t->default_service_slugs ?? [])->orderBy('display_order')->get() as $s) {
            $detail = $content->service($s->slug);
            $services[] = [
                'title' => $s->title,
                'summary' => $s->summary,
                'capabilities' => array_slice(array_map(fn ($c) => is_array($c) ? (string) ($c['title'] ?? '') : (string) $c, $detail['capabilities'] ?? []), 0, 5),
            ];
        }
        $industries = Industry::query()->published()->whereIn('slug', $t->default_industry_slugs ?: ['government-public-sector', 'international-development', 'education'])
            ->orderBy('display_order')->get()->map(fn (Industry $i) => ['title' => $i->title, 'summary' => $i->summary])->all();

        return [
            'template' => ['key' => $t->key, 'name' => $t->name],
            'title' => '[DEV FIXTURE] '.$t->name,
            'audience' => $t->audience,
            'positioning' => $t->focus,
            'methodology' => "We begin with a short discovery to agree outcomes, constraints and risks, then deliver in small, tested increments with regular demonstrations of working software.\n\nEach release is reviewed and documented, and handed over with the information needed to operate and support it.",
            'security_quality' => 'Security and quality are part of delivery: peer code review, automated tests, dependency and configuration checks, least-privilege access and recorded release approvals.',
            'company' => [
                'brand_name' => 'Whizzonby',
                'description' => '[DEV FIXTURE] A technology consulting and engineering company that designs, builds, secures and supports software and cloud systems.',
                'legal_name' => '[DEV FIXTURE] Whizzonby Example Ltd',
                'company_type' => 'Private limited company',
                'company_number' => '00000000',
                'country_of_incorporation' => 'United Kingdom',
                'registered_office' => '[DEV FIXTURE] 1 Example Street, London EX1 1EX',
                'website' => 'https://example.test',
            ],
            'contact' => ['label' => '[DEV FIXTURE] Bid and procurement team', 'email' => 'procurement@example.test'],
            'services' => $services,
            'industries' => $industries,
            'projects' => $options['projects'] ? [
                ['title' => '[DEV FIXTURE] Case management platform', 'classification' => 'Internal Product', 'status' => 'Implemented',
                    'summary' => 'A labelled development fixture used to test the experience section. Not a real project.', 'technologies' => ['Laravel', 'PostgreSQL', 'Next.js']],
                ['title' => '[DEV FIXTURE] Field data collection app', 'classification' => 'Prototype', 'status' => 'Prototype',
                    'summary' => 'A second labelled fixture with a different status.', 'technologies' => ['Flutter', 'Firebase']],
            ] : [],
            'technologies' => ['Laravel', 'Next.js', 'TypeScript', 'PostgreSQL', 'Docker', 'AWS', 'Terraform', 'Flutter'],
            'credentials' => [['name' => '[DEV FIXTURE] Example security certification', 'issuer' => '[DEV FIXTURE] Example certification body', 'expires_on' => now()->addYear()->format('j M Y')]],
            'version' => 'Sample',
        ];
    }

    private function write(string $dir, string $name, string $bytes): void
    {
        File::put(rtrim($dir, '/\\').DIRECTORY_SEPARATOR.$name, $bytes);
        $this->line("Wrote {$name} (".number_format(strlen($bytes) / 1024, 0).' KB)');
    }
}
