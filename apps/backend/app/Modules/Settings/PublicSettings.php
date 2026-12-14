<?php

namespace App\Modules\Settings;

use App\Modules\Settings\Models\SiteSetting;
use App\Modules\Settings\Models\SocialLink;
use Illuminate\Support\Facades\Cache;

/**
 * Builds the settings payload served to the public website.
 *
 * Only settings that pass all checks in SiteSetting::isPublished() are included.
 * Unpublished keys are left out entirely, never returned as null, so the
 * frontend can't tell which facts are missing.
 */
class PublicSettings
{
    public const CACHE_KEY = 'public-site-settings:v1';

    /** @return array{groups: array<string, array<string, mixed>>, social: list<array{platform:string,label:string,url:string}>} */
    public function get(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(10), fn () => $this->build());
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array{groups: array<string, array<string, mixed>>, social: list<array{platform:string,label:string,url:string}>} */
    private function build(): array
    {
        $groups = [];

        SiteSetting::query()->publiclyVisible()->orderBy('group')->orderBy('key')->get()
            ->filter(fn (SiteSetting $s) => $s->isPublished())
            ->each(function (SiteSetting $s) use (&$groups) {
                $groups[$s->group][$s->key] = $s->value;
            });

        $social = SocialLink::query()->published()->get()
            ->map(fn (SocialLink $l) => ['platform' => $l->platform, 'label' => $l->label, 'url' => $l->url])
            ->values()->all();

        return ['groups' => $groups, 'social' => $social];
    }
}
