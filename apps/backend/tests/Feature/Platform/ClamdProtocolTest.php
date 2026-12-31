<?php

use App\Modules\Files\Scanning\ClamdScanner;
use App\Modules\Files\Scanning\FileScanner;
use App\Modules\Files\Scanning\ScanResult;
use App\Modules\Identity\Permission;
use App\Modules\Identity\Role;
use App\Modules\Procurement\DocumentStorage;
use App\Modules\Procurement\DocumentWorkflow;
use App\Modules\Procurement\Enums\ScanStatus;
use App\Modules\Procurement\Models\ProcurementDocument;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
| Sprint 6 §3.5: the ClamAV client over a real socket, against a protocol-level stand-in for clamd
| (tests/Support/fake-clamd.php), plus quarantine, rejection and authorised release. The stand-in
| recognises only the EICAR test string: this proves the integration, not ClamAV's detection.
| A real ClamAV daemon is exercised by the last test when CLAMD_TEST_ADDRESS is set.
*/

/** Starts the stand-in daemon and returns [address, process]. */
function startFakeClamd(string $mode): array
{
    $proc = proc_open([PHP_BINARY, base_path('tests/Support/fake-clamd.php'), $mode], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    expect($proc)->not->toBeFalse();
    $port = trim((string) fgets($pipes[1]));
    expect($port)->toMatch('/^\d+$/');

    return ["tcp://127.0.0.1:{$port}", $proc];
}

function stopFakeClamd($proc): void
{
    proc_terminate($proc);
    proc_close($proc);
}

function eicar(): string
{
    return base64_decode('WDVPIVAlQEFQWzRcUFpYNTQoUF4pN0NDKTd9JEVJQ0FSLVNUQU5EQVJELUFOVElWSVJVUy1URVNULUZJTEUhJEgrSCo=');
}

beforeEach(fn () => Storage::fake('procurement_documents'));

function scanDocument(): ProcurementDocument
{
    $doc = new ProcurementDocument;
    $doc->forceFill(['title' => '[TEST] Scan', 'slug' => 'scan-'.Str::lower(Str::random(6)), 'category' => 'policy', 'visibility' => 'on_request'])->save();

    return $doc;
}

it('scans a clean file over the clamd protocol and releases it', function () {
    [$address, $proc] = startFakeClamd('ok');
    try {
        expect((new ClamdScanner($address, 5))->scan(tinyPdf())->isClean())->toBeTrue();
        app()->instance(FileScanner::class, new ClamdScanner($address, 5));
        $v = app(DocumentStorage::class)->storeUpload(scanDocument(), tinyPdfFile(), ['version_label' => '1.0'], admin());
        expect($v->scan_status)->toBe(ScanStatus::Cleared)->and($v->security_review_note)->toContain('ClamAV (clamd)');
    } finally {
        stopFakeClamd($proc);
    }
});

it('detects the EICAR test file, including across chunk boundaries, and refuses to store it', function () {
    [$address, $proc] = startFakeClamd('ok');
    try {
        $scanner = new ClamdScanner($address, 5);
        $r = $scanner->scan(eicar());
        expect($r->outcome)->toBe(ScanResult::INFECTED)->and($r->signature)->toBe('Eicar-Test-Signature');
        // Larger than one 64 KB chunk, with the signature straddling the boundary.
        expect($scanner->scan(str_repeat('A', 65536 - 20).eicar())->outcome)->toBe(ScanResult::INFECTED);

        app()->instance(FileScanner::class, $scanner);
        $doc = scanDocument();
        expect(fn () => app(DocumentStorage::class)->storeUpload($doc, tinyPdfFile(eicar()), ['version_label' => '1.0'], admin()))
            ->toThrow(ValidationException::class);
        expect(Storage::disk('procurement_documents')->allFiles())->toBe([]);
    } finally {
        stopFakeClamd($proc);
    }
});

it('treats a scanner timeout as an error and keeps the upload quarantined', function () {
    [$address, $proc] = startFakeClamd('hang');
    try {
        $started = microtime(true);
        $r = (new ClamdScanner($address, 1))->scan(tinyPdf());
        expect($r->outcome)->toBe(ScanResult::ERROR)->and(microtime(true) - $started)->toBeLessThan(10);

        app()->instance(FileScanner::class, new ClamdScanner($address, 1));
        $v = app(DocumentStorage::class)->storeUpload(scanDocument(), tinyPdfFile(), ['version_label' => '1.0'], admin());
        expect($v->scan_status)->toBe(ScanStatus::Quarantined);
    } finally {
        stopFakeClamd($proc);
    }
});

it('keeps the upload quarantined when clamd reports an error', function () {
    [$address, $proc] = startFakeClamd('error');
    try {
        app()->instance(FileScanner::class, new ClamdScanner($address, 5));
        $v = app(DocumentStorage::class)->storeUpload(scanDocument(), tinyPdfFile(), ['version_label' => '1.0'], admin());
        expect($v->scan_status)->toBe(ScanStatus::Quarantined)->and($v->security_review_note)->toContain('could not be completed');
    } finally {
        stopFakeClamd($proc);
    }
});

it('releases a quarantined file only through an authorised security review, and can reject it', function () {
    // No scanner: everything is quarantined.
    $uploader = admin(Role::ProcurementManager);
    $released = app(DocumentStorage::class)->storeUpload(scanDocument(), tinyPdfFile(), ['version_label' => '1.0'], $uploader);
    $rejected = app(DocumentStorage::class)->storeUpload(scanDocument(), tinyPdfFile(), ['version_label' => '1.0'], $uploader);
    expect($released->scan_status)->toBe(ScanStatus::Quarantined);

    $noPermission = admin(Role::Viewer);
    expect($noPermission->canDo(Permission::DocumentsSecurityReview))->toBeFalse();
    expect(fn () => app(DocumentWorkflow::class)->recordSecurityReview($released, $noPermission, true, 'Looks fine'))
        ->toThrow(AuthorizationException::class);
    expect(fn () => app(DocumentWorkflow::class)->recordSecurityReview($released, admin(), true, '  '))->toThrow(ValidationException::class);

    $reviewer = admin();
    app(DocumentWorkflow::class)->recordSecurityReview($released, $reviewer, true, 'Scanned offline with ClamAV; clean.');
    app(DocumentWorkflow::class)->recordSecurityReview($rejected, $reviewer, false, 'Unexpected embedded content.');
    expect($released->fresh()->scan_status)->toBe(ScanStatus::Cleared)
        ->and($released->fresh()->security_reviewed_by)->toBe($reviewer->id)
        ->and($rejected->fresh()->scan_status)->toBe(ScanStatus::Rejected);
    // A decision is final: a rejected file can't be released later.
    expect(fn () => app(DocumentWorkflow::class)->recordSecurityReview($rejected->fresh(), $reviewer, true, 'Changed my mind'))
        ->toThrow(ValidationException::class);
});

it('detects EICAR with a real ClamAV daemon when one is configured', function () {
    $address = (string) env('CLAMD_TEST_ADDRESS', '');
    $scanner = new ClamdScanner($address, 10);
    expect($scanner->scan('clean text')->isClean())->toBeTrue()
        ->and($scanner->scan(eicar())->outcome)->toBe(ScanResult::INFECTED);
})->skip(fn () => env('CLAMD_TEST_ADDRESS', '') === '', 'No ClamAV daemon here (set CLAMD_TEST_ADDRESS, e.g. tcp://127.0.0.1:3310, on Linux staging).');
