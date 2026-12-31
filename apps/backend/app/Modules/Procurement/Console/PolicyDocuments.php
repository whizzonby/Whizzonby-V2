<?php

namespace App\Modules\Procurement\Console;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Role;
use App\Modules\Procurement\DocumentStorage;
use App\Modules\Procurement\DocumentWorkflow;
use App\Modules\Procurement\Enums\VersionStatus;
use App\Modules\Procurement\Models\ProcurementDocument;
use App\Modules\Procurement\Pdf\PdfRenderer;
use App\Modules\Settings\Models\SiteSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Renders the company policies in resources/policies into the procurement document library as
 * draft, platform-generated PDF versions (owner request, 31 December 2026).
 *
 *   php artisan procurement:policy-documents            Create documents that don't exist yet.
 *   php artisan procurement:policy-documents --dry-run  Show what would happen; change nothing.
 *   php artisan procurement:policy-documents --only=data-protection-policy
 *
 * Never publishes, submits or approves anything: each new version is a Draft for the owner to
 * review, approve and publish in the admin. A document that already has any version is left
 * untouched, so approved or edited documents are never overwritten.
 */
class PolicyDocuments extends Command
{
    protected $signature = 'procurement:policy-documents {--dry-run} {--approve-and-publish : Owner-instructed: regenerate untouched drafts as approved final versions and publish them} {--replace-drafts : Regenerate documents whose versions are all unapproved generated drafts} {--only=* : Limit to these slugs}';

    protected $description = 'Create draft company policy documents in the procurement document library';

    public function handle(DocumentStorage $storage, PdfRenderer $renderer): int
    {
        $legal = fn (string $key) => SiteSetting::query()->where(['group' => 'legal', 'key' => $key])->first();
        $name = $legal('legal_name');
        $number = $legal('company_number');
        if ($name === null || ! $name->isPublished() || $number === null || ! $number->isPublished()) {
            $this->error('The legal name and company number must be verified and published (Administration → Company settings) first.');

            return self::FAILURE;
        }
        $actor = User::role(Role::SuperAdministrator->value)->orderBy('id')->firstOrFail();
        auth()->setUser($actor);
        $people = config('whizzonby.policies');
        $only = (array) $this->option('only');
        $dry = (bool) $this->option('dry-run');
        $final = (bool) $this->option('approve-and-publish');

        foreach (require resource_path('policies/manifest.php') as $order => $p) {
            if ($only !== [] && ! in_array($p['slug'], $only, true)) {
                continue;
            }
            $existing = ProcurementDocument::query()->where('slug', $p['slug'])->first();
            if ($existing !== null && ($this->option('replace-drafts') || $final) && ! $dry && $this->onlyGeneratedDrafts($existing)) {
                // Only drafts this command generated and nobody has approved: safe to regenerate.
                foreach ($existing->versions()->get() as $v) {
                    Storage::disk($v->disk)->delete($v->path);
                }
                DB::table('procurement_document_versions')->where('procurement_document_id', $existing->id)->delete();
            }
            if ($existing !== null && $existing->versions()->exists()) {
                $this->line("skip  {$p['slug']} (already has a version: review it in the admin)");

                continue;
            }
            $markdown = (string) file_get_contents(resource_path("policies/{$p['slug']}.md"));
            $html = view('pdf.policy', [
                'title' => $p['title'], 'summary' => $p['summary'], 'eyebrow' => $p['category'] === 'assurance' ? 'Assurance' : 'Policy',
                'company' => rtrim((string) $name->value, '.').'.', 'companyNumber' => $number->value,
                'owner' => $people[$p['owner']], 'approver' => $final ? $people['ceo'] : $people['approver'], 'version' => '1.0',
                'status' => $final ? 'Approved' : 'Draft', 'draft' => ! $final,
                'effective' => $final ? now('Europe/London')->format('j F Y') : 'On approval',
                'review' => $final ? now('Europe/London')->addYear()->format('j F Y') : '12 months after approval',
                'classification' => match ($p['visibility']) {
                    'public' => 'Public', 'on_request' => 'Available on request', default => 'Internal'
                },
                'body' => Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false]),
            ])->render();

            if ($dry) {
                $this->line(($existing ? 'add version  ' : 'create  ').$p['slug'].' ('.$p['visibility'].', '.str_word_count(strip_tags($html)).' words)');

                continue;
            }
            DB::transaction(function () use ($p, $existing, $order, $actor, $storage, $renderer, $html, $final) {
                $doc = $existing ?? new ProcurementDocument;
                $doc->fill(['title' => $p['title'], 'slug' => $p['slug'], 'description' => $p['summary'], 'category' => $p['category'],
                    'visibility' => $p['visibility'], 'display_order' => 100 + $order, 'owner_id' => $actor->id])->save();
                $version = $storage->storeGenerated($doc, $renderer->render($html, $p['title'], $final ? null : 'DRAFT'), [
                    'version_label' => '1.0', 'change_summary' => $final ? 'First approved version.' : 'First version prepared for owner review and approval.',
                    'issue_date' => $final ? now('Europe/London')->toDateString() : null,
                    'review_date' => $final ? now('Europe/London')->addYear()->toDateString() : null,
                ], $actor);
                if ($final) {
                    $wf = app(DocumentWorkflow::class);
                    $note = "Approved and published on the owner's instruction (31 December 2026).";
                    $wf->submit($version->refresh(), $actor, $note);
                    $wf->approve($version->refresh(), $actor, $note);
                    $wf->publish($version->refresh(), $actor, $note);
                }
            });
            $this->info(($final ? 'published  ' : 'created  ').$p['slug']);
        }

        return self::SUCCESS;
    }

    private function onlyGeneratedDrafts(ProcurementDocument $doc): bool
    {
        $versions = $doc->versions()->get();

        return $versions->isNotEmpty() && $versions->every(fn ($v) => $v->source === 'generated' && $v->status === VersionStatus::Draft);
    }
}
