<?php

namespace App\Modules\Portfolio\Console;

use App\Modules\Content\MediaUploader;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\Service;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Role;
use App\Modules\Portfolio\EvidenceType;
use App\Modules\Portfolio\MediaKind;
use App\Modules\Portfolio\Models\CaseStudy;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Portfolio\Models\Product;
use App\Modules\Portfolio\Models\Project;
use App\Modules\Portfolio\Models\Technology;
use App\Modules\Portfolio\ProductAvailability;
use App\Modules\Portfolio\PublicationWorkflow;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Development fixtures for the portfolio (never in production).
 *
 *   php artisan portfolio:fixtures --images     Labelled placeholder images attached (NOT permitted)
 *                                               to the private candidate drafts, for admin previews.
 *   php artisan portfolio:fixtures --publish    "[DEV FIXTURE]" projects, a case study and a product,
 *                                               published through the real workflow, for E2E tests
 *                                               of public pages, filters and search.
 *   php artisan portfolio:fixtures --remove     Removes every published fixture record.
 *
 * Fixtures are labelled in every visible field and never carry images (fixture images can't be
 * made public), so they can't be mistaken for real project evidence.
 */
class PortfolioFixtures extends Command
{
    protected $signature = 'portfolio:fixtures {--images} {--publish} {--remove}';

    protected $description = 'Create or remove clearly labelled development fixtures for the portfolio (not available in production)';

    public const PREFIX = '[DEV FIXTURE] ';

    public function handle(PublicationWorkflow $workflow, MediaUploader $uploader): int
    {
        if (app()->isProduction()) {
            $this->error('Portfolio fixtures are never created in production.');

            return self::FAILURE;
        }

        if ($this->option('remove')) {
            $this->remove();
        }
        if ($this->option('images')) {
            $this->images($uploader);
        }
        if ($this->option('publish')) {
            $this->publish($workflow);
        }
        if (! $this->option('remove') && ! $this->option('images') && ! $this->option('publish')) {
            $this->line('Nothing to do. Use --images, --publish or --remove.');
        }

        return self::SUCCESS;
    }

    private function images(MediaUploader $uploader): void
    {
        foreach (Project::query()->where('title', 'not like', self::PREFIX.'%')->get() as $project) {
            if ($project->media()->exists()) {
                continue;
            }
            $shots = [
                [MediaKind::DesktopScreenshot, 1600, 1000, 'Desktop screenshot placeholder', true],
                [MediaKind::MobileScreenshot, 720, 1480, 'Mobile screenshot placeholder', false],
                [MediaKind::DesktopScreenshot, 1600, 1000, 'Second desktop screenshot placeholder', false],
            ];
            foreach ($shots as $i => [$kind, $w, $h, $label, $cover]) {
                $asset = $this->placeholder($uploader, $w, $h, $project->title.': '.$label);
                $project->media()->create([
                    'media_asset_id' => $asset->id, 'kind' => $kind, 'caption' => 'Development fixture. Replace with a real, approved screenshot.',
                    'is_cover' => $cover, 'publish_permitted' => false, 'sort_order' => $i,
                ]);
            }
            $svgPath = $this->fixtureSvg($project->title);
            try {
                $diagram = $uploader->store($svgPath, ['alt_text' => 'Development fixture diagram', 'is_fixture' => true]);
            } finally {
                @unlink($svgPath);
            }
            $project->media()->create([
                'media_asset_id' => $diagram->id, 'kind' => MediaKind::Diagram, 'title' => 'Example diagram layout (fixture)', 'version' => 'fixture',
                'description' => 'Development fixture used to review the diagram layout. It does not describe a real system.',
                'publish_permitted' => false, 'sort_order' => 10,
            ]);
            $this->info("Fixture images attached (not permitted for publication): {$project->title}");
        }
    }

    private function placeholder(MediaUploader $uploader, int $w, int $h, string $label): MediaAsset
    {
        $img = imagecreatetruecolor($w, $h);
        $bg = (int) imagecolorallocate($img, 236, 239, 243);
        $frame = (int) imagecolorallocate($img, 123, 135, 148);
        $ink = (int) imagecolorallocate($img, 32, 40, 48);
        imagefilledrectangle($img, 0, 0, $w, $h, $bg);
        imagesetthickness($img, 6);
        imagerectangle($img, 12, 12, $w - 13, $h - 13, $frame);
        imageline($img, 12, 12, $w - 13, $h - 13, $frame);
        imageline($img, $w - 13, 12, 12, $h - 13, $frame);

        // Built-in font scaled up: no font files needed.
        $lines = ['DEVELOPMENT FIXTURE', 'NOT A REAL SCREENSHOT', $w.' x '.$h];
        $scale = max(2, (int) floor($w / 260));
        foreach ($lines as $i => $line) {
            $tw = imagefontwidth(5) * strlen($line);
            $small = imagecreatetruecolor($tw + 4, imagefontheight(5) + 4);
            imagefill($small, 0, 0, $bg);
            imagestring($small, 5, 2, 2, $line, $ink);
            $dw = ($tw + 4) * $scale;
            $dh = (imagefontheight(5) + 4) * $scale;
            imagefilledrectangle($img, (int) (($w - $dw) / 2) - 8, (int) ($h / 2 - 60 * $scale / 2 + $i * ($dh + 10)) - 8,
                (int) (($w + $dw) / 2) + 8, (int) ($h / 2 - 60 * $scale / 2 + $i * ($dh + 10)) + $dh + 8, $bg);
            imagecopyresized($img, $small, (int) (($w - $dw) / 2), (int) ($h / 2 - 60 * $scale / 2 + $i * ($dh + 10)), 0, 0, $dw, $dh, $tw + 4, imagefontheight(5) + 4);
            imagedestroy($small);
        }

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fixture-'.Str::random(12).'.png';
        imagepng($img, $path);
        imagedestroy($img);
        try {
            return $uploader->store($path, ['alt_text' => 'Development fixture placeholder: '.$label, 'is_fixture' => true]);
        } finally {
            @unlink($path);
        }
    }

    private function fixtureSvg(string $title): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fixture-'.Str::random(12).'.svg';
        $safe = htmlspecialchars($title, ENT_XML1);
        file_put_contents($path, <<<SVG
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 960 420" width="960" height="420">
              <title>Development fixture diagram</title>
              <rect width="960" height="420" fill="#F5F5F0"/>
              <g font-family="Arial, sans-serif" font-size="18" fill="#202830">
                <rect x="40" y="150" width="200" height="90" rx="8" fill="#FFFFFF" stroke="#7B8794" stroke-width="2"/>
                <text x="140" y="200" text-anchor="middle">Client</text>
                <rect x="380" y="150" width="200" height="90" rx="8" fill="#FFFFFF" stroke="#7B8794" stroke-width="2"/>
                <text x="480" y="200" text-anchor="middle">Application</text>
                <rect x="720" y="150" width="200" height="90" rx="8" fill="#FFFFFF" stroke="#7B8794" stroke-width="2"/>
                <text x="820" y="200" text-anchor="middle">Data store</text>
                <line x1="240" y1="195" x2="380" y2="195" stroke="#7B8794" stroke-width="2"/>
                <line x1="580" y1="195" x2="720" y2="195" stroke="#7B8794" stroke-width="2"/>
                <text x="480" y="60" text-anchor="middle" font-size="22" font-weight="bold">DEVELOPMENT FIXTURE: example layout, not a real system</text>
                <text x="480" y="360" text-anchor="middle" font-size="16">{$safe}</text>
              </g>
            </svg>
            SVG);

        return $path;
    }

    private function publish(PublicationWorkflow $workflow): void
    {
        $admin = User::role(Role::SuperAdministrator->value)->orderBy('id')->first();
        if ($admin === null) {
            $this->error('No Super Administrator exists. Run the DevelopmentSeeder first.');

            return;
        }
        auth()->setUser($admin);

        $definitions = [
            ['slug' => 'dev-fixture-platform', 'classification' => 'internal_product', 'status' => 'implemented', 'featured' => true,
                'services' => ['software-engineering'], 'industries' => ['retail-commerce'], 'technologies' => ['laravel', 'postgresql', 'nextjs'],
                'case_study' => true, 'product' => true],
            ['slug' => 'dev-fixture-mobile', 'classification' => 'technology_prototype', 'status' => 'prototype', 'featured' => true,
                'services' => ['mobile-app-development'], 'industries' => ['transport-logistics'], 'technologies' => ['flutter', 'dart']],
            ['slug' => 'dev-fixture-research', 'classification' => 'research_development', 'status' => 'research', 'featured' => false,
                'services' => ['ai-data', 'cybersecurity'], 'industries' => ['financial-services'], 'technologies' => ['python', 'scikit-learn']],
        ];

        DB::transaction(function () use ($definitions, $workflow, $admin) {
            foreach ($definitions as $order => $def) {
                if (Project::withTrashed()->where('slug', $def['slug'])->exists()) {
                    continue;
                }
                $name = ucfirst(str_replace(['dev-fixture-', '-'], ['', ' '], $def['slug']));
                $project = Project::query()->create([
                    'title' => self::PREFIX.$name.' project', 'slug' => $def['slug'],
                    'classification' => $def['classification'], 'implementation_status' => $def['status'],
                    'is_featured' => $def['featured'], 'display_order' => 900 + $order,
                    'summary' => 'Development fixture used to test portfolio layouts, filters and search. Not a real project.',
                    'overview' => '<p>Development fixture. This record exists only in development environments to test the portfolio. It describes no real work.</p>',
                    'capabilities' => ['Fixture capability one', 'Fixture capability two'],
                    'role_summary' => 'Development fixture: no real role.',
                    'status_note' => 'Development fixture.',
                    'ownership' => 'Development fixture.', 'engineering_contribution' => 'Development fixture.',
                    'deployment_details' => 'Development fixture.',
                    'permission_publish' => true,
                ]);
                $project->services()->sync(Service::query()->whereIn('slug', $def['services'])->pluck('id'));
                $project->industries()->sync(Industry::query()->whereIn('slug', $def['industries'])->pluck('id'));
                $project->technologies()->sync(Technology::query()->whereIn('slug', $def['technologies'])->pluck('id'));
                $evidence = $project->evidence()->create(['type' => EvidenceType::Other, 'title' => 'Development fixture evidence']);
                $evidence->forceFill(['verified_at' => now(), 'verified_by' => $admin->id])->save();

                $workflow->submit($project, $admin, 'Development fixture.');
                $workflow->approve($project, $admin, 'Development fixture.');
                $workflow->publish($project, $admin, 'Development fixture.');

                if ($def['case_study'] ?? false) {
                    $cs = CaseStudy::query()->create([
                        'project_id' => $project->id, 'title' => self::PREFIX.'Case study for layout testing', 'slug' => 'dev-fixture-case-study',
                        'summary' => 'Development fixture case study. Not a real engagement.',
                        'overview' => '<p>Development fixture overview.</p>', 'challenge' => '<p>Development fixture challenge.</p>',
                        'objectives' => ['Fixture objective one', 'Fixture objective two'],
                        'solution' => '<p>Development fixture solution.</p>',
                        'architecture' => [['area' => 'Backend', 'text' => 'Development fixture text.'], ['area' => 'Data', 'text' => 'Development fixture text.']],
                        'technology_rationale' => [['technology' => 'Laravel', 'reason' => 'Development fixture text.']],
                        'considerations' => [['title' => 'Security', 'text' => 'Development fixture text.', 'status' => 'implemented'], ['title' => 'Scalability', 'text' => 'Development fixture text.', 'status' => 'proposed']],
                        'implementation_status_detail' => '<p>Development fixture status.</p>',
                        'outcomes' => ['Development fixture outcome.'],
                    ]);
                    $workflow->submit($cs, $admin);
                    $workflow->approve($cs, $admin);
                    $workflow->publish($cs, $admin);
                }
                if ($def['product'] ?? false) {
                    $product = Product::query()->create([
                        'project_id' => $project->id, 'name' => self::PREFIX.'Product', 'slug' => 'dev-fixture-product',
                        'category' => 'Development fixture', 'summary' => 'Development fixture product. Not a real product.',
                        'description' => '<p>Development fixture description.</p>', 'audience' => 'Development fixture audience.',
                        'features' => [['title' => 'Fixture feature', 'text' => 'Development fixture text.']],
                        'platforms' => ['web'], 'availability' => ProductAvailability::InDevelopment, 'permission_publish' => true,
                    ]);
                    $workflow->submit($product, $admin);
                    $workflow->approve($product, $admin);
                    $workflow->publish($product, $admin);
                }
                $this->info("Published fixture: {$project->title}");
            }
        });
    }

    private function remove(): void
    {
        DB::transaction(function () {
            $records = [
                ...Product::withTrashed()->where('slug', 'like', 'dev-fixture-%')->get(),
                ...CaseStudy::withTrashed()->where('slug', 'like', 'dev-fixture-%')->get(),
                ...Project::withTrashed()->where('slug', 'like', 'dev-fixture-%')->get(),
            ];
            foreach ($records as $record) {
                // Fixture history only: real approval history is never deleted.
                $record->approvalHistory()->getQuery()->toBase()->delete();
                $record->forceDelete();
            }
        });
        $this->info('Published portfolio fixtures removed.');
    }
}
