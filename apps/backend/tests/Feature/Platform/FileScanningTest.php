<?php

use App\Modules\Files\PdfInspector;
use App\Modules\Files\Scanning\ClamdScanner;
use App\Modules\Files\Scanning\FileScanner;
use App\Modules\Files\Scanning\ScanResult;
use App\Modules\Files\Scanning\UnavailableScanner;
use App\Modules\Procurement\DocumentStorage;
use App\Modules\Procurement\Enums\ScanStatus;
use App\Modules\Procurement\Models\DocumentVersion;
use App\Modules\Procurement\Models\ProcurementDocument;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
| Sprint 5 §3.5: reusable malware scanning interface. Without a scanner, uploads stay
| quarantined; a real scanner's clean result releases them; infected files are never stored.
*/

beforeEach(fn () => Storage::fake('procurement_documents'));

/** A scanner double that returns a fixed result. */
function fakeScanner(ScanResult $result): void
{
    app()->instance(FileScanner::class, new class($result) implements FileScanner
    {
        public function __construct(private readonly ScanResult $result) {}

        public function scan(string $bytes): ScanResult
        {
            return $this->result;
        }

        public function isAvailable(): bool
        {
            return $this->result->outcome !== ScanResult::UNAVAILABLE;
        }

        public function name(): string
        {
            return 'Test scanner';
        }
    });
}

function blankDocument(): ProcurementDocument
{
    $doc = new ProcurementDocument;
    $doc->forceFill(['title' => 'Scan test', 'slug' => 'scan-test-'.Str::lower(Str::random(6)), 'category' => 'policy', 'visibility' => 'on_request'])->save();

    return $doc;
}

it('uses no scanner by default, so uploads stay quarantined and are never described as scanned', function () {
    expect(app(FileScanner::class))->toBeInstanceOf(UnavailableScanner::class)
        ->and(app(FileScanner::class)->isAvailable())->toBeFalse();

    $v = app(DocumentStorage::class)->storeUpload(blankDocument(), tinyPdfFile(), ['version_label' => '1.0'], admin());
    expect($v->scan_status)->toBe(ScanStatus::Quarantined)
        ->and($v->security_review_note)->toContain('No malware scanner is available')
        ->and($v->security_reviewed_at)->toBeNull();
});

it('releases a file from quarantine only on a clean result from a real scanner', function () {
    fakeScanner(ScanResult::clean('Test scanner'));
    $v = app(DocumentStorage::class)->storeUpload(blankDocument(), tinyPdfFile(), ['version_label' => '1.0'], admin());
    expect($v->scan_status)->toBe(ScanStatus::Cleared)
        ->and($v->security_review_note)->toBe('Malware scan passed (Test scanner).')
        ->and($v->security_reviewed_by)->toBeNull()
        ->and($v->security_reviewed_at)->not->toBeNull();
});

it('keeps the file quarantined when the scan fails', function () {
    fakeScanner(ScanResult::error('Test scanner', 'cannot connect'));
    $v = app(DocumentStorage::class)->storeUpload(blankDocument(), tinyPdfFile(), ['version_label' => '1.0'], admin());
    expect($v->scan_status)->toBe(ScanStatus::Quarantined)
        ->and($v->security_review_note)->toContain('could not be completed');
});

it('refuses infected files without storing them', function () {
    fakeScanner(ScanResult::infected('Test scanner', 'Eicar-Test-Signature'));
    $doc = blankDocument();
    expect(fn () => app(DocumentStorage::class)->storeUpload($doc, tinyPdfFile(), ['version_label' => '1.0'], admin()))
        ->toThrow(ValidationException::class);
    expect(DocumentVersion::query()->where('procurement_document_id', $doc->id)->count())->toBe(0)
        ->and(Storage::disk('procurement_documents')->allFiles())->toBe([]);
});

it('parses clamd replies and treats anything unexpected as an error', function () {
    expect(ClamdScanner::interpret('stream: OK', 'ClamAV')->isClean())->toBeTrue()
        ->and(ClamdScanner::interpret('stream: Eicar-Test-Signature FOUND', 'ClamAV')->signature)->toBe('Eicar-Test-Signature')
        ->and(ClamdScanner::interpret('INSTREAM size limit exceeded. ERROR', 'ClamAV')->outcome)->toBe(ScanResult::ERROR)
        ->and(ClamdScanner::interpret('', 'ClamAV')->outcome)->toBe(ScanResult::ERROR);
});

it('returns an error, not an exception, when clamd is unreachable', function () {
    $result = (new ClamdScanner('tcp://127.0.0.1:1', 2))->scan(tinyPdf());
    expect($result->outcome)->toBe(ScanResult::ERROR);
});

it('is selected from configuration', function () {
    config(['whizzonby.files.scanner' => 'clamd']);
    expect(app(FileScanner::class))->toBeInstanceOf(ClamdScanner::class);
});

describe('PDF inspection accuracy (Sprint 5 regression)', function () {
    it('matches active-content names case-sensitively, including hex escapes', function () {
        $inspector = app(PdfInspector::class);
        expect(fn () => $inspector->inspect(tinyPdf('/AA << /O << /S /JavaScript /JS (x) >> >> ')))->toThrow(ValidationException::class)
            ->and(fn () => $inspector->inspect(tinyPdf('/Foo /J#53 ')))->toThrow(ValidationException::class)   // /JS with an escaped S
            ->and(fn () => $inspector->inspect(tinyPdf('/Foo /#4aS ')))->toThrow(ValidationException::class)  // upper-case hex digit
            ->and($inspector->inspect(tinyPdf('/Foo /js /Js ')))->toBe([]);                                     // different names: allowed
    });

    it('never rejects a platform-generated PDF because compressed bytes happen to spell an active-content name', function () {
        $doc = new ProcurementDocument;
        $doc->forceFill(['title' => '[TEST] Generated', 'slug' => 'test-generated', 'category' => 'corporate', 'visibility' => 'internal'])->save();
        // A stream whose binary content contains "/JS " by chance, as Dompdf output occasionally does.
        $bytes = tinyPdf('/Contents 4 0 R ')."4 0 obj\n<< /Length 8 /Filter /FlateDecode >>\nstream\n\x9c/JS \x01\x02\nendstream\nendobj\n";
        $bytes .= "%%EOF\n";
        $v = app(DocumentStorage::class)->storeGenerated($doc, $bytes, ['change_summary' => 'test'], null);
        expect($v->scan_status)->toBe(ScanStatus::Cleared);
        // The same bytes uploaded by a person are still rejected: uploads keep the strict check.
        expect(fn () => app(PdfInspector::class)->inspect($bytes))->toThrow(ValidationException::class);
    });
});
