<?php

namespace App\Modules\Marketing\Delivery;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Verifies Amazon SNS messages (spec §29, §51): the signing certificate must come over https from
 * an sns.<region>.amazonaws.com host and be a .pem; the topic must be in the allowlist; the
 * signature (SignatureVersion 1 = SHA1, 2 = SHA256) must match the canonical string AWS defines;
 * and the message must be recent (replay window). Duplicate delivery is handled by the caller
 * through the unique MessageId.
 */
class SnsVerifier
{
    public const MAX_AGE_MINUTES = 60;

    /** @var (callable(string): ?string)|null */
    private $certificateFetcher;

    /** @param (callable(string): ?string)|null $certificateFetcher returns PEM for a URL (tests inject one) */
    public function __construct(?callable $certificateFetcher = null)
    {
        $this->certificateFetcher = $certificateFetcher;
    }

    /** @param array<string,mixed> $m */
    public function verify(array $m): ?string
    {
        $topics = (array) config('whizzonby.marketing.sns_topic_arns', []);
        if ($topics === []) {
            return 'Delivery notifications are not configured.';
        }
        if (! in_array($m['TopicArn'] ?? null, $topics, true)) {
            return 'Unknown topic.';
        }
        foreach (['Type', 'MessageId', 'Timestamp', 'Signature', 'SigningCertURL', 'SignatureVersion'] as $f) {
            if (! isset($m[$f]) || ! is_string($m[$f])) {
                return "Missing {$f}.";
            }
        }
        try {
            if (Carbon::parse($m['Timestamp'])->lt(now()->subMinutes(self::MAX_AGE_MINUTES))) {
                return 'Message is too old.';
            }
        } catch (\Throwable) {
            return 'Invalid timestamp.';
        }
        if (! $this->trustedCertUrl($m['SigningCertURL'])) {
            return 'Untrusted certificate location.';
        }
        $pem = $this->certificate($m['SigningCertURL']);
        $key = $pem ? openssl_pkey_get_public($pem) : false;
        if ($key === false) {
            return 'Certificate unavailable.';
        }
        $algo = match ($m['SignatureVersion']) {
            '1' => OPENSSL_ALGO_SHA1,
            '2' => OPENSSL_ALGO_SHA256,
            default => null,
        };
        if ($algo === null) {
            return 'Unsupported signature version.';
        }
        $signature = base64_decode($m['Signature'], true);
        if ($signature === false || openssl_verify(self::stringToSign($m), $signature, $key, $algo) !== 1) {
            return 'Invalid signature.';
        }

        return null;
    }

    public function trustedCertUrl(string $url): bool
    {
        $p = parse_url($url);

        return ($p['scheme'] ?? '') === 'https'
            && (bool) preg_match('/^sns\.[a-z0-9-]+\.amazonaws\.com(\.cn)?$/', (string) ($p['host'] ?? ''))
            && str_ends_with((string) ($p['path'] ?? ''), '.pem')
            && ! isset($p['port'], $p['user'], $p['pass']);
    }

    /** The canonical string AWS signs, per message type. @param array<string,mixed> $m */
    public static function stringToSign(array $m): string
    {
        $fields = ($m['Type'] ?? '') === 'Notification'
            ? ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type']
            : ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];
        $out = '';
        foreach ($fields as $f) {
            if (isset($m[$f])) {
                $out .= $f."\n".$m[$f]."\n";
            }
        }

        return $out;
    }

    private function certificate(string $url): ?string
    {
        if ($this->certificateFetcher !== null) {
            return ($this->certificateFetcher)($url);
        }

        return Cache::remember('sns-cert:'.sha1($url), now()->addDay(), function () use ($url) {
            $res = Http::timeout(5)->get($url);

            return $res->successful() && str_contains($res->body(), 'BEGIN CERTIFICATE') ? $res->body() : null;
        });
    }
}
