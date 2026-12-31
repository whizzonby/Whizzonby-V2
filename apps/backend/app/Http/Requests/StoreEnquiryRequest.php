<?php

namespace App\Http\Requests;

use App\Modules\Enquiries\EnquiryBudget;
use App\Modules\Enquiries\EnquiryCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation for POST /api/v1/enquiries. Only the fields listed here are ever read, so any
 * other input (including attempts to set status, reference or assignee) is ignored.
 *
 * `website` is a honeypot (hidden from people, often filled by bots). `form_elapsed_ms` is
 * measured by the frontend. Neither causes a validation error: they mark the submission as
 * spam silently (see EnquiryController).
 */
class StoreEnquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'min:2', 'max:120'],
            'organisation' => ['nullable', 'string', 'max:160'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+()\-.\s]{6,40}$/'],
            'country' => ['required', 'string', 'size:2', Rule::in(array_keys(config('countries')))],
            'category' => ['required', Rule::enum(EnquiryCategory::class)],
            'budget' => ['nullable', Rule::enum(EnquiryBudget::class)],
            'expected_start' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before:+5 years'],
            'description' => ['required', 'string', 'min:20', 'max:5000'],
            'privacy_acknowledged' => ['accepted'],
            'source' => ['nullable', 'string', 'in:website_contact,service_page,partnerships_page,portfolio_page,case_study_page,product_page,industry_page'],
            // Optional context (Sprint 3 §37): slugs only. References that aren't published are
            // dropped by EnquiryService, never stored.
            'context_service' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'context_project' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'context_case_study' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'context_product' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'context_industry' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            // Anti-spam signals (never shown as errors)
            // Sprint 6 attribution (allowlisted, length-limited; never arbitrary query parameters).
            'campaign' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'attribution' => ['nullable', 'array:first_touch,last_touch'],
            'attribution.*' => ['nullable', 'array:utm_source,utm_medium,utm_campaign,utm_content,utm_term,landing_path'],
            'attribution.*.utm_source' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9 ._+\-:\/]+$/'],
            'attribution.*.utm_medium' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9 ._+\-:\/]+$/'],
            'attribution.*.utm_campaign' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9 ._+\-:\/]+$/'],
            'attribution.*.utm_content' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9 ._+\-:\/]+$/'],
            'attribution.*.utm_term' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9 ._+\-:\/]+$/'],
            'attribution.*.landing_path' => ['nullable', 'string', 'max:300', 'regex:#^/[A-Za-z0-9/_\-.]*$#'],
            'website' => ['nullable', 'string', 'max:200'],
            'form_elapsed_ms' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'full_name.required' => 'Enter your full name.',
            'email.required' => 'Enter your email address.',
            'email.email' => 'Enter an email address in the correct format, like name@example.com.',
            'phone.regex' => 'Enter a telephone number using digits, spaces and + ( ) - only.',
            'country.required' => 'Select your country.',
            'country.in' => 'Select a country from the list.',
            'category.required' => 'Select what your enquiry is about.',
            'category.enum' => 'Select an enquiry type from the list.',
            'budget.enum' => 'Select a budget range from the list.',
            'expected_start.after_or_equal' => 'The expected start date must be today or in the future.',
            'description.required' => 'Tell us about your project or enquiry.',
            'description.min' => 'Please give a little more detail (at least 20 characters).',
            'description.max' => 'Please keep your description under 5,000 characters.',
            'privacy_acknowledged.accepted' => 'Confirm that you have read how we will use your information.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $trim = fn ($v) => is_string($v) ? trim($v) : $v;
        $this->merge([
            'full_name' => $trim($this->input('full_name')),
            'organisation' => $trim($this->input('organisation')) ?: null,
            'email' => $trim($this->input('email')),
            'phone' => $trim($this->input('phone')) ?: null,
            'country' => is_string($this->input('country')) ? strtoupper(trim($this->input('country'))) : $this->input('country'),
            'description' => $trim($this->input('description')),
        ]);
    }
}
