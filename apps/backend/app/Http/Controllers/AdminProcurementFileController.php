<?php

namespace App\Http\Controllers;

use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\AccessService;
use App\Modules\Procurement\CapabilityStatements;
use App\Modules\Procurement\Enums\DocumentVisibility;
use App\Modules\Procurement\Enums\VersionStatus;
use App\Modules\Procurement\Models\CapabilityStatement;
use App\Modules\Procurement\Models\DocumentDownload;
use App\Modules\Procurement\Models\DocumentVersion;
use App\Modules\Procurement\Models\InsurancePolicy;
use App\Modules\Procurement\Models\SupplierCredential;
use App\Modules\Procurement\Models\SupplierRegistration;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Procurement files inside the admin panel (authenticated Filament routes):
 * - a document version: published public versions need procurement.documents.view; anything
 *   restricted, internal or unpublished needs procurement.documents.restricted. Quarantined files
 *   are offered only to security reviewers, as a download, never inline.
 * - a draft capability statement preview (watermarked, never stored);
 * - supplier evidence (registrations, credentials, insurance): procurement.manage or verify.
 * Every download is recorded. Responses are private, uncacheable and sandboxed.
 */
class AdminProcurementFileController
{
    public function version(string $uuid): Response
    {
        $user = $this->user();
        $v = DocumentVersion::query()->with('document')->where('uuid', $uuid)->firstOrFail();
        $openlyPublished = $v->status === VersionStatus::Published && $v->document->visibility === DocumentVisibility::Public;
        $allowed = $openlyPublished ? $user->canDo(Permission::DocumentsView) : $user->canDo(Permission::DocumentsRestricted);
        if ($v->scan_status->value === 'quarantined') {
            $allowed = $allowed && $user->canDo(Permission::DocumentsSecurityReview);
        }
        abort_unless($allowed, 403);

        DocumentDownload::query()->create(['procurement_document_version_id' => $v->id, 'channel' => 'admin', 'user_id' => $user->id, 'downloaded_at' => now()]);
        app(AuditLogger::class)->record('procurement_document_version.downloaded', $v, "Admin download of {$v->document->title} v{$v->version_label}");

        return AccessService::stream($v);
    }

    public function statementPreview(int $statement, CapabilityStatements $statements): Response
    {
        $user = $this->user();
        abort_unless($user->canDo(Permission::CapabilitiesGenerate) || $user->canDo(Permission::CapabilitiesApprove), 403);
        $s = CapabilityStatement::query()->findOrFail($statement);
        $pdf = $statements->preview($s, $user);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="draft-'.$s->slug.'.pdf"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function evidence(string $type, int $id): Response
    {
        $user = $this->user();
        abort_unless($user->canDo(Permission::ProcurementManage) || $user->canDo(Permission::ProcurementVerify), 403);
        $model = match ($type) {
            'registration' => SupplierRegistration::query()->findOrFail($id),
            'credential' => SupplierCredential::query()->findOrFail($id),
            'insurance' => InsurancePolicy::query()->findOrFail($id),
            default => abort(404),
        };
        $path = (string) $model->getAttribute('evidence_path');
        abort_if($path === '' || ! Storage::disk('procurement_evidence')->exists($path), 404);
        app(AuditLogger::class)->record('procurement_evidence.downloaded', $model, 'Evidence file downloaded');

        return Storage::disk('procurement_evidence')->download($path, $model->getAttribute('evidence_filename') ?: basename($path), [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
