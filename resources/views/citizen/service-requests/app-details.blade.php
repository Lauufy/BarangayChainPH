<section class="{{ $card }}">
    <h3 class="{{ $h3 }}">Application Details</h3>

    <div class="mt-4 flex flex-wrap gap-4">
        @foreach ($fields as $f)
            @php
                $label = $f['label'] . ($f['required'] ? ' (required)' : ' (optional)');
            @endphp

            <div
                @if (!empty($f['when'])) data-depends-on="{{ $f['when'][0] }}"
                    data-when="{{ $f['when'][1] }}" @endif
                @class([
                    'min-w-0 grow basis-full',
                    'sm:basis-[calc(50%-0.5rem)]' => empty($f['wide']),
                ])>
                <x-form.input :id="'f-' . $f['key']" :name="$f['key']" :label="$label" :type="$f['type']" :value="$f['value']"
                    :error-message="match (true) {
                        $f['type'] === 'tel' => 'Enter 10 digits starting with 9, for example 9171234567.',
                        $f['type'] === 'email' => 'Enter a valid email address.',
                        $f['type'] === 'select' => 'Choose an option for ' . strtolower($f['label']) . '.',
                        $f['key'] === 'resident_since' => 'Enter a four-digit year between 1000 and ' . date('Y') . '.',
                        $f['type'] === 'number' => 'Enter a nonnegative amount with up to two decimal places.',
                        $f['type'] === 'textarea' => 'Use up to 1,000 characters.',
                        default => 'Enter ' . strtolower($f['label']) . ' using up to 255 characters.',
                    }" :min="$f['type'] === 'number' ? ($f['key'] === 'resident_since' ? 1000 : 0) : null" :max="$f['key'] === 'resident_since' ? date('Y') : null" :step="$f['step']"
                    :prefix="$f['type'] === 'tel' ? '+63' : null" :placeholder="match ($f['type']) {
                        'tel' => '9171234567',
                        'select' => 'Select an option',
                        default => ' ',
                    }" :hint="$f['type'] === 'tel' ? '' : null" :maxlength="match ($f['type']) {
                        'text', 'email' => 255,
                        'textarea' => 1000,
                        default => null,
                    }"
                    :required="$f['required']" :options="$f['options']" :data-other="!empty($f['other']) ? $f['key'] : null" light />

                @if (!empty($f['other']))
                    <div id="other-{{ $f['key'] }}" @class(['mt-3', 'hidden' => ($f['value'] ?? null) !== 'Others'])>
                        <x-form.input :id="'f-' . $f['key'] . '_other'" :name="$f['key'] . '_other'"
                            :label="($f['otherInput']['label'] ?? 'Please describe') . ' (required)'"
                            :type="$f['otherInput']['type'] ?? 'text'" :value="$f['otherValue'] ?? null"
                            :error-message="$f['otherInput']['error'] ?? 'Describe your answer in 3 to 200 characters.'"
                            :min="$f['otherInput']['min'] ?? null" :step="$f['otherInput']['step'] ?? null"
                            :minlength="empty($f['otherInput']) ? 3 : null" :maxlength="empty($f['otherInput']) ? 200 : null"
                            light raised />
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</section>
