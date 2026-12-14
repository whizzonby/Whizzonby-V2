<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public shape of the site settings. Groups appear only if at least one of their keys
 * is published; empty groups are returned as empty objects so the response shape stays stable.
 *
 * @property array{groups: array<string, array<string, mixed>>, social: list<array<string,string>>} $resource
 */
class PublicSettingsResource extends JsonResource
{
    /** @return array<string,mixed> */
    public function toArray(Request $request): array
    {
        $g = $this->resource['groups'];

        return [
            'branding' => (object) ($g['branding'] ?? []),
            'company' => (object) ($g['company'] ?? []),
            'contact' => (object) ($g['contact'] ?? []),
            'legal' => (object) ($g['legal'] ?? []),
            'social' => $this->resource['social'],
        ];
    }
}
