<?php

namespace Database\Factories;

use App\Modules\Enquiries\EnquiryBudget;
use App\Modules\Enquiries\EnquiryCategory;
use App\Modules\Enquiries\EnquiryStatus;
use App\Modules\Enquiries\Models\Enquiry;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Test and development enquiries. Every record is clearly fictitious: names are prefixed
 * "[DEV]" and email addresses use the reserved example.test domain.
 *
 * @extends Factory<Enquiry>
 */
class EnquiryFactory extends Factory
{
    protected $model = Enquiry::class;

    public function definition(): array
    {
        $category = fake()->randomElement(EnquiryCategory::cases());

        return [
            'reference' => 'WZ-'.Str::upper(Str::random(8)),
            'full_name' => '[DEV] '.fake()->name(),
            'organisation' => fake()->boolean(70) ? '[DEV] '.fake()->company() : null,
            'email' => Str::lower(Str::random(10)).'@example.test',
            'phone' => null,
            'country' => fake()->randomElement(['GB', 'IE', 'GH', 'KE', 'US', 'DE', 'NL']),
            'category' => $category,
            'service_slug' => $category->serviceSlug(),
            'budget' => fake()->randomElement(EnquiryBudget::cases()),
            'expected_start' => null,
            'description' => '[Development sample] '.fake()->paragraph(3),
            'status' => EnquiryStatus::New,
            'privacy_notice_version' => 'draft-2026-12',
            'source' => 'website_contact',
            'ip_hash' => null,
            'fingerprint' => hash('sha256', Str::random(32)),
        ];
    }

    public function status(EnquiryStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
