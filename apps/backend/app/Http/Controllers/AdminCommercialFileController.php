<?php

namespace App\Http\Controllers;

use App\Modules\Commercial\CommercialDocuments;
use App\Modules\Commercial\Models\CommercialDocumentVersion;
use App\Modules\Commercial\Models\Proposal;
use App\Modules\Commercial\Models\Quotation;
use App\Modules\Commercial\ProposalWorkflow;
use App\Modules\Commercial\QuotationWorkflow;
use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin-only commercial files (Sprint 5). Behind the Filament auth middleware; every request is
 * permission-checked by the services. Responses are private, no-store and sandboxed. Draft
 * previews are rendered on demand with a watermark and never stored.
 */
class AdminCommercialFileController
{
    private const HEADERS = [
        'Content-Type' => 'application/pdf',
        'Cache-Control' => 'private, no-store, max-age=0',
        'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'; sandbox",
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    public function version(Request $request, string $uuid): StreamedResponse
    {
        $version = CommercialDocumentVersion::query()->where('uuid', $uuid)->with('document')->firstOrFail();

        return app(CommercialDocuments::class)->download($version, $this->user($request));
    }

    public function proposalPreview(Request $request, Proposal $proposal): Response
    {
        $pdf = app(ProposalWorkflow::class)->preview($proposal, $this->user($request));

        return response($pdf, 200, self::HEADERS + ['Content-Disposition' => 'inline; filename="'.$proposal->reference.'-draft-preview.pdf"']);
    }

    public function quotationPreview(Request $request, Quotation $quotation): Response
    {
        $pdf = app(QuotationWorkflow::class)->preview($quotation, $this->user($request));

        return response($pdf, 200, self::HEADERS + ['Content-Disposition' => 'inline; filename="'.$quotation->reference.'-draft-preview.pdf"']);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
