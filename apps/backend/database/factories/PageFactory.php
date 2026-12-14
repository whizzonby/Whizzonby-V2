<?php

namespace Database\Factories;

use App\Modules\Content\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Page>
 */
class PageFactory extends Factory
{
    protected $model = Page::class;

    public function definition(): array
    {
        $title = '[TEST] '.fake()->words(3, true);

        return [
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(5)),
            'summary' => null,
            'body' => '<p>Test content.</p>',
            'status' => Page::STATUS_DRAFT,
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => ['status' => Page::STATUS_PUBLISHED, 'published_at' => now()->subMinute()]);
    }
}
