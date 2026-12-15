<?php

namespace App\Modules\Content;

use App\Modules\Content\Models\NavigationItem;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Typed, validated page content sections (Sprint 2 §23). There is no free-form page builder:
 * every section has a fixed schema. Unknown section types are rejected, unknown keys are dropped,
 * rich text is sanitised, links must be safe and images must reference media records.
 *
 * Stored shape: list<array{type: string, data: array<string,mixed>}>
 */
class ContentSections
{
    public const TYPES = [
        'hero' => 'Hero',
        'rich_text' => 'Rich text',
        'image_text' => 'Image and text',
        'feature_list' => 'Feature list',
        'service_overview' => 'Service overview',
        'process_steps' => 'Process steps',
        'faq' => 'Frequently asked questions',
        'cta' => 'Call to action',
    ];

    public const MAX_SECTIONS = 30;

    public function __construct(private readonly HtmlSanitizer $sanitizer) {}

    /** @return array<string, array<string, mixed>> Laravel validation rules per type (keys relative to `data`). */
    public static function rules(): array
    {
        $safeUrl = function (string $attribute, mixed $value, \Closure $fail) {
            if ($value !== null && $value !== '' && ! NavigationItem::isSafeUrl((string) $value)) {
                $fail('Links must be a site path starting with "/" or a full https:// address.');
            }
        };

        return [
            'hero' => [
                'heading' => ['required', 'string', 'max:160'],
                'text' => ['nullable', 'string', 'max:600'],
                'image_id' => ['nullable', 'integer', 'exists:media_assets,id'],
            ],
            'rich_text' => [
                'heading' => ['nullable', 'string', 'max:160'],
                'html' => ['required', 'string', 'max:50000'],
            ],
            'image_text' => [
                'heading' => ['nullable', 'string', 'max:160'],
                'html' => ['required', 'string', 'max:20000'],
                'image_id' => ['required', 'integer', 'exists:media_assets,id'],
                'image_position' => ['required', 'in:start,end'],
            ],
            'feature_list' => [
                'heading' => ['nullable', 'string', 'max:160'],
                'intro' => ['nullable', 'string', 'max:600'],
                'items' => ['required', 'array', 'min:1', 'max:12'],
                'items.*.title' => ['required', 'string', 'max:120'],
                'items.*.text' => ['nullable', 'string', 'max:600'],
            ],
            'service_overview' => [
                'heading' => ['nullable', 'string', 'max:160'],
                'intro' => ['nullable', 'string', 'max:600'],
                'service_slugs' => ['nullable', 'array', 'max:12'],
                'service_slugs.*' => ['string', 'max:80', 'exists:services,slug'],
            ],
            'process_steps' => [
                'heading' => ['nullable', 'string', 'max:160'],
                'steps' => ['required', 'array', 'min:1', 'max:10'],
                'steps.*.title' => ['required', 'string', 'max:120'],
                'steps.*.text' => ['nullable', 'string', 'max:600'],
            ],
            'faq' => [
                'heading' => ['nullable', 'string', 'max:160'],
                'items' => ['required', 'array', 'min:1', 'max:20'],
                'items.*.question' => ['required', 'string', 'max:200'],
                'items.*.answer' => ['required', 'string', 'max:2000'],
            ],
            'cta' => [
                'heading' => ['required', 'string', 'max:160'],
                'text' => ['nullable', 'string', 'max:400'],
                'primary_label' => ['required', 'string', 'max:40'],
                'primary_href' => ['required', 'string', 'max:2048', $safeUrl],
                'secondary_label' => ['nullable', 'string', 'max:40'],
                'secondary_href' => ['nullable', 'required_with:secondary_label', 'string', 'max:2048', $safeUrl],
            ],
        ];
    }

    /**
     * Validates and normalises sections. Throws ValidationException with keys like `sections.2.data.heading`.
     *
     * @param  array<int, mixed>|null  $sections
     * @return list<array{type:string,data:array<string,mixed>}>|null
     */
    public function normalise(?array $sections): ?array
    {
        if ($sections === null || $sections === []) {
            return null;
        }
        if (count($sections) > self::MAX_SECTIONS) {
            throw ValidationException::withMessages(['sections' => 'A page can have at most '.self::MAX_SECTIONS.' sections.']);
        }

        $rules = self::rules();
        $out = [];

        foreach (array_values($sections) as $i => $section) {
            $type = is_array($section) ? ($section['type'] ?? null) : null;
            if (! is_string($type) || ! isset($rules[$type])) {
                throw ValidationException::withMessages(["sections.$i.type" => 'Unknown section type.']);
            }
            $data = is_array($section['data'] ?? null) ? $section['data'] : [];

            $validated = Validator::make($data, $rules[$type])->validate();

            // Keep only declared top-level keys (drop anything unexpected).
            $allowed = array_unique(array_map(fn ($k) => explode('.', $k)[0], array_keys($rules[$type])));
            $validated = array_intersect_key($validated, array_flip($allowed));

            if (isset($validated['html'])) {
                $validated['html'] = $this->sanitizer->clean($validated['html']);
                if ($validated['html'] === null) {
                    throw ValidationException::withMessages(["sections.$i.data.html" => 'The text contains no allowed content.']);
                }
            }

            // Plain-text fields are stored as plain text (tags stripped).
            array_walk_recursive($validated, function (&$v, $k) {
                if (is_string($v) && $k !== 'html') {
                    $v = trim(strip_tags($v));
                }
            });

            $out[] = ['type' => $type, 'data' => $validated];
        }

        return $out;
    }
}
