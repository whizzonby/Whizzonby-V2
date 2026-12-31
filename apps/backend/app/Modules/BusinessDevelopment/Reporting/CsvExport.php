<?php

namespace App\Modules\BusinessDevelopment\Reporting;

use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use Illuminate\Auth\Access\AuthorizationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Permission-controlled CSV export (spec §32, §40).
 *
 * - Needs reports.export; every export is written to the audit log (report name and row count,
 *   no contents).
 * - Formula injection: any text cell starting with =, +, -, @, tab or carriage return is prefixed
 *   with a single quote, so spreadsheet software shows it as text instead of evaluating it.
 *   Numbers produced by the platform are written unchanged.
 */
class CsvExport
{
    public static function safe(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        $s = (string) $value;

        return $s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$s : $s;
    }

    /**
     * @param  list<string>  $headers
     * @param  iterable<array<int,mixed>>  $rows
     */
    public function download(User $user, string $report, array $headers, iterable $rows, Permission $permission = Permission::ReportsExport): StreamedResponse
    {
        if (! $user->canDo($permission)) {
            throw new AuthorizationException('You are not permitted to export this.');
        }
        $materialised = [];
        foreach ($rows as $row) {
            $materialised[] = array_map([self::class, 'safe'], array_values($row));
        }
        app(AuditLogger::class)->record('report.exported', null, "{$report} exported (".count($materialised).' rows)');
        $filename = 'whizzonby-'.preg_replace('/[^a-z0-9-]+/', '-', strtolower($report)).'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($headers, $materialised) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so spreadsheet software reads accents correctly
            fputcsv($out, array_map([self::class, 'safe'], $headers), escape: '');
            foreach ($materialised as $row) {
                fputcsv($out, $row, escape: '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
