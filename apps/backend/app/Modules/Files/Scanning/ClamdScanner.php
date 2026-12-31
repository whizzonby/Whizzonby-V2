<?php

namespace App\Modules\Files\Scanning;

/**
 * ClamAV daemon client using the INSTREAM command (zINSTREAM, length-prefixed chunks), over TCP
 * (tcp://127.0.0.1:3310) or a Unix socket (unix:///var/run/clamav/clamd.ctl).
 *
 * Responses: "stream: OK", "stream: <Signature> FOUND", or "... ERROR". Anything unexpected,
 * a timeout or a connection failure is an error result, so the file stays quarantined.
 */
class ClamdScanner implements FileScanner
{
    private const CHUNK = 65536;

    public function __construct(
        private readonly string $address,
        private readonly int $timeoutSeconds = 30,
    ) {}

    public function scan(string $bytes): ScanResult
    {
        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client($this->address, $errno, $errstr, $this->timeoutSeconds);
        if ($socket === false) {
            return ScanResult::error($this->name(), "cannot connect: {$errstr}");
        }
        try {
            stream_set_timeout($socket, $this->timeoutSeconds);
            fwrite($socket, "zINSTREAM\0");
            for ($offset = 0, $len = strlen($bytes); $offset < $len; $offset += self::CHUNK) {
                $chunk = substr($bytes, $offset, self::CHUNK);
                fwrite($socket, pack('N', strlen($chunk)).$chunk);
            }
            fwrite($socket, pack('N', 0));
            $reply = trim((string) stream_get_contents($socket), "\0\r\n ");
            $meta = stream_get_meta_data($socket);
            if ($meta['timed_out']) {
                return ScanResult::error($this->name(), 'timed out');
            }
        } finally {
            fclose($socket);
        }

        return self::interpret($reply, $this->name());
    }

    /** Parses a clamd reply. Public for tests. */
    public static function interpret(string $reply, string $engine): ScanResult
    {
        if (preg_match('/^stream: OK$/', $reply)) {
            return ScanResult::clean($engine);
        }
        if (preg_match('/^stream: (.+) FOUND$/', $reply, $m)) {
            return ScanResult::infected($engine, mb_substr($m[1], 0, 200));
        }

        return ScanResult::error($engine, $reply === '' ? 'empty reply' : mb_substr($reply, 0, 200));
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function name(): string
    {
        return 'ClamAV (clamd)';
    }
}
