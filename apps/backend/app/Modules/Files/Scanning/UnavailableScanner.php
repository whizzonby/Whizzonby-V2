<?php

namespace App\Modules\Files\Scanning;

/** Used when no scanner is configured: nothing is released automatically. */
class UnavailableScanner implements FileScanner
{
    public function scan(string $bytes): ScanResult
    {
        return ScanResult::unavailable('no scanner configured');
    }

    public function isAvailable(): bool
    {
        return false;
    }

    public function name(): string
    {
        return 'None (manual security review required)';
    }
}
