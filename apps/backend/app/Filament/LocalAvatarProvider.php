<?php

namespace App\Filament;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Generates initials avatars locally as an inline SVG data URI.
 *
 * Filament's default provider loads avatars from ui-avatars.com, which would send every
 * administrator's initials to a third party on each page view. It is also blocked by the admin CSP.
 */
class LocalAvatarProvider implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $name = (string) Filament::getNameForDefaultAvatar($record);

        $initials = collect(preg_split('/\s+/', trim($name)) ?: [])
            ->filter(fn (string $part) => ! str_starts_with($part, '['))
            ->take(2)
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');

        $initials = htmlspecialchars($initials !== '' ? $initials : '?', ENT_XML1);

        $svg = <<<SVG
            <svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64">
              <rect width="64" height="64" fill="#10243A"/>
              <text x="50%" y="50%" dy=".35em" text-anchor="middle" font-family="Inter, Arial, sans-serif" font-size="26" font-weight="600" fill="#F5F5F0">{$initials}</text>
            </svg>
            SVG;

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
