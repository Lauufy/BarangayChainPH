<section class="{{ $card }}">
    <h3 class="{{ $h3 }}">Personal Information</h3>

    <div class="mt-4 grid gap-4 sm:grid-cols-2">
        @foreach ($personalInfo as $label => $value)
            <div @class(['sm:col-span-2' => $label === 'Address'])>
                <x-form.input :label="$label" :name="$prefix . Str::slug($label, '_')" :type="match ($label) {
                    'Email' => 'email',
                    'Phone' => 'tel',
                    default => 'text',
                }" :value="$value" :use-old="false"
                    light disabled />
            </div>
        @endforeach
    </div>
</section>