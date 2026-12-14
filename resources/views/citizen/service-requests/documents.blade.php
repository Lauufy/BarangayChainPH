<section class="{{ $card }}">
    <h3 class="{{ $h3 }}">Supporting documents</h3>
    <p class="{{ $sub }} mt-0.5">
        @if ($adminAssisted ?? false)
            Supporting documents are optional. If available, upload clear PDF, JPG, JPEG, or PNG files up to {{ $maxMb }} MB each.
        @else
            Upload clear PDF, JPG, JPEG, or PNG files up to {{ $maxMb }} MB each.
        @endif
    </p>

    <div @class(['mt-3 grid gap-4', 'sm:grid-cols-2' => $requirements->count() > 1])>
        @foreach ($requirements as $key => $label)
            @php
                $rule = $service['requirement_rules'][$key] ?? 'required';
                $isRenewalOnly = $rule === 'required_if:application_type,Renewal';

                $note = ($adminAssisted ?? false) ? 'optional' : match ($rule) {
                    'nullable' => 'optional',
                    'required_if:application_type,Renewal' => 'required for renewal',
                    default => 'required',
                };
            @endphp

            <x-form.upload-docu
                :id="'req-' . $key"
                :name="'requirements[' . $key . ']'"
                :label="$label . ' (' . $note . ')'"
                :max-mb="$maxMb"
                :data-error-message="'Upload the required document: ' . $label . '.'"
                :required="! ($adminAssisted ?? false) && $rule === 'required'"
                :data-required-for-renewal="! ($adminAssisted ?? false) && $isRenewalOnly ? 'true' : null"
            />
        @endforeach
    </div>
</section>