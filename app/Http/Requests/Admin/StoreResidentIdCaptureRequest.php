<?php

namespace App\Http\Requests\Admin;

use App\Models\CitizenProfile;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreResidentIdCaptureRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->hasPermission('residents.add')
            && $user->hasPermission('residents.verify-in-person');
    }

    public function rules(): array
    {
        $documentTypes = config('identity_documents');
        $hasBack = is_array($documentTypes[$this->input('document_type') ?? ''] ?? null)
            && (bool) ($documentTypes[$this->input('document_type')]['has_back'] ?? false);

        return [
            'full_name' => ['required', 'string', 'max:255'],
            'date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01', 'before_or_equal:2010-12-31'],
            'barangay' => ['required', 'string', 'max:120'],
            'contact_phone' => ['nullable', Phone::rule()],
            'contact_email' => ['nullable', 'email', 'max:254'],
            'gender' => ['required', 'string', Rule::in(array_keys(CitizenProfile::GENDER_OPTIONS))],
            'civil_status' => ['required', 'string', Rule::in(['Single', 'Married', 'Widowed', 'Separated', 'Divorced'])],
            'nationality' => ['required', 'string', 'max:100'],
            'place_of_birth' => ['required', 'string', 'max:255'],
            'city_municipality' => ['required', 'string', 'max:255'],
            'province' => ['required', 'string', 'max:255'],
            'zip_code' => ['required', 'string', 'max:10'],
            'religion' => ['nullable', 'string', 'max:100'],
            'occupation' => ['nullable', 'string', 'max:255'],
            'house_number' => ['nullable', 'string', 'max:50'],
            'street' => ['nullable', 'string', 'max:255'],
            'account_not_found' => ['accepted'],
            'original_id_checked' => ['accepted'],
            'id_capture_consent' => ['accepted'],
            'document_type' => ['required', 'string', Rule::in(array_keys($documentTypes))],
            'document' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'document_back' => [
                Rule::excludeIf(! $hasBack),
                Rule::requiredIf($hasBack),
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'max:5120',
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('contact_email');

        $this->merge([
            'contact_phone' => Phone::forValidation($this->input('contact_phone')),
            'contact_email' => is_string($email) ? mb_strtolower(trim($email)) : $email,
        ]);
    }

    public function messages(): array
    {
        return [
            'account_not_found.accepted' => 'Confirm that no existing resident account was found before registering a profile.',
            'original_id_checked.accepted' => 'Confirm that you checked the original ID and matched the details entered.',
            'id_capture_consent.accepted' => 'The applicant must consent to the in-person ID verification.',
            'document.required' => 'Capture or upload the front of the applicant’s ID.',
            'document_back.required' => 'Capture or upload the back of the applicant’s ID.',
        ];
    }
}
