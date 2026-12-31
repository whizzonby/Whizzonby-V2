<?php

namespace App\Modules\Files\Scanning;

use Symfony\Component\Process\Process;

/**
 * Runs the clamscan binary on a temporary copy. Slower than clamd (signatures load on every
 * run) but needs no daemon. Exit codes: 0 clean, 1 infected, 2 error.
 */
class ClamscanScanner implements FileScanner
{
    public function __construct(
        private readonly string $binary = 'clamscan',
        private readonly int $timeoutSeconds = 120,
    ) {}

    public function scan(string $bytes): ScanResult
    {
        $path = tempnam(sys_get_temp_dir(), 'scan');
        if ($path === false) {
            return ScanResult::error($this->name(), 'no temporary file');
        }
        try {
            file_put_contents($path, $bytes);
            $process = new Process([$this->binary, '--no-summary', '--infected', $path]);
            $process->setTimeout($this->timeoutSeconds);
            $process->run();

            return match ($process->getExitCode()) {
                0 => ScanResult::clean($this->name()),
                1 => ScanResult::infected($this->name(), self::signature($process->getOutput())),
                default => ScanResult::error($this->name(), mb_substr(trim($process->getErrorOutput()) ?: 'exit code '.$process->getExitCode(), 0, 200)),
            };
        } catch (\Throwable $e) {
            return ScanResult::error($this->name(), $e::class);
        } finally {
            @unlink($path);
        }
    }

    private static function signature(string $output): string
    {
        return preg_match('/: (.+) FOUND/', $output, $m) ? mb_substr($m[1], 0, 200) : 'unknown signature';
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function name(): string
    {
        return 'ClamAV (clamscan)';
    }
}
