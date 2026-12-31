<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation for POST /api/v1/procurement/document-requests (spec §15). Collects only what is
 * needed to decide the request. Whether the document is actually requestable is checked by the
 * controller against the published library, not here.
 */
class StoreDocumentRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'document' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'full_name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'organisation' => ['required', 'string', 'min:2', 'max:160'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'size:2', Rule::in(array_keys(config('countries')))],
            'procurement_reference' => ['nullable', 'string', 'max:120'],
            'purpose' => ['required', 'string', 'min:20', 'max:2000'],
            'privacy_acknowledged' => ['accepted'],
            'website' => ['nullable', 'string', 'max:200'],
            'form_elapsed_ms' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'document.required' => 'Select the document you need.',
            'document.regex' => 'Select a document from the list.',
            'full_name.required' => 'Enter your full name.',
            'email.required' => 'Enter your work email address.',
            'email.email' => 'Enter an email address in the correct format, like name@example.com.',
            'organisation.required' => 'Enter the name of your organisation.',
            'country.in' => 'Select a country from the list.',
            'purpose.required' => 'Tell us why you need the document.',
            'purpose.min' => 'Please give a little more detail (at least 20 characters).',
            'purpose.max' => 'Please keep this under 2,000 characters.',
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
            'procurement_reference' => $trim($this->input('procurement_reference')) ?: null,
            'country' => is_string($this->input('country')) && trim($this->input('country')) !== '' ? strtoupper(trim($this->input('country'))) : null,
            'purpose' => $trim($this->input('purpose')),
        ]);
    }
}
