<section class="{{ $card }}">
    <h3 class="{{ $h3 }}">Personal Information</h3>

    @php($editable = $editable ?? false)
    <div class="mt-4 grid gap-4 sm:grid-cols-2">
        @foreach ($personalInfo as $label => $value)
            @php($key = Str::slug($label, '_'))
            @php($type = match ($label) {
                'Date of birth' => $editable ? 'date' : 'text',
                'Civil status' => 'select',
                'Email' => 'email',
                'Phone' => 'tel',
                'Address' => 'textarea',
                default => 'text',
            })
            @php($required = $editable && in_array($label, ['Name', 'Date of birth', 'Civil status', 'Address'], true))
            @php($required = $required || ($editable && $label === 'Nationality' && $service['type'] !== \App\Models\ServiceRequest::BUSINESS_CLEARANCE))
            <div @class(['sm:col-span-2' => $label === 'Address'])>
                <x-form.input :label="$label" :name="$prefix . $key" :type="$type" :value="$value" :use-old="$editable"
                    :options="$label === 'Civil status' ? ['Single' => 'Single', 'Married' => 'Married', 'Widowed' => 'Widowed', 'Separated' => 'Separated', 'Divorced' => 'Divorced'] : []"
                    :required="$required" :disabled="!$editable || $label === 'Age'"
                    :max="$label === 'Date of birth' && $editable ? ($latestValidDateOfBirth ?? null) : null"
                    :prefix="$type === 'tel' ? '+63' : null"
                    :error-message="match ($label) {
                        'Name' => 'Enter the applicant’s full name.',
                        'Date of birth' => 'The applicant must be at least 14 years old.',
                        'Civil status' => 'Select the applicant’s civil status.',
                        'Nationality' => 'Enter the applicant’s nationality.',
                        'Phone' => 'Enter a valid Philippine mobile number.',
                        'Address' => 'Enter the applicant’s address.',
                        default => null,
                    }"
                    :maxlength="match ($label) {
                        'Name' => 255,
                        'Nationality' => 100,
                        'Address' => 500,
                        default => null,
                    }"
                    :data-applicant-input="$editable && $label !== 'Age' ? $key : null"
                    :data-applicant-display="$editable && $label === 'Age' ? 'age' : null"
                    :data-applicant-review="$prefix === 'review_profile_' ? $key : null"
                    light />
            </div>
        @endforeach
    </div>
</section>