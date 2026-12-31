<?php

namespace App\Modules\BusinessDevelopment;

use App\Modules\BusinessDevelopment\Models\Contact;
use App\Modules\BusinessDevelopment\Models\Organisation;
use Illuminate\Support\Collection;

/**
 * Finds likely duplicates (spec §10). Strong signals (same normalised email, website domain or
 * registration number) are reported as likely duplicates; a similar name is only a hint. Nothing
 * is ever merged automatically: RecordMerger runs only after a person confirms.
 */
class DuplicateDetector
{
    /**
     * @param  array{name?:?string, website?:?string, registration_number?:?string, email?:?string}  $data
     * @return list<array{organisation:Organisation, reasons:list<string>, strength:string}>
     */
    public function organisations(array $data, ?int $ignoreId = null): array
    {
        $domain = Normalise::domain($data['website'] ?? null);
        $emailDomain = Normalise::emailDomain($data['email'] ?? null);
        $registration = Normalise::registration($data['registration_number'] ?? null);
        $name = Normalise::name($data['name'] ?? null);

        $candidates = Organisation::query()->active()
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where(function ($q) use ($domain, $emailDomain, $registration, $name) {
                $q->whereRaw('1 = 0');
                if ($domain) {
                    $q->orWhere('website_domain', $domain);
                }
                if ($emailDomain) {
                    $q->orWhere('website_domain', $emailDomain);
                }
                if ($registration) {
                    $q->orWhere('registration_key', $registration);
                }
                if ($name !== '' && mb_strlen($name) >= 3) {
                    $q->orWhereRaw('lower(name) like ?', ['%'.mb_strtolower(str_replace(['%', '_'], ['\%', '\_'], $name)).'%']);
                }
            })->limit(20)->get();

        $out = [];
        foreach ($candidates as $org) {
            $reasons = [];
            if ($domain && $org->website_domain === $domain) {
                $reasons[] = "Same website domain ({$domain})";
            }
            if ($emailDomain && $org->website_domain === $emailDomain) {
                $reasons[] = "Email domain matches the website ({$emailDomain})";
            }
            if ($registration && $org->registration_key === $registration) {
                $reasons[] = 'Same registration number';
            }
            $strong = $reasons !== [];
            if ($name !== '' && Normalise::name($org->name) === $name) {
                $reasons[] = 'Same name';
            } elseif ($name !== '' && str_contains(Normalise::name($org->name), $name)) {
                $reasons[] = 'Similar name';
            }
            if ($reasons !== []) {
                $out[] = ['organisation' => $org, 'reasons' => $reasons, 'strength' => $strong ? 'likely' : 'possible'];
            }
        }
        usort($out, fn ($a, $b) => strcmp($a['strength'], $b['strength'])); // "likely" before "possible"

        return $out;
    }

    /** @return Collection<int, Contact> */
    public function contactsByEmail(?string $email, ?int $ignoreId = null): Collection
    {
        $key = Normalise::email($email);
        if ($key === null) {
            return collect();
        }

        return Contact::query()->active()->where('email_key', $key)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->get();
    }

    /**
     * @param  array{first_name?:?string, last_name?:?string, email?:?string, organisation_id?:?int}  $data
     * @return list<array{contact:Contact, reasons:list<string>, strength:string}>
     */
    public function contacts(array $data, ?int $ignoreId = null): array
    {
        $out = [];
        foreach ($this->contactsByEmail($data['email'] ?? null, $ignoreId) as $c) {
            $out[$c->id] = ['contact' => $c, 'reasons' => ['Same email address'], 'strength' => 'likely'];
        }
        $first = trim((string) ($data['first_name'] ?? ''));
        $last = trim((string) ($data['last_name'] ?? ''));
        if ($first !== '' && $last !== '') {
            $similar = Contact::query()->active()
                ->whereRaw('lower(first_name) = ?', [mb_strtolower($first)])->whereRaw('lower(last_name) = ?', [mb_strtolower($last)])
                ->when($data['organisation_id'] ?? null, fn ($q, $org) => $q->where('organisation_id', $org))
                ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->limit(10)->get();
            foreach ($similar as $c) {
                $out[$c->id] ??= ['contact' => $c, 'reasons' => [], 'strength' => 'possible'];
                $out[$c->id]['reasons'][] = ($data['organisation_id'] ?? null) ? 'Same name at the same organisation' : 'Same name';
            }
        }

        return array_values($out);
    }
}
