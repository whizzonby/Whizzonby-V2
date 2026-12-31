<?php

namespace App\Modules\Files\Scanning;

/**
 * The outcome of a malware scan. Only `clean` from a real scanner may release a file from
 * quarantine automatically; `unavailable` and `error` leave it quarantined for a manual review.
 */
final class ScanResult
{
    public const CLEAN = 'clean';

    public const INFECTED = 'infected';

    public const UNAVAILABLE = 'unavailable';

    public const ERROR = 'error';

    private function __construct(
        public readonly string $outcome,
        public readonly string $engine,
        public readonly ?string $signature = null,
        public readonly ?string $detail = null,
    ) {}

    public static function clean(string $engine): self
    {
        return new self(self::CLEAN, $engine);
    }

    public static function infected(string $engine, string $signature): self
    {
        return new self(self::INFECTED, $engine, $signature);
    }

    public static function unavailable(string $reason): self
    {
        return new self(self::UNAVAILABLE, 'none', null, $reason);
    }

    public static function error(string $engine, string $detail): self
    {
        return new self(self::ERROR, $engine, null, $detail);
    }

    public function isClean(): bool
    {
        return $this->outcome === self::CLEAN;
    }

    public function isInfected(): bool
    {
        return $this->outcome === self::INFECTED;
    }

    /** A sentence for the version's review record. Never contains file contents. */
    public function summary(): string
    {
        return match ($this->outcome) {
            self::CLEAN => "Malware scan passed ({$this->engine}).",
            self::INFECTED => "Malware detected by {$this->engine}: {$this->signature}.",
            self::UNAVAILABLE => 'No malware scanner is available ('.$this->detail.'). The file stays quarantined until a manual security review is recorded.',
            default => "The malware scan could not be completed ({$this->engine}: {$this->detail}). The file stays quarantined until a manual security review is recorded.",
        };
    }
}
