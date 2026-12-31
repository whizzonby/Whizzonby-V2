<?php

namespace App\Http\Requests;

use App\Modules\Content\Models\Service;
use App\Modules\Procurement\Enums\EngagementModel;
use App\Modules\Procurement\Enums\OrganisationType;
use App\Modules\Procurement\Enums\ProcurementStage;
use App\Modules\Procurement\Enums\RequirementType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation for POST /api/v1/procurement/enquiries (spec §26). Only what an initial
 * conversation needs is required; tender details are optional. No attachments are accepted
 * (spec §27: a controlled follow-up process is used instead).
 */
class StoreProcurementEnquiryRequest extends FormRequest
{
    public const CURRENCIES = ['GBP', 'EUR', 'USD', 'GHS', 'NGN', 'KES', 'ZAR', 'XOF', 'XAF', 'CAD', 'AUD', 'CHF'];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'organisation' => ['required', 'string', 'min:2', 'max:160'],
            'organisation_type' => ['required', Rule::enum(OrganisationType::class)],
            'job_title' => ['nullable', 'string', 'max:120'],
            'country' => ['required', 'string', 'size:2', Rule::in(array_keys(config('countries')))],
            'requirement_type' => ['required', Rule::enum(RequirementType::class)],
            'services' => ['nullable', 'array', 'max:7'],
            'services.*' => ['string', Rule::in(Service::query()->published()->pluck('slug')->all())],
            'opportunity_title' => ['nullable', 'string', 'max:200'],
            'tender_reference' => ['nullable', 'string', 'max:120'],
            'estimated_value' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'currency' => ['nullable', 'required_with:estimated_value', Rule::in(self::CURRENCIES)],
            'submission_deadline' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before:+3 years'],
            'procurement_stage' => ['nullable', Rule::enum(ProcurementStage::class)],
            'engagement_model' => ['nullable', Rule::enum(EngagementModel::class)],
            'description' => ['required', 'string', 'min:20', 'max:5000'],
            'privacy_acknowledged' => ['accepted'],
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
            'email.required' => 'Enter your work email address.',
            'email.email' => 'Enter an email address in the correct format, like name@example.com.',
            'organisation.required' => 'Enter the name of your organisation.',
            'organisation_type.required' => 'Select the type of organisation.',
            'organisation_type.enum' => 'Select an organisation type from the list.',
            'country.required' => 'Select your country.',
            'country.in' => 'Select a country from the list.',
            'requirement_type.required' => 'Select what your enquiry is about.',
            'services.*.in' => 'Select services from the list.',
            'estimated_value.numeric' => 'Enter the estimated value as a number, without commas or currency symbols.',
            'currency.required_with' => 'Select the currency of the estimated value.',
            'submission_deadline.after_or_equal' => 'The submission deadline must be today or in the future.',
            'description.required' => 'Describe the requirement.',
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
            'email' => $trim($this->input('email')),
            'organisation' => $trim($this->input('organisation')),
            'job_title' => $trim($this->input('job_title')) ?: null,
            'opportunity_title' => $trim($this->input('opportunity_title')) ?: null,
            'tender_reference' => $trim($this->input('tender_reference')) ?: null,
            'estimated_value' => $trim($this->input('estimated_value')) === '' ? null : $trim($this->input('estimated_value')),
            'currency' => $trim($this->input('currency')) ?: null,
            'country' => is_string($this->input('country')) ? strtoupper(trim($this->input('country'))) : $this->input('country'),
            'description' => $trim($this->input('description')),
        ]);
    }
}
